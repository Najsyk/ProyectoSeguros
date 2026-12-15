<?php
// Mercado Pago devuelve al cliente acá. El pago se vuelve a consultar a la API de Mercado Pago:
// nunca se confía en lo que llega por la dirección del navegador.
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);

$paymentId = preg_replace('/[^0-9]/', '', (string)($_GET['payment_id'] ?? $_GET['collection_id'] ?? ''));
$estadoUrl = (string)($_GET['status'] ?? $_GET['collection_status'] ?? '');

$titulo = 'Resultado del pago';
$mensaje = '';
$tipo = 'error';
$activada = false;
$cuota = null;

if ($paymentId !== '') {
    $r = mpLlamar('GET', '/v1/payments/' . $paymentId);
    if ($r['http'] === 200 && is_array($r['json'])) {
        $res = aplicarPagoMP($conn, $r['json']);
        if (!empty($res['id_pago'])) $cuota = cuotaDeCliente($conn, (int)$res['id_pago'], (int)$_SESSION['id_usuario']);
        if (!$cuota) {
            $mensaje = 'Ese pago no corresponde a ninguna de tus cuotas.';
        } elseif (!empty($res['ok'])) {
            $tipo = 'ok';
            $activada = !empty($res['activada']);
            $mensaje = '¡Pago acreditado! Ya registramos tu cuota.';
            auditarAdmin($conn, 'PAGO_CUOTA', "Cuota {$cuota['id_pago']} de la póliza {$cuota['numero_poliza']} pagada (Mercado Pago $paymentId)");
        } elseif (($res['estado'] ?? '') === 'approved') {
            $mensaje = $res['error'] ?? 'No se pudo registrar el pago. Comunicate con nosotros.';
        } elseif (in_array($res['estado'] ?? '', ['pending', 'in_process', 'authorized'], true)) {
            $tipo = 'pendiente';
            $mensaje = 'Tu pago está pendiente de acreditación. Cuando se acredite, la cuota se marca como paga.';
        } else {
            $mensaje = 'El pago fue rechazado o cancelado. Podés intentarlo de nuevo.';
        }
    } else {
        $mensaje = 'No pudimos consultar el pago en Mercado Pago. Si te cobraron, comunicate con nosotros con el número ' . $paymentId . '.';
    }
} else {
    $mensaje = $estadoUrl === 'pending' ? 'Tu pago está pendiente de acreditación.' : 'No se completó el pago. Podés intentarlo de nuevo cuando quieras.';
    if ($estadoUrl === 'pending') $tipo = 'pendiente';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Resultado del pago</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="registro_pagos.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">RESULTADO DEL PAGO</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="consultar_polizas.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:460px !important; margin-top:40px;">
    <div class="<?= $tipo === 'ok' ? 'aviso-ok' : ($tipo === 'pendiente' ? 'aviso-faltantes' : 'aviso-error') ?>" style="text-align:center;"><?= h($mensaje) ?></div>
    <?php if ($cuota): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Póliza:</strong> <?= h($cuota['numero_poliza']) ?> · <?= h($cuota['tipo_poliza']) ?></p>
        <p><strong>Cuota:</strong> <?= $cuota['nro_cuota'] ? (int)$cuota['nro_cuota'] . ' de ' . (int)$cuota['total_cuotas'] : '—' ?> · <?= h(dineroAR($cuota['monto'])) ?></p>
        <?php if ($activada): ?><p style="color:#1b6e2d;font-weight:bold;">Tu póliza quedó activa: la cobertura ya está vigente.</p><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="form-action">
        <button type="button" class="btn-cancel" onclick="window.location.href='mis_polizas.php'">MIS PÓLIZAS</button>
        <button type="button" class="btn-submit" onclick="window.location.href='registro_pagos.php'">MIS PAGOS</button>
    </div>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
