<?php
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);

$st = $conn->prepare("SELECT SUM(p.estado = 'Activa') AS activas, SUM(p.estado IN ('Activa','Pendiente')) AS vigentes
                      FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE c.id_usuario = ?");
$st->bind_param("i", $_SESSION['id_usuario']);
$st->execute();
$n = $st->get_result()->fetch_assoc();
$activas  = (int)($n['activas'] ?? 0);
$vigentes = (int)($n['vigentes'] ?? 0);

// Cartel para pólizas activas que vencen en los próximos días, con acceso directo al pago de la cuota pendiente
const DIAS_AVISO_VENCIMIENTO = 7;
function mostrarAvisoVencimientos(mysqli $conn, int $idUsuario): void {
    $st = $conn->prepare("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.fecha_vencimiento, p.fecha_solicitud_baja,
                                 DATEDIFF(p.fecha_vencimiento, CURDATE()) AS faltan" . SQL_BIEN_COLS . "
                          FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente" . SQL_BIEN_JOINS . "
                          WHERE c.id_usuario = ? AND p.estado = 'Activa'
                            AND p.fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL " . DIAS_AVISO_VENCIMIENTO . " DAY)
                          ORDER BY p.fecha_vencimiento, p.id_poliza");
    $st->bind_param("i", $idUsuario);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
        $dias = (int)$p['faltan'];
        $cuando = $dias === 0 ? 'vence hoy' : ($dias === 1 ? 'vence mañana' : "vence en $dias días");
        $bien = marcaModelo($p);
        $cuota = empty($p['fecha_solicitud_baja']) ? cuotaVigente($conn, (int)$p['id_poliza']) : null;
        ?>
        <div class="info-box" style="display:block;border-left-color:#ff4d4d;margin-bottom:12px;">
            <p><strong>⚠ Tu póliza <?= h($p['numero_poliza']) ?> <?= h($cuando) ?></strong></p>
            <p><?= h($p['tipo_poliza']) ?><?= $bien !== '' ? ' · ' . h($bien) : '' ?> · vence el <?= h(date('d/m/Y', strtotime($p['fecha_vencimiento']))) ?></p>
            <?php if (!empty($p['fecha_solicitud_baja'])): ?>
                <p>Pediste la baja: mantiene su cobertura hasta esa fecha y no se renueva.</p>
            <?php elseif ($cuota): $venc = $cuota['fecha_pago'] < date('Y-m-d'); ?>
                <p>Tenés una cuota pendiente de <strong><?= h(dineroAR($cuota['monto'])) ?></strong> (<?= $venc ? 'venció' : 'vence' ?> el <?= h(date('d/m/Y', strtotime($cuota['fecha_pago']))) ?>). Pagala para que tu póliza siga al día.</p>
            <?php else: ?>
                <p>No tenés cuotas pendientes. Al vencer se reevalúa y, si no hay deuda, se renueva sola con la misma cobertura.</p>
            <?php endif; ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid #dbe4ef;">
                <?php if ($cuota): ?><a class="btn-submit" style="flex:none;text-decoration:none;text-align:center;padding:8px 16px;font-size:12px;" href="pasarela_de_pago_cliente.php?id_pago=<?= (int)$cuota['id_pago'] ?>">PAGAR AHORA</a><?php endif; ?>
                <a class="btn-cancel" style="flex:none;text-decoration:none;text-align:center;padding:8px 16px;font-size:12px;height:auto;" href="mis_polizas.php">VER MIS PÓLIZAS</a>
            </div>
        </div>
        <?php
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consultar por</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-end;">
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="position: relative; right: 0; transform: none; margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu" style="top: 50px; right: 30px;">
            <a href="consultar_polizas.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container" style="max-width: 500px !important;">
        <h1 class="page-title" style="margin-bottom: 30px; max-width: 300px; margin-left: auto; margin-right: auto;">CONSULTAR POR</h1>
        <?php
            vencerPolizas($conn);                                              // pasa a "vencida" lo que terminó su vigencia
            avisarCuotasVencidas($conn, (int)$_SESSION['id_usuario']);         // avisa de las cuotas vencidas (una vez por cuota)
            avisarReevaluacion($conn, (int)$_SESSION['id_usuario']);           // meses 10, 11 y 12: aviso de reevaluación anual
            mostrarAvisoVencimientos($conn, (int)$_SESSION['id_usuario']);     // cartel: póliza por vencer en 7 días
            mostrarNotificaciones($conn, (int)$_SESSION['id_usuario']);
        ?>
        <div style="display: flex; flex-direction: column; gap: 15px;">
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="mis_polizas.php">MIS PÓLIZAS</a>
            <?php if ($activas > 0): ?>
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="registro_pagos.php">REGISTROS DE PAGO</a>
            <?php endif; ?>
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="usuario_sin_poliza.php">AGREGAR/CONSULTAR PÓLIZA</a>
            <?php if ($activas > 0): ?>
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="comunicar_siniestro.php">COMUNICAR SINIESTRO</a>
            <?php endif; ?>
            <?php if ($vigentes > 0): ?>
            <a class="desplegable-toggle sin-flecha" style="justify-content:center;" href="baja_poliza.php">BAJA DE PÓLIZA</a>
            <?php endif; ?>
        </div>
    </div>


    <div class="social-links">
        <a class="social-link" href="chat_cliente.php" title="Chat con un asesor" aria-label="Chat con un asesor"><img src="img/chat.svg" alt="Chat"></a>
        <a class="social-link" href="https://web.whatsapp.com" target="_blank" rel="noopener" title="WhatsApp" aria-label="WhatsApp"><img src="img/whatsapp.svg" alt="WhatsApp"></a>
        <a class="social-link" href="https://www.instagram.com" target="_blank" rel="noopener" title="Instagram" aria-label="Instagram"><img src="img/instagram.svg" alt="Instagram"></a>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active');
        });
    </script>
</body>
</html>
