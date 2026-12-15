<?php
// Edición de una póliza del cliente.
//  * Pendiente sin pagos: se pueden corregir los datos (cobertura, forma de pago, valor, combustible).
//  * Activa: solo se puede CAMBIAR LA COBERTURA. Se muestra la nueva cuota y, al confirmar, el cambio rige de inmediato.
//    El valor del bien no se revalúa a mitad de año. Mensual: la cuota del período no cambia y la diferencia se suma o resta en la próxima.
//    Anual: diferencia proporcional a los días que quedan (orden de pago o reintegro).
include("admin_helper.php");
require_once __DIR__ . "/calcular_prima.php";
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);

$numero = trim($_GET['numero'] ?? $_POST['numero'] ?? '');
$st = $conn->prepare("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.valor, p.estado, p.fecha_aprobacion,
                             p.fecha_inicio, p.fecha_vencimiento, p.fecha_solicitud_baja, p.motivo_baja
                      FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente
                      WHERE p.numero_poliza = ? AND p.estado <> 'Cancelada' AND c.id_usuario = ?");
$st->bind_param("si", $numero, $_SESSION['id_usuario']);
$st->execute();
$poliza = $st->get_result()->fetch_assoc();
if (!$poliza) { header("Location: mis_polizas.php"); exit; }
$id = (int)$poliza['id_poliza'];

$esBienes = $poliza['tipo_poliza'] === 'Bienes personales';
$coberturas = $esBienes ? COBERTURAS_BIENES : ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'];
$combustibles = ['nafta' => 'NAFTA', 'gasoil' => 'GASOIL', 'gnc' => 'GNC', 'otros' => 'OTROS'];
$claseEstado = ['Activa' => 'estado-ok', 'Pendiente' => 'estado-pendiente', 'Cancelada' => 'estado-malo'];
$esVehiculo = in_array($poliza['tipo_poliza'], ['Auto', 'Moto'], true);
$din = fn($n) => dineroAR($n);

$combustible = null;
if ($poliza['tipo_poliza'] === 'Auto') {
    $q = $conn->prepare("SELECT combustible FROM poliza_auto WHERE id_poliza = ?");
    $q->bind_param("i", $id);
    $q->execute();
    $combustible = $q->get_result()->fetch_assoc()['combustible'] ?? null;
}

$cotActual = ultimaPrima($conn, $id) ?: [];   // prima vigente antes de editar

$st = $conn->prepare("SELECT COUNT(*) AS n FROM pagos WHERE id_poliza = ? AND estado_pago = 'Confirmado'");
$st->bind_param("i", $id);
$st->execute();
$tienePagos = (int)$st->get_result()->fetch_assoc()['n'] > 0;
$vencida = polizaVencida($poliza);
$modoCambio = $poliza['estado'] === 'Activa' && $tienePagos && !$vencida && empty($poliza['fecha_solicitud_baja']);
$deuda = $poliza['estado'] === 'Activa' ? deudaPoliza($conn, $id) : ['cuotas' => 0, 'monto' => 0.0];

$bloqueo = '';
if (!empty($poliza['fecha_solicitud_baja'])) $bloqueo = "La baja de esta póliza ya fue solicitada: no se puede modificar.";
elseif ($vencida) $bloqueo = "La póliza está vencida: no se puede modificar. Podés renovarla desde «Mis pólizas».";
elseif ($tienePagos && !$modoCambio) $bloqueo = "Esta póliza ya tiene pagos registrados: no se puede modificar. Si algo cambió, pedí la baja y contratá una nueva.";
elseif ($modoCambio && $deuda['cuotas'] > 0) $bloqueo = "Tenés " . (int)$deuda['cuotas'] . " cuota(s) sin pagar por " . dineroAR($deuda['monto']) . ": regularizá la deuda antes de cambiar la cobertura.";

$conCobertura = true;
$errores = [];
$sim = null; $dif = null; $plan = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$bloqueo) {
    csrfCheck();
    if ($modoCambio) {
        // ----- Cambio de cobertura y/o de forma de pago de una póliza activa -----
        $nueva = $_POST['cobertura'] ?? '';
        $nuevaFrec = $_POST['frecuencia_pago'] ?? '';
        $accion = $_POST['accion'] ?? 'simular';
        $cambiaCob = $nueva !== (string)$poliza['cobertura'];
        $cambiaFrec = $nuevaFrec !== $poliza['frecuencia_pago'];
        if (!in_array($nueva, $coberturas, true)) $errores[] = "Elegí la cobertura.";
        elseif (!in_array($nuevaFrec, ['Mensual', 'Anual'], true)) $errores[] = "Elegí la forma de pago.";
        elseif (!$cambiaCob && !$cambiaFrec) $errores[] = "Elegiste la misma cobertura y la misma forma de pago que ya tenés: cambiá al menos una.";
        elseif (!$cotActual) $errores[] = "No hay una prima vigente para comparar.";
        else {
            $ctx = contextoPoliza($conn, $id);   // en una póliza activa el valor del bien no se revalúa
            if ($ctx) $ctx['cobertura'] = $nueva;
            $sim = $ctx ? cotizarPrima($conn, $ctx) : ['ok' => false, 'motivo' => 'Póliza inexistente'];
            if (!$sim['ok']) { $errores[] = "No se pudo calcular la nueva cuota: " . $sim['motivo']; $sim = null; }
            else {
                if ($cambiaFrec) {
                    $plan = planCambioFormaPago($conn, $poliza, $cotActual, $sim, $nuevaFrec, $cambiaCob);
                    if (!$plan['ok']) { $errores[] = $plan['motivo']; $sim = null; $plan = null; }
                }
                if ($sim && $accion === 'confirmar') {
                    $conn->begin_transaction();
                    try {
                        $viejo = ultimaPrima($conn, $id);
                        if ($cambiaCob) {
                            $up = $conn->prepare("UPDATE polizas SET cobertura = ? WHERE id_poliza = ? AND estado = 'Activa'");
                            $up->bind_param("si", $nueva, $id);
                            $up->execute();
                            $calc = calcularPrima($conn, $id);
                            if (!$calc['ok']) throw new RuntimeException($calc['motivo']);
                        }
                        $msg = $cambiaFrec ? aplicarCambioFormaPago($conn, $id, $poliza, $plan, $nuevaFrec)
                                           : reajustarCuotasPorPrima($conn, $id, $viejo, 'cambio de cobertura')['mensaje'];
                        auditarAdmin($conn, 'CAMBIO_POLIZA', mb_substr("Póliza {$poliza['numero_poliza']}: cobertura " . ($poliza['cobertura'] ?: '-') . " -> $nueva; pago {$poliza['frecuencia_pago']} -> $nuevaFrec; prima mensual "
                            . dineroAR($viejo['prima_final']) . " -> " . dineroAR($sim['prima_final']), 0, 250));
                        $conn->commit();
                        $_SESSION['flash_poliza'] = "Actualizaste la póliza {$poliza['numero_poliza']}: cobertura «$nueva», pago " . strtolower($nuevaFrec) . ". Cuota mensual: " . dineroAR($sim['prima_final']) . ". " . $msg;
                        header("Location: mis_polizas.php?editada=" . urlencode($poliza['numero_poliza']));
                        exit;
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $errores[] = "No se pudo aplicar el cambio. No se guardó ningún cambio.";
                        $sim = null; $plan = null;
                    }
                } elseif ($sim) {
                    $dif = $cambiaFrec ? null : diferenciaCambioPrima($poliza, $cotActual, $sim);
                }
            }
        }
    } else {
        // ----- Póliza pendiente sin pagos: se corrigen los datos -----
        $frecuencia = $_POST['frecuencia_pago'] ?? '';
        $cobertura  = $_POST['cobertura'] ?? '';
        $comb       = $_POST['combustible'] ?? '';
        $valorIn    = $esVehiculo ? (string)($poliza['valor'] ?? '') : ($_POST['valor'] ?? '');
        if ($esVehiculo) {   // el valor de un vehículo lo define el sistema
            $dv = filaDetalle($conn, $poliza['tipo_poliza'] === 'Auto' ? 'poliza_auto' : 'poliza_moto', $id);
            $vs = valorVehiculo($conn, $poliza['tipo_poliza'], (string)($dv['marca'] ?? ''), (string)($dv['modelo'] ?? ''), (int)($dv['anio'] ?? 0));
            if ($vs !== null) $valorIn = (string)$vs;
        }
        if (!is_numeric($valorIn) || (float)$valorIn <= 0 || (float)$valorIn > 9999999999) $errores[] = "Ingresá un valor válido.";
        if (!in_array($frecuencia, ['Mensual', 'Anual'], true)) $errores[] = "Elegí la forma de pago.";
        if (!in_array($cobertura, $coberturas, true)) $errores[] = "Elegí la cobertura.";
        if ($combustible !== null && !isset($combustibles[$comb])) $errores[] = "Elegí el combustible.";

        if (!$errores) {
            $conn->begin_transaction();
            try {
                $valorNuevo = (float)$valorIn;
                $up = $conn->prepare("UPDATE polizas SET frecuencia_pago = ?, cobertura = ?, valor = ? WHERE id_poliza = ?");
                $up->bind_param("ssdi", $frecuencia, $cobertura, $valorNuevo, $id);
                $up->execute();
                if ($poliza['tipo_poliza'] === 'Bicicleta') {
                    $up = $conn->prepare("UPDATE poliza_bici SET valor_aproximado = ? WHERE id_poliza = ?");
                    $up->bind_param("di", $valorNuevo, $id);
                    $up->execute();
                } elseif ($esBienes) {
                    $up = $conn->prepare("UPDATE poliza_bienespersonales SET valor_estimado = ? WHERE id_poliza = ?");
                    $up->bind_param("di", $valorNuevo, $id);
                    $up->execute();
                    $up = $conn->prepare("UPDATE polizas SET monto_cubierto = ? WHERE id_poliza = ?");
                    $up->bind_param("di", $valorNuevo, $id);
                    $up->execute();
                }
                if ($combustible !== null) {
                    $up = $conn->prepare("UPDATE poliza_auto SET combustible = ? WHERE id_poliza = ?");
                    $up->bind_param("si", $comb, $id);
                    $up->execute();
                }
                // Si no se puede recalcular la prima se cancela todo
                $calc = calcularPrima($conn, $id);
                if (!$calc['ok']) throw new RuntimeException($calc['motivo']);
                // Las cuotas sin pagar se rehacen con la prima nueva, solo si la póliza ya fue aprobada
                $cuotasNuevas = (!empty($poliza['fecha_aprobacion'])) ? regenerarCuotas($conn, $id) : 0;
                $antes = $cotActual['prima_final'] ?? null;
                $detalleAud = "Póliza {$poliza['numero_poliza']} modificada: cobertura " . ($poliza['cobertura'] ?: '-') . " -> $cobertura"
                            . "; pago {$poliza['frecuencia_pago']} -> $frecuencia; prima mensual " . ($antes !== null ? dineroAR($antes) : '-') . " -> " . dineroAR($calc['prima_final'])
                            . ($cuotasNuevas ? "; cuotas regeneradas: $cuotasNuevas" : '');
                auditarAdmin($conn, 'EDITAR_POLIZA', mb_substr($detalleAud, 0, 250));
                $conn->commit();
                header("Location: mis_polizas.php?editada=" . urlencode($poliza['numero_poliza']));
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                $errores[] = get_class($e) === 'RuntimeException' ? "No se pudo recalcular la prima: " . $e->getMessage() . ". No se guardó ningún cambio." : "No se pudieron guardar los cambios.";
            }
        }
    }
}

