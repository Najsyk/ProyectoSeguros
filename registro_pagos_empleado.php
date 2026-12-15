<?php
include("admin_helper.php");
requerirRol(['Empleado']);

$q = trim($_GET['q'] ?? '');

// Filtro por estado de la póliza
$ESTADOS = [
    'activa' => 'Activa',
    'paga' => 'Paga (al día)',
    'vencida' => 'Vencida',
    'cancelada' => 'Cancelada',
    'pendiente' => 'Pendiente de aprobación'
];

$elegidos = array_values(
    array_intersect(
        array_keys($ESTADOS),
        (array)($_GET['estado'] ?? [])
    )
);

// Primera carga: mostrar solamente Activas
if (!$elegidos) {
    $elegidos = ['activa'];
}

$filtrando = !empty($_GET['filtrado']) &&
             count($elegidos) < count($ESTADOS);

$busquedaCorta = $q !== '' && mb_strlen($q) < 3 && !preg_match('/^[0-9]+$/', $q);

// Historial de pagos de las pólizas del cliente buscado (por DNI, número de póliza o nombre).
// Nunca se lista todo: solo hay resultados cuando se busca. Cada póliza muestra sus cuotas pagas y la cuota en curso o la siguiente;
// las cuotas de meses futuros no se muestran hasta que llegue su mes. Si paga por año, se muestra solo el año.
$polizas = [];
if ($q !== '' && !$busquedaCorta) {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $st = $conn->prepare("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.frecuencia_pago, p.estado AS estado_poliza, p.motivo_baja, p.fecha_aprobacion, p.fecha_vencimiento,
                                 u.id_usuario AS dni, u.nombre, u.apellido, u.estado AS estado_cuenta" . SQL_BIEN_COLS . "
                          FROM polizas p
                          JOIN clientes c ON c.id_cliente = p.id_cliente
                          JOIN usuarios u ON u.id_usuario = c.id_usuario" . SQL_BIEN_JOINS . "
                          WHERE (p.numero_poliza LIKE ? OR CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ?)
                          ORDER BY u.apellido, u.nombre, p.id_poliza DESC LIMIT 60");
    $st->bind_param("sssss", $like, $like, $like, $like, $like);
    $st->execute();
    $polizas = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    $qp = $conn->prepare("SELECT id_pago, fecha_pago, fecha_pagado, monto, estado_pago, referencia_transaccion, nro_cuota, total_cuotas, metodo
                          FROM pagos WHERE id_poliza = ? AND estado_pago <> 'Anulado' ORDER BY fecha_pago, id_pago");
    foreach ($polizas as &$p) {
        $qp->bind_param("i", $p['id_poliza']);
        $qp->execute();
        $todas = $qp->get_result()->fetch_all(MYSQLI_ASSOC);
        $limite = $p['frecuencia_pago'] === 'Anual' ? date('Y') . '-12-31' : date('Y-m-t');
        $visibles = []; $sinPagar = [];
        foreach ($todas as $c) {
            if ($c['estado_pago'] === 'Confirmado') $visibles[] = $c;   // historial: todo lo pagado
            else $sinPagar[] = $c;
        }
        // Sin pagar: las del período corriente (incluye vencidas); si no hay ninguna, solo la siguiente
        $enPeriodo = array_values(array_filter($sinPagar, fn($c) => $c['fecha_pago'] <= $limite));
        $visibles = array_merge($visibles, $enPeriodo ?: array_slice($sinPagar, 0, 1));
        usort($visibles, fn($a, $b) => [$a['fecha_pago'], $a['id_pago']] <=> [$b['fecha_pago'], $b['id_pago']]);
        $p['cuotas'] = $visibles;

        // Estados de la póliza (una póliza puede cumplir varios: por ejemplo, activa y paga)
        $vencida = ($p['estado_poliza'] === 'Activa' && $p['fecha_vencimiento'] < date('Y-m-d')) || ($p['estado_poliza'] === 'Cancelada' && $p['motivo_baja'] === 'vencimiento');
        $p['estados'] = [];
        if ($vencida) $p['estados'][] = 'vencida';
        elseif ($p['estado_poliza'] === 'Activa') $p['estados'][] = 'activa';
        elseif ($p['estado_poliza'] === 'Cancelada') $p['estados'][] = 'cancelada';
        elseif ($p['estado_poliza'] === 'Pendiente') $p['estados'][] = 'pendiente';
        $pagaAlDia = ($p['estado_poliza'] === 'Activa' || $vencida) && !$enPeriodo && array_filter($todas, fn($c) => $c['estado_pago'] === 'Confirmado');
        if ($pagaAlDia) $p['estados'][] = 'paga';
    }
    unset($p);
    // Se aplica el filtro elegido
    $polizas = array_values(array_filter($polizas, fn($p) => array_intersect($p['estados'], $elegidos)));
}

function estadoCuota(array $c): array {
    if ($c['estado_pago'] === 'Confirmado') return ['PAGADO', 'estado-ok'];
    if ($c['estado_pago'] === 'Rechazado') return ['RECHAZADO', 'estado-malo'];
    return $c['fecha_pago'] < date('Y-m-d') ? ['VENCIDO', 'estado-malo'] : ['PENDIENTE', 'estado-pendiente'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Historial de pagos</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">HISTORIAL DE PAGOS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:700px !important; margin-top:40px;">
    <?php if (isset($_GET['ok'])): ?><div class="aviso-ok">Pago registrado.<?= $_GET['ok'] === 'activada' ? ' La póliza quedó activa.' : '' ?></div><?php endif; ?>
    <?php if (isset($_GET['error'])): ?><div class="aviso-error"><?= h($_GET['error']) ?></div><?php endif; ?>
    <form method="GET" action="registro_pagos_empleado.php" class="form-cliente">
        <div class="form-group">
            <label>BUSCAR POR DNI, N° DE PÓLIZA O NOMBRE</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456 o POL-000123" autocomplete="off">
        </div>
        <details <?= $filtrando ? 'open' : '' ?> style="background:#fff;color:#333;border-radius:12px;padding:8px 12px;">
            <summary style="cursor:pointer;font-weight:bold;color:#1e5a8e;">FILTRAR POR ESTADO DE LA PÓLIZA<?= $filtrando ? ' (' . count($elegidos) . ' elegido/s)' : '' ?></summary>
            <input type="hidden" name="filtrado" value="1">
            <div style="display:flex;flex-direction:column;gap:6px;margin-top:8px;">
                <?php foreach ($ESTADOS as $k => $etq): ?>
                <label style="display:flex;gap:8px;align-items:center;font-size:13px;">
                    <input type="checkbox" name="estado[]" value="<?= h($k) ?>" <?= in_array($k, $elegidos, true) ? 'checked' : '' ?> style="width:auto;margin:0;"> <?= h($etq) ?>
                </label>
                <?php endforeach; ?>
                <small style="font-size:11px;">«Paga» = sin cuotas pendientes hasta el período corriente. Sin tildar nada se muestran todas.</small>
            </div>
        </details>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

<?php if ($q === ''): ?>
    <p style="text-align:center;font-weight:bold;margin-top:20px;">Ingresá el DNI del cliente, el número de póliza o el nombre para ver su historial de pagos.</p>
<?php elseif ($busquedaCorta): ?>
    <p style="text-align:center;font-weight:bold;margin-top:20px;">Escribí al menos 3 letras para buscar.</p>
<?php else: ?>
    <div class="perfil-titulo">PÓLIZAS ENCONTRADAS PARA «<?= h(mb_strtoupper($q)) ?>» (<?= count($polizas) ?>)</div>
    <?php if (!$polizas): ?><p style="text-align:center;font-weight:bold;">No hay pólizas que coincidan con la búsqueda<?= $filtrando ? ' y el estado elegido' : '' ?>.</p><?php endif; ?>

    <?php foreach ($polizas as $p):
        $anual = $p['frecuencia_pago'] === 'Anual';
        $vencida = $p['estado_poliza'] === 'Activa' && $p['fecha_vencimiento'] < date('Y-m-d');
        $puedeCobrar = $p['estado_cuenta'] === 'Activo' && !$vencida && $p['estado_poliza'] !== 'Cancelada'
                       && ($p['estado_poliza'] === 'Activa' || $p['fecha_aprobacion']);
    ?>
    <div class="poliza-bloque">
    <div class="info-box" style="display:block;border-left-color:#4facfe;margin:0 0 14px;">
        <p><strong><?= h($p['numero_poliza']) ?></strong> · <?= h($p['tipo_poliza']) ?><?= marcaModelo($p) !== '' ? ' · ' . h(marcaModelo($p)) : '' ?> · pago <?= $anual ? 'anual' : 'mensual' ?>
            <span class="etiqueta-estado <?= $p['estado_poliza'] === 'Activa' ? 'estado-ok' : ($p['estado_poliza'] === 'Pendiente' ? 'estado-pendiente' : 'estado-malo') ?>"><?= h(strtoupper($vencida ? 'VENCIDA' : $p['estado_poliza'])) ?></span></p>
        <p><small><?= h($p['apellido'] . ', ' . $p['nombre']) ?> · DNI <?= h($p['dni']) ?><?= $p['estado_cuenta'] !== 'Activo' ? ' · cuenta inactiva' : '' ?></small></p>
    </div>

    <?php if (!$p['cuotas']): ?><p style="text-align:center;font-size:13px;">Todavía no tiene cuotas emitidas.</p><?php endif; ?>
    <?php foreach ($p['cuotas'] as $c): [$texto, $clase] = estadoCuota($c); ?>
    <div class="fila-lista" style="border-left-color:<?= $clase === 'estado-ok' ? '#27ae60' : ($clase === 'estado-pendiente' ? '#f39c12' : '#ff4d4d') ?>;">
        <div class="datos">
            <?php if ($anual): ?>Cuota anual · año <?= h(date('Y', strtotime($c['fecha_pago']))) ?>
            <?php else: ?><?= $c['nro_cuota'] ? 'Cuota ' . (int)$c['nro_cuota'] . '/' . (int)$c['total_cuotas'] . ' · ' : '' ?><?= $c['estado_pago'] === 'Confirmado' ? 'del ' : 'vence ' ?><?= h(date('d/m/Y', strtotime($c['fecha_pago']))) ?><?php endif; ?>
            <?= $c['fecha_pagado'] ? ' · pagada el ' . h(date('d/m/Y H:i', strtotime($c['fecha_pagado']))) . ($c['metodo'] ? ' (' . h($c['metodo']) . ')' : '') : '' ?>
            <?php if ($c['referencia_transaccion']): ?><br><small>ref. <?= h($c['referencia_transaccion']) ?></small><?php endif; ?>
        </div>
        <div style="text-align:right;">
            <strong><?= h(dineroAR($c['monto'])) ?></strong><br>
            <span class="etiqueta-estado <?= $clase ?>"><?= $texto ?></span>
            <?php if ($puedeCobrar && in_array($c['estado_pago'], ['Pendiente', 'Rechazado'], true)): ?>
            <form method="POST" action="registrar_pago.php" style="margin:6px 0 0;" onsubmit="return confirm('¿Registrar esta cuota como paga en mostrador? Si es la primera, la póliza se activa.');">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id_pago" value="<?= (int)$c['id_pago'] ?>">
                <input type="hidden" name="q" value="<?= h($q) ?>">
                <button type="submit" style="margin:0;width:auto;padding:5px 12px;font-size:11px;border-radius:8px;">REGISTRAR PAGO</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
