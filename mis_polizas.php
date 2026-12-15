<?php
include("admin_helper.php");                      // sesión, token CSRF y helpers de pantalla
include_once __DIR__ . "/polizas_helper.php";
$idCliente = requerirCliente($conn);
vencerPolizas($conn);                                          // pasa a "vencida" lo que terminó su vigencia
avisarCuotasVencidas($conn, (int)$_SESSION['id_usuario']);     // alerta por cuotas vencidas (una vez por cuota)
avisarReevaluacion($conn, (int)$_SESSION['id_usuario']);       // meses 10, 11 y 12: aviso de reevaluación anual

const TABLAS_DETALLE = [
    'Auto' => 'poliza_auto', 'Moto' => 'poliza_moto',
    'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales',
];

function dinero($n): string { return '$ ' . number_format((float)$n, 2, ',', '.'); }
function fechaAR(?string $f): string { return $f ? date('d/m/Y', strtotime($f)) : '-'; }
// Próxima cuota sin pagar de la póliza (la que sigue a emitirse / cobrarse)
function proximaCuota(mysqli $conn, int $idPoliza): ?array {
    $st = $conn->prepare("SELECT id_pago, nro_cuota, total_cuotas, monto, fecha_pago FROM pagos
                          WHERE id_poliza = ? AND estado_pago IN ('Pendiente', 'Rechazado') ORDER BY fecha_pago, id_pago LIMIT 1");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

function etiquetaCuota(array $p, array $q): string {
    if (($p['frecuencia_pago'] ?? '') === 'Anual') return 'Cuota anual ' . date('Y', strtotime($q['fecha_pago']));
    return ($q['nro_cuota'] ? 'Cuota ' . (int)$q['nro_cuota'] . ' de ' . (int)$q['total_cuotas'] . ' · ' : 'Cuota · ') . mesAnioAR($q['fecha_pago']);
}

function pctAR($n): string { return number_format((float)$n, 2, ',', '.') . '%'; }

// Columnas de la grilla: tipo de vehículo o bien y nombre del vehículo o bien
function tipoYBien(string $tipo, array $d): array {
    if ($tipo === 'Bienes personales') {
        $nombre = trim(implode(' · ', array_filter([$d['marca'] ?? '', $d['modelo'] ?? ''])));
        return [($d['tipo_bien'] ?? '') !== '' ? $d['tipo_bien'] : $tipo, $nombre !== '' ? $nombre : '-'];
    }
    $m = trim((string)($d['marca'] ?? '')); $mo = trim((string)($d['modelo'] ?? ''));
    $nombre = mb_strtoupper(trim($m . ($m !== '' && $mo !== '' ? ' - ' : '') . $mo), 'UTF-8');
    return [$tipo, $nombre !== '' ? $nombre : '-'];
}

function lineasBien(string $tipo, array $d): array {
    switch ($tipo) {
        case 'Auto':
            return ['Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'Año' => $d['anio'] ?? '',
                    'Dominio' => $d['patente'] ?? '', 'Combustible' => strtoupper($d['combustible'] ?? ''), 'Uso' => $d['uso'] ?? ''];
        case 'Moto':
            return ['Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'Año' => $d['anio'] ?? '',
                    'Dominio' => $d['patente'] ?? '', 'Uso' => $d['uso'] ?? ''];
        case 'Bicicleta':
            return ['Tipo' => $d['tipo'] ?? '', 'Rodado' => $d['rodado'] ?? '', 'Marca' => $d['marca'] ?? '',
                    'Modelo' => $d['modelo'] ?? '', 'Valor' => isset($d['valor_aproximado']) ? dinero($d['valor_aproximado']) : ''];
        default:
            return ['Categoría' => $d['categoria_bien'] ?? '', 'Tipo de bien' => $d['tipo_bien'] ?? '', 'Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '',
                    'Suma asegurada' => isset($d['valor_estimado']) ? dinero($d['valor_estimado']) : ''];
    }
}

// Se muestran las vigentes y pendientes, más las vencidas (solo para ver). El sistema es de autogestión: ya no hay solicitudes rechazadas.
$stmt = $conn->prepare("SELECT id_poliza, numero_poliza, tipo_poliza, estado, cobertura, frecuencia_pago, valor, fecha_inicio, fecha_vencimiento, fecha_solicitud_baja, fecha_aprobacion,
                               motivo_baja,
                               (SELECT r.numero_poliza FROM polizas r WHERE r.renovada_de = polizas.id_poliza ORDER BY r.id_poliza DESC LIMIT 1) AS renovacion
                        FROM polizas WHERE id_cliente = ? AND (estado <> 'Cancelada' OR motivo_baja = 'vencimiento') ORDER BY id_poliza DESC");
$stmt->bind_param("i", $idCliente);
$stmt->execute();
$vehiculos = [];
$bienes = [];
$vencidas = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
    $d = filaDetalle($conn, TABLAS_DETALLE[$p['tipo_poliza']], (int)$p['id_poliza']);
    $q = $conn->prepare("SELECT prima_base, porcentaje_ajuste, prima_final, prima_anual, descuento_anual, detalle FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
    $q->bind_param("i", $p['id_poliza']);
    $q->execute();
    $cot = $q->get_result()->fetch_assoc();
    $kind = polizaVencida($p) ? 'vencida' : 'vigente';
    // Solo las vigentes tienen cuota para pagar (la del mes o año corriente); las vencidas no
    $item = ['p' => $p, 'd' => $d, 'c' => $cot, 'kind' => $kind, 'cuota' => $kind === 'vigente' ? cuotaVigente($conn, (int)$p['id_poliza']) : null,
             'proxima' => ($kind === 'vigente' && ($p['estado'] === 'Activa' || $p['fecha_aprobacion'])) ? proximaCuota($conn, (int)$p['id_poliza']) : null];
    if ($kind === 'vencida') $vencidas[] = $item;
    elseif ($p['tipo_poliza'] === 'Bienes personales') $bienes[] = $item; else $vehiculos[] = $item;
}

$baja = (isset($_GET['baja']) && preg_match('/^POL-[0-9]{6}$/', $_GET['baja'])) ? $_GET['baja'] : '';
$editada = (isset($_GET['editada']) && preg_match('/^POL-[0-9]{6}$/', $_GET['editada'])) ? $_GET['editada'] : '';
$bajaTexto = '';
if ($baja) {
    $qb = $conn->prepare("SELECT estado, fecha_vencimiento FROM polizas WHERE numero_poliza = ? AND id_cliente = ?");
    $qb->bind_param("si", $baja, $idCliente);
    $qb->execute();
    if ($fb = $qb->get_result()->fetch_assoc()) {
        $bajaTexto = $fb['estado'] === 'Activa'
            ? "Registramos la baja de la póliza $baja. Mantiene su cobertura hasta el " . fechaAR($fb['fecha_vencimiento']) . "; no se realizarán más cobros ni se renueva."
            : "La póliza $baja fue dada de baja.";
    }
}
$editadaTexto = '';
if ($editada) {   // se informa la prima nueva, ya recalculada
    $qe = $conn->prepare("SELECT c.prima_final, c.prima_anual FROM cotizaciones c JOIN polizas p ON p.id_poliza = c.id_poliza
                          WHERE p.numero_poliza = ? AND p.id_cliente = ? ORDER BY c.id_cotizacion DESC LIMIT 1");
    $qe->bind_param("si", $editada, $idCliente);
    $qe->execute();
    $ce = $qe->get_result()->fetch_assoc();
    $editadaTexto = "Guardamos los cambios de la póliza $editada."
        . ($ce ? " Nueva prima mensual: " . dinero($ce['prima_final']) . ($ce['prima_anual'] !== null ? " · pago anual: " . dinero($ce['prima_anual']) : '') . "." : '');
}
if (!empty($_SESSION['flash_poliza'])) { $editadaTexto = $_SESSION['flash_poliza']; unset($_SESSION['flash_poliza']); }
$alta = (isset($_GET['alta']) && preg_match('/^POL-[0-9]{6}$/', $_GET['alta'])) ? $_GET['alta'] : '';

// Dibuja una póliza: una fila de la grilla (•••, tipo, bien, N° de póliza) y, debajo, el detalle con sus acciones
function filaPoliza(array $it, int $n): void {
    $p = $it['p']; $d = $it['d']; $c = $it['c']; $kind = $it['kind'];
    [$tipoTxt, $bienTxt] = tipoYBien($p['tipo_poliza'], $d);
    $id = 'det' . $n;
    $pers = $p['tipo_poliza'] === 'Bienes personales' && (empty($d['id_modelo']) || !isset($d['precio_referencia']) || abs((float)($d['valor_estimado'] ?? 0) - (float)$d['precio_referencia']) >= 0.01);
    ?>
    <tbody>
        <tr class="fila-dato">
            <td class="celda-puntos">
                <button type="button" class="btn-puntos" aria-expanded="false" aria-controls="<?= $id ?>"
                        title="Ver detalle y acciones" aria-label="Ver detalle y acciones de la póliza <?= h($p['numero_poliza']) ?>"
                        onclick="toggleDetalle('<?= $id ?>', this)">•••</button>
            </td>
            <td><?= h($tipoTxt) ?></td>
            <td><?= h($bienTxt) ?></td>
            <td><strong><?= h($p['numero_poliza']) ?></strong></td>
            <td>
                <?php if ($it['proxima']): $q = $it['proxima']; $venc = $q['fecha_pago'] < date('Y-m-d'); ?>
                <strong style="color:#1e5a8e;font-size:15px;"><?= h(dinero($q['monto'])) ?></strong><br>
                <small style="<?= $venc ? 'color:#a11;font-weight:bold;' : '' ?>"><?= $venc ? 'venció el ' : 'vence el ' ?><?= h(fechaAR($q['fecha_pago'])) ?></small>
                <?php else: ?>—<?php endif; ?>
            </td>
        </tr>
        <tr class="detalle-poliza" id="<?= $id ?>" hidden>
            <td colspan="5">
                <div class="detalle-datos">
                    <?php if ($it['proxima']): $q = $it['proxima']; $venc = $q['fecha_pago'] < date('Y-m-d'); ?>
                    <div style="grid-column:1/-1;background:<?= $venc ? '#ffe0e0' : '#e8f4ff' ?>;border-left:5px solid <?= $venc ? '#ff4d4d' : '#1e5a8e' ?>;border-radius:10px;padding:10px 14px;font-size:14px;">
                        <strong>Próxima cuota</strong> <small>(<?= h(etiquetaCuota($p, $q)) ?>)</small><br>
                        <span style="font-size:22px;font-weight:bold;color:#1e5a8e;"><?= h(dinero($q['monto'])) ?></span>
                        · <?= $venc ? '<strong style="color:#a11;">venció el ' : '<strong>vence el ' ?><?= h(fechaAR($q['fecha_pago'])) ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ($kind === 'vencida'): ?>
                    <div><strong>Estado:</strong> <span class="etiqueta-estado estado-malo">VENCIDA</span> (terminó el <?= h(fechaAR($p['fecha_vencimiento'])) ?>)</div>
                    <?php else: ?>
                    <div><strong>Estado:</strong> <span class="etiqueta-estado <?= $p['estado'] === 'Activa' ? 'estado-ok' : ($p['estado'] === 'Pendiente' ? 'estado-pendiente' : 'estado-malo') ?>"><?= h(strtoupper($p['estado'])) ?></span><?php
                        if ($p['estado'] === 'Pendiente') echo $p['fecha_aprobacion'] ? ' <small>(aprobada: se activa al registrarse el primer pago)</small>' : ' <small>(' . ($pers ? 'cotización personalizada: a la espera de que un empleado la revise y apruebe' : 'a la espera de aprobación') . ')</small>'; ?></div>
                    <?php endif; ?>
                    <?php if ($kind === 'vencida' || $p['estado'] === 'Activa'): ?>
                    <div><strong>Vigencia:</strong> <?= h(fechaAR($p['fecha_inicio'])) ?> al <?= h(fechaAR($p['fecha_vencimiento'])) ?></div>
                    <?php else: ?>
                    <div><strong>Vigencia:</strong> comienza cuando se registre el primer pago</div>
                    <?php endif; ?>
                    <?php if ($p['cobertura']): ?><div><strong>Cobertura:</strong> <?= h($p['cobertura']) ?></div><?php endif; ?>
                    <?php if ($p['valor'] !== null): ?><div><strong><?= $p['tipo_poliza'] === 'Bienes personales' ? 'Suma asegurada' : 'Valor del bien' ?>:</strong> <?= h(dinero($p['valor'])) ?></div><?php endif; ?>
                    <div><strong>Forma de pago:</strong> <?= h($p['frecuencia_pago']) ?></div>
                    <?php foreach (lineasBien($p['tipo_poliza'], $d) as $k => $v): if ($v === '' || $v === null) continue; ?>
                    <div><strong><?= h($k) ?>:</strong> <?= h($v) ?></div>
                    <?php endforeach; ?>
                    <?php if ($c): $det = json_decode($c['detalle'] ?? '', true) ?: ['recargos' => [], 'descuentos' => []]; ?>
                    <div><strong>Prima mensual:</strong> <?= h(dinero($c['prima_final'])) ?></div>
                    <?php else: ?>
                    <div><strong>Prima:</strong> pendiente de cálculo</div>
                    <?php endif; ?>
                    <?php if ($kind === 'vigente' && $p['estado'] === 'Activa' && $p['fecha_vencimiento'] && strtotime($p['fecha_vencimiento']) <= strtotime('+30 days')): ?>
                    <div style="grid-column:1/-1;color:#a11;font-weight:bold;">⚠ Esta póliza vence el <?= h(fechaAR($p['fecha_vencimiento'])) ?>. Al finalizar se da de baja.</div>
                    <?php endif; ?>
                </div>

                <!-- Acciones: separadas de los datos -->
                <div class="acciones-bloque">
                    <?php if ($kind === 'vencida'): ?>
                        <p style="color:#a11;font-weight:bold;">Esta póliza ya no está vigente: se puede consultar, pero no admite pagos.</p>
                        <?php if ($p['renovacion']): ?>
                        <p style="color:#1b6e2d;font-weight:bold;">Ya iniciaste su renovación: póliza <?= h($p['renovacion']) ?>.</p>
                        <?php else: ?>
                        <form method="POST" action="renovar_poliza.php" style="margin:0;" onsubmit="return confirm('Se va a crear una nueva póliza con los mismos datos y un nuevo vencimiento. ¿Continuar?');">
                            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="numero" value="<?= h($p['numero_poliza']) ?>">
                            <button type="submit" class="btn-accion oscuro">Renovar: nueva póliza con nuevo vencimiento</button>
                        </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($it['cuota'] && ($p['estado'] === 'Activa' || $p['fecha_aprobacion'])): ?>
                        <a href="pasarela_de_pago_cliente.php?id_pago=<?= (int)$it['cuota']['id_pago'] ?>" class="btn-accion">Pagar</a>
                        <?php endif; ?>
                        <?php if ($p['estado'] === 'Activa'): ?>
                        <a href="descargar_poliza.php?numero=<?= h(urlencode($p['numero_poliza'])) ?>" class="btn-accion oscuro" title="Descargar la póliza en PDF">Descargar póliza (PDF)</a>
                        <?php endif; ?>
                        <?php if ($p['estado'] === 'Activa' && $p['fecha_solicitud_baja']): ?>
                        <p style="color:#a11;font-weight:bold;">Baja solicitada el <?= h(fechaAR($p['fecha_solicitud_baja'])) ?>. Mantiene su cobertura hasta el <?= h(fechaAR($p['fecha_vencimiento'])) ?>; no se realizan más cobros ni se renueva.</p>
                        <?php else: ?>
                        <a href="editar_poliza.php?numero=<?= h(urlencode($p['numero_poliza'])) ?>" class="btn-accion oscuro"><?= $p['estado'] === 'Activa' ? 'Cambiar cobertura o pago' : 'Editar' ?></a>
                        <a href="baja_poliza.php?numero=<?= h(urlencode($p['numero_poliza'])) ?>" class="btn-accion peligro">Dar de baja</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
    </tbody>
    <?php
}

// Grilla de un grupo de pólizas
function tablaPolizas(array $items, int &$n): void { ?>
    <div class="tabla-wrap">
        <table class="tabla-grid">
            <thead><tr><th><span style="position:absolute;left:-9999px;">Detalle</span></th><th>Tipo</th><th>Bien</th><th>N° de póliza</th><th>Próxima cuota</th></tr></thead>
            <?php foreach ($items as $it) filaPoliza($it, $n++); ?>
        </table>
    </div>
<?php }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Pólizas</title>
    <link rel="stylesheet" href="styles.css">
    <style>.seccion-titulo { color:#1e5a8e; margin:18px 0 10px; font-size:18px; }</style>
</head>
<body class="pagina-polizas">
    <div class="header-top" style="justify-content: flex-start;">
        <a href="consultar_polizas.php" class="btn-volver" style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">MIS PÓLIZAS</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="usuario_sin_poliza.php">Contratar otra póliza</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container sin-zoom" style="max-width:880px !important;">
        <?php if ($alta): ?>
        <p style="background:#dff5e1;color:#1b6e2d;padding:10px;border-radius:10px;text-align:center;font-weight:bold;">
            Recibimos tu solicitud <?= h($alta) ?>. Un empleado la va a revisar: cuando la apruebe te avisamos para que pagues la primera cuota con Mercado Pago y la póliza quede activa.
        </p>
        <?php endif; ?>
        <?php if ($bajaTexto): ?>
        <p style="background:#dff5e1;color:#1b6e2d;padding:10px;border-radius:10px;text-align:center;font-weight:bold;"><?= h($bajaTexto) ?></p>
        <?php endif; ?>
        <?php if ($editadaTexto): ?>
        <p style="background:#dff5e1;color:#1b6e2d;padding:10px;border-radius:10px;text-align:center;font-weight:bold;"><?= h($editadaTexto) ?></p>
        <?php endif; ?>

        <?php if (!$vehiculos && !$bienes && !$vencidas): ?>
            <h2 class="seccion-titulo">Todavía no tenés pólizas</h2>
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="usuario_sin_poliza.php">CONTRATAR UNA PÓLIZA</a>
        <?php endif; ?>

        <?php $n = 0; if ($vehiculos): ?>
            <h2 class="seccion-titulo">Vehículos</h2>
            <?php tablaPolizas($vehiculos, $n); ?>
        <?php endif; ?>

        <?php if ($bienes): ?>
            <h2 class="seccion-titulo">Bienes personales</h2>
            <?php tablaPolizas($bienes, $n); ?>
        <?php endif; ?>

        <?php if ($vencidas): ?>
            <h2 class="seccion-titulo">Pólizas vencidas</h2>
            <?php tablaPolizas($vencidas, $n); ?>
        <?php endif; ?>

        <div class="social-links">
            <a class="social-link" href="chat_cliente.php" title="Chat con un asesor" aria-label="Chat con un asesor"><img src="img/chat.svg" alt="Chat"></a>
            <a class="social-link" href="https://web.whatsapp.com" target="_blank" rel="noopener" title="WhatsApp" aria-label="WhatsApp"><img src="img/whatsapp.svg" alt="WhatsApp"></a>
            <a class="social-link" href="https://www.instagram.com" target="_blank" rel="noopener" title="Instagram" aria-label="Instagram"><img src="img/instagram.svg" alt="Instagram"></a>
        </div>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active');
        });

        // Botón «•••»: muestra u oculta el detalle y las acciones de la póliza
        function toggleDetalle(id, btn) {
            var fila = document.getElementById(id);
            var abrir = fila.hidden;
            fila.hidden = !abrir;
            btn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        }
    </script>
</body>
</html>