$vFrecuencia = $_POST['frecuencia_pago'] ?? $poliza['frecuencia_pago'];
$vValor      = $_POST['valor'] ?? $poliza['valor'];
$vCobertura  = $_POST['cobertura'] ?? $poliza['cobertura'];
$vComb       = $_POST['combustible'] ?? $combustible;
$volver = 'mis_polizas.php';
$estiloSel = 'width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $modoCambio ? 'Cambiar cobertura o forma de pago' : 'Editar póliza' ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="<?= h($volver) ?>" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);"><?= $modoCambio ? 'CAMBIAR COBERTURA O PAGO' : 'EDITAR PÓLIZA' ?></h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="inicio.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:500px !important; margin-top:40px;">
    <?php if ($errores): ?><div class="aviso-error"><?php foreach ($errores as $e): ?><div><?= h($e) ?></div><?php endforeach; ?></div><?php endif; ?>

    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Póliza:</strong> <?= h($poliza['numero_poliza']) ?> · <?= h($poliza['tipo_poliza']) ?>
            <span class="etiqueta-estado <?= $claseEstado[$poliza['estado']] ?? '' ?>"><?= h(strtoupper($poliza['estado'])) ?></span></p>
        <p><strong>Cobertura actual:</strong> <?= h($poliza['cobertura'] ?: 'sin cobertura elegida') ?></p>
        <?php if ($cotActual): ?><p><strong>Prima mensual actual:</strong> <?= h($din($cotActual['prima_final'])) ?><?= $cotActual['prima_anual'] !== null ? ' · <strong>pago anual:</strong> ' . h($din($cotActual['prima_anual'])) : '' ?></p><?php endif; ?>
        <?php if ($modoCambio): ?>
        <p style="font-size:12px;">El cambio rige de inmediato. El valor de tu bien no se revalúa a mitad de año: se actualiza en la renovación.</p>
        <?php else: ?>
        <p style="font-size:12px;">Al guardar, la prima y las cuotas sin pagar se vuelven a calcular con los nuevos datos.</p>
        <?php endif; ?>
    </div>

