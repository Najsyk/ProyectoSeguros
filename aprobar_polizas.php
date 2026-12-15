<?php
include("admin_helper.php");
require_once __DIR__ . "/calcular_prima.php";
require_once __DIR__ . "/pagos_helper.php";
require_once __DIR__ . "/mailer.php";
requerirRol(['Empleado']);

$mensaje = '';
$esError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id_poliza'] ?? 0);
    $accion = $_POST['accion'] ?? '';

    $st = $conn->prepare("SELECT estado FROM polizas WHERE id_poliza = ? AND fecha_aprobacion IS NULL");
    $st->bind_param("i", $id);
    $st->execute();
    $estado = $st->get_result()->fetch_assoc()['estado'] ?? null;

    // Bienes personales con cotización personalizada (bien fuera del catálogo o valor distinto al de referencia):
    // el empleado tiene que confirmar expresamente que revisó marca, modelo, valor y factura
    $q = $conn->prepare("SELECT (b.id_modelo IS NULL OR b.precio_referencia IS NULL OR ABS(b.valor_estimado - b.precio_referencia) >= 0.01) AS pers
                         FROM poliza_bienespersonales b WHERE b.id_poliza = ?");
    $q->bind_param("i", $id);
    $q->execute();
    $exigeConfirmar = (bool)($q->get_result()->fetch_assoc()['pers'] ?? false);

    if ($estado !== 'Pendiente') {
        $mensaje = "Esa póliza ya no está pendiente."; $esError = true;
    } elseif ($accion === 'aprobar' && $exigeConfirmar && empty($_POST['confirmo_personalizada'])) {
        $mensaje = "Es una cotización personalizada: para aprobarla tenés que confirmar que revisaste la marca, el modelo, el valor declarado y la factura."; $esError = true;
    } elseif ($accion === 'aprobar') {
        // Autos y motos: si el valor de referencia cambió desde la solicitud, el empleado puede elegir actualizarlo antes de aprobar
        if (!empty($_POST['actualizar_valor'])) {
            $q = $conn->prepare("SELECT tipo_poliza FROM polizas WHERE id_poliza = ? AND estado = 'Pendiente' AND fecha_aprobacion IS NULL");
            $q->bind_param("i", $id);
            $q->execute();
            $tp = $q->get_result()->fetch_assoc()['tipo_poliza'] ?? '';
            if ($tp === 'Auto' || $tp === 'Moto') {
                $det = filaDetalle($conn, $tp === 'Auto' ? 'poliza_auto' : 'poliza_moto', $id);
                $ref = $det ? referenciaVehiculo($conn, $tp, (string)$det['marca'], (string)$det['modelo'], (int)$det['anio']) : null;
                if ($ref && $ref['ok']) {
                    $up = $conn->prepare("UPDATE polizas SET valor = ? WHERE id_poliza = ?");
                    $up->bind_param("di", $ref['valor'], $id);
                    $up->execute();
                    registrarValuacion($conn, $id, $tp, (string)$det['marca'], (string)$det['modelo'], (int)$det['anio'], (float)$ref['valor']);
                    auditarAdmin($conn, 'ACTUALIZAR_VALOR', "Póliza id $id: valor actualizado al de referencia vigente (" . dineroAR($ref['valor']) . ")");
                }
            }
        }
        // Para aprobar tiene que estar el monto (prima) calculado
        $calc = calcularPrima($conn, $id);
        if (!$calc['ok']) {
            $mensaje = "No se puede aprobar: " . $calc['motivo'] . ". La póliza necesita tener su monto calculado."; $esError = true;
        } else {
            try {
                // Se aprueba y se generan las cuotas. La póliza se activa cuando se registra el primer pago.
                $cuotas = aprobarPoliza($conn, $id);
                // Queda registrado el valor que el empleado confirmó al aprobar (y quién lo confirmó)
                try {
                    $cv = $conn->prepare("UPDATE valuaciones_vehiculo SET valor_aprobado = (SELECT valor FROM polizas WHERE id_poliza = ?), id_empleado_confirma = ?, fecha_confirmacion = NOW()
                                          WHERE id_valuacion = (SELECT m FROM (SELECT MAX(id_valuacion) AS m FROM valuaciones_vehiculo WHERE id_poliza = ?) t)");
                    $cv->bind_param("iii", $id, $_SESSION['id_usuario'], $id);
                    $cv->execute();
                } catch (Throwable $e) { /* sin la tabla de valuaciones (migración pendiente) la aprobación sigue igual */ }
                auditarAdmin($conn, 'APROBAR_POLIZA', "Póliza id $id aprobada ($cuotas cuota(s) generada(s))");
                $mensaje = "Póliza aprobada. Prima mensual: " . dineroAR($calc['prima_final']) . ". Queda activa cuando se registre el primer pago.";

                // Alerta al cliente con el acceso directo a la pasarela de pago de la primera cuota
                $q = $conn->prepare("SELECT c.id_usuario, p.numero_poliza,
                                            (SELECT g.id_pago FROM pagos g WHERE g.id_poliza = p.id_poliza AND g.estado_pago = 'Pendiente' ORDER BY g.nro_cuota, g.id_pago LIMIT 1) AS id_pago
                                     FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE p.id_poliza = ?");
                $q->bind_param("i", $id);
                $q->execute();
                if ($d = $q->get_result()->fetch_assoc()) {
                    notificar($conn, (int)$d['id_usuario'], 'poliza_aprobada', "Tu póliza {$d['numero_poliza']} fue aprobada",
                              "Para activarla pagá la primera cuota con Mercado Pago.",
                              $d['id_pago'] ? "pasarela_de_pago_cliente.php?id_pago=" . (int)$d['id_pago'] : null);
                }
            } catch (mysqli_sql_exception $e) {
                $mensaje = $e->getMessage(); $esError = true;
            }
        }
    } elseif ($accion === 'rechazar') {
        // El empleado tiene que explicar el motivo: se le envía al cliente como alerta (y por mail)
        $motivo = trim($_POST['motivo_rechazo'] ?? '');
        if (mb_strlen($motivo) < 5) {
            $mensaje = "Para rechazar la póliza escribí el motivo (mínimo 5 caracteres): el cliente lo va a recibir."; $esError = true;
        } elseif (mb_strlen($motivo) > 255) {
            $mensaje = "El motivo puede tener hasta 255 caracteres."; $esError = true;
        } else {
            try {
                // Procedimiento almacenado: cancela la póliza, anula sus cuotas y crea la notificación del cliente
                $call = $conn->prepare("CALL sp_rechazar_poliza(?, ?, ?)");
                $call->bind_param("isi", $id, $motivo, $_SESSION['id_usuario']);
                $call->execute();
                $call->close();
                auditarAdmin($conn, 'RECHAZAR_POLIZA', "Póliza id $id rechazada. Motivo: $motivo");
                $mensaje = "Póliza rechazada. El cliente recibió la alerta con el motivo.";

                try {
                    $q = $conn->prepare("SELECT u.mail, u.nombre, p.numero_poliza FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente
                                         JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE p.id_poliza = ?");
                    $q->bind_param("i", $id);
                    $q->execute();
                    if ($d = $q->get_result()->fetch_assoc()) mailPolizaRechazada($d['mail'], $d['nombre'], $d['numero_poliza'], $motivo);
                } catch (Throwable $e) { /* el mail es un aviso extra: la alerta del panel ya quedó registrada */ }
            } catch (mysqli_sql_exception $e) {
                $mensaje = $e->getMessage(); $esError = true;
            }
        }
    }
}
if (isset($_GET['editada']) && preg_match('/^POL-[0-9]{6}$/', $_GET['editada'])) $mensaje = "Guardamos los cambios de la póliza " . $_GET['editada'] . ".";

$res = $conn->query("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.fecha_inicio,
                            u.nombre, u.apellido, c.dni, c.localidad,
                            (SELECT q.prima_final FROM cotizaciones q WHERE q.id_poliza = p.id_poliza ORDER BY q.id_cotizacion DESC LIMIT 1) AS prima,
                            (SELECT (b.id_modelo IS NULL OR b.precio_referencia IS NULL OR ABS(b.valor_estimado - b.precio_referencia) >= 0.01)
                             FROM poliza_bienespersonales b WHERE b.id_poliza = p.id_poliza LIMIT 1) AS personalizada
                     FROM polizas p
                     JOIN clientes c ON c.id_cliente = p.id_cliente
                     JOIN usuarios u ON u.id_usuario = c.id_usuario
                     WHERE p.estado = 'Pendiente' AND p.fecha_aprobacion IS NULL ORDER BY p.id_poliza");
$pendientes = $res->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pólizas pendientes</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">PÓLIZAS PENDIENTES</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:700px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>
    <?php if (!$pendientes): ?><p style="text-align:center;font-weight:bold;">No hay pólizas pendientes.</p><?php endif; ?>

    <?php foreach ($pendientes as $p): ?>
    <div class="info-box" style="display:block; border-left-color:<?= $p['prima'] !== null ? '#4facfe' : '#f39c12' ?>; margin-bottom:15px;">
        <p><strong><?= h($p['numero_poliza']) ?></strong> · <?= h($p['tipo_poliza']) ?><?= $p['cobertura'] ? ' · ' . h($p['cobertura']) : '' ?></p>
        <p><strong>Cliente:</strong> <?= h($p['nombre'] . ' ' . $p['apellido']) ?> (DNI <?= h($p['dni']) ?>) — <?= h($p['localidad'] ?: 'sin localidad') ?></p>
        <p><strong>Solicitada:</strong> <?= h(date('d/m/Y', strtotime($p['fecha_inicio']))) ?></p>
        <?php if (!empty($p['personalizada'])): ?><p><span class="etiqueta-estado estado-malo">COTIZACIÓN PERSONALIZADA</span> <small>Bien fuera del catálogo o valor modificado: requiere tu revisión.</small></p><?php endif; ?>
        <?php if ($p['prima'] !== null): ?>
            <p><strong>Monto (prima):</strong> <?= h(dineroAR($p['prima'])) ?></p>
        <?php else: ?>
            <p style="color:#a11;font-weight:bold;">Sin monto calculado: no se puede aprobar hasta tener la prima básica cargada y la localidad del cliente.</p>
        <?php endif; ?>
        <div class="form-action" style="margin-top:10px;">
            <a class="btn-submit" style="text-decoration:none;text-align:center;" href="revisar_poliza.php?numero=<?= h(urlencode($p['numero_poliza'])) ?>">REVISAR</a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