<?php if ($bloqueo): ?>
    <div class="aviso-faltantes"><?= h($bloqueo) ?></div>
    <div class="form-action"><button type="button" class="btn-cancel" onclick="window.location.href='<?= h($volver) ?>'">VOLVER</button></div>

<?php elseif ($modoCambio): ?>
    <?php $selCob = $_POST['cobertura'] ?? $poliza['cobertura']; $selFrec = $_POST['frecuencia_pago'] ?? $poliza['frecuencia_pago']; ?>
    <form method="POST" action="editar_poliza.php" class="form-cliente" style="margin-top:15px;">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="numero" value="<?= h($poliza['numero_poliza']) ?>">
        <input type="hidden" name="accion" value="simular">
        <div class="form-group">
            <label>COBERTURA</label>
            <select name="cobertura" required style="<?= $estiloSel ?>">
                <?php foreach ($coberturas as $c): ?><option value="<?= h($c) ?>" <?= $selCob === $c ? 'selected' : '' ?>><?= h(mb_strtoupper($c)) ?><?= $c === $poliza['cobertura'] ? ' (actual)' : '' ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>FORMA DE PAGO</label>
            <select name="frecuencia_pago" required style="<?= $estiloSel ?>">
                <?php foreach (['Mensual', 'Anual'] as $f): ?><option value="<?= $f ?>" <?= $selFrec === $f ? 'selected' : '' ?>><?= strtoupper($f) ?><?= $f === $poliza['frecuencia_pago'] ? ' (actual)' : '' ?></option><?php endforeach; ?>
            </select>
        </div>
        <p class="chica" style="text-align:center;">Podés cambiar la cobertura, la forma de pago o las dos cosas. Antes de confirmar vas a ver cuánto cambia.</p>
        <div class="form-action">
            <button type="submit" class="btn-submit">VER CAMBIOS</button>
            <button type="button" class="btn-cancel" onclick="window.location.href='<?= h($volver) ?>'">CANCELAR</button>
        </div>
    </form>

    <?php if ($sim && ($dif || $plan)): ?>
    <div class="tarjeta">
        <h3>Con «<?= h($_POST['cobertura']) ?>» y pago <?= h(strtolower($_POST['frecuencia_pago'])) ?></h3>
        <div class="monto-grande"><?= h($din($sim['prima_final'])) ?> <small style="font-size:13px;font-weight:normal;">por mes</small></div>
        <div class="chica">Pagando todo el año: <?= h($din($sim['prima_anual'])) ?>. Tu prima actual: <?= h($din($cotActual['prima_final'])) ?> por mes<?= $cotActual['prima_anual'] !== null ? ' · ' . h($din($cotActual['prima_anual'])) . ' por año' : '' ?>.</div>
        <?php if ($plan): ?>
            <div class="aviso-amarillo"><?= h($plan['texto']) ?></div>
        <?php elseif ($dif['modo'] === 'mensual'): ?>
            <div class="aviso-amarillo">La cuota de este período no cambia. Desde la próxima pasás a pagar <?= h($din($sim['prima_final'])) ?>.
            <?php if (abs($dif['monto']) >= 0.01): ?>Además, en la próxima cuota se <?= $dif['monto'] > 0 ? 'suma' : 'descuenta' ?> la diferencia de este período: <?= h($din(abs($dif['monto']))) ?>.<?php endif; ?></div>
        <?php elseif ($dif['monto'] >= 0.01): ?>
            <div class="aviso-amarillo">Como pagás por año, la diferencia se calcula sobre los <?= (int)$dif['dias'] ?> días de vigencia que quedan: tenés que pagar <?= h($din($dif['monto'])) ?>. Se genera una orden de pago.</div>
        <?php elseif ($dif['monto'] <= -0.01): ?>
            <div class="aviso-amarillo">Como pagás por año, la diferencia se calcula sobre los <?= (int)$dif['dias'] ?> días de vigencia que quedan: te corresponde un reintegro de <?= h($din(abs($dif['monto']))) ?>. Queda registrado y te avisamos.</div>
        <?php else: ?>
            <div class="aviso-amarillo">No hay diferencia para cobrar ni reintegrar.</div>
        <?php endif; ?>
    </div>
    <form method="POST" action="editar_poliza.php" class="form-cliente" style="margin-top:12px;"
          onsubmit="return confirm('¿Confirmás el cambio? Rige de inmediato.');">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="numero" value="<?= h($poliza['numero_poliza']) ?>">
        <input type="hidden" name="accion" value="confirmar">
        <input type="hidden" name="cobertura" value="<?= h($_POST['cobertura']) ?>">
        <input type="hidden" name="frecuencia_pago" value="<?= h($_POST['frecuencia_pago']) ?>">
        <button type="submit" class="btn-submit">CONFIRMAR CAMBIO</button>
    </form>
    <?php endif; ?>

<?php else: ?>
    <form method="POST" action="editar_poliza.php" class="form-cliente" style="margin-top:15px;">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="numero" value="<?= h($poliza['numero_poliza']) ?>">

        <div class="form-group">
            <label><?= $esBienes ? 'SUMA ASEGURADA' : 'VALOR DEL ' . ($poliza['tipo_poliza'] === 'Bicicleta' ? 'BIEN' : 'VEHÍCULO') ?> (pesos)</label>
            <?php if ($esVehiculo): ?>
                <input type="text" value="<?= h(dineroAR($poliza['valor'] ?? 0)) ?>" readonly>
                <div class="aviso-campo" style="color:#1e5a8e;">Lo define el sistema según la marca, el modelo y el año.</div>
            <?php else: ?>
                <input type="number" name="valor" min="1" step="0.01" value="<?= h($vValor) ?>" required>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>FORMA DE PAGO</label>
            <select name="frecuencia_pago" required style="<?= $estiloSel ?>">
                <?php foreach (['Mensual', 'Anual'] as $f): ?><option value="<?= $f ?>" <?= $vFrecuencia === $f ? 'selected' : '' ?>><?= strtoupper($f) ?></option><?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label>COBERTURA</label>
            <select name="cobertura" required style="<?= $estiloSel ?>">
                <option value="" disabled <?= in_array($vCobertura, $coberturas, true) ? '' : 'selected' ?>>Seleccionar</option>
                <?php foreach ($coberturas as $c): ?><option value="<?= h($c) ?>" <?= $vCobertura === $c ? 'selected' : '' ?>><?= h(mb_strtoupper($c)) ?></option><?php endforeach; ?>
            </select>
        </div>

        <?php if ($combustible !== null): ?>
        <div class="form-group">
            <label>TIPO DE COMBUSTIBLE</label>
            <select name="combustible" required style="<?= $estiloSel ?>">
                <?php foreach ($combustibles as $k => $v): ?><option value="<?= $k ?>" <?= $vComb === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>

        <div class="form-action">
            <button type="submit" class="btn-submit">GUARDAR CAMBIOS</button>
            <button type="button" class="btn-cancel" onclick="window.location.href='<?= h($volver) ?>'">CANCELAR</button>
        </div>
    </form>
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
