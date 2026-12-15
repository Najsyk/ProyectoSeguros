<?php
include("admin_helper.php");
requerirRol(['Empleado']);

// Pendientes que el empleado tiene que atender (solo de cuentas activas)
$polizasPend = (int)$conn->query("SELECT COUNT(*) FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente
                                  JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE p.estado = 'Pendiente' AND p.fecha_aprobacion IS NULL AND u.estado = 'Activo'")->fetch_row()[0];
$porVencer = (int)$conn->query("SELECT COUNT(*) FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                                WHERE p.estado = 'Activa' AND u.estado = 'Activo' AND p.fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetch_row()[0];
try {   // conversaciones abiertas con mensajes del cliente sin leer
    $chatsPend = (int)$conn->query("SELECT COUNT(DISTINCT c.id) FROM chats c JOIN mensajes m ON m.chat_id = c.id
                                    WHERE c.estado = 'abierto' AND m.autor = 'cliente' AND m.leido_por_empleado = 0")->fetch_row()[0];
} catch (Throwable $e) { $chatsPend = 0; }
try {   // solicitudes de contacto enviadas por clientes desde el formulario de solicitud
    $solicitudesPend = (int)$conn->query("SELECT COUNT(*) FROM solicitudes s JOIN usuarios u ON u.id_usuario = s.id_usuario
                                          WHERE s.estado = 'Nueva' AND u.estado = 'Activo'")->fetch_row()[0];
} catch (Throwable $e) { $solicitudesPend = 0; }
try { $devPend = (int)$conn->query("SELECT COUNT(*) FROM devoluciones WHERE estado = 'Pendiente'")->fetch_row()[0]; } catch (Throwable $e) { $devPend = 0; }
$siniestrosPend = (int)$conn->query("SELECT COUNT(*) FROM siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza
                                     JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                                     WHERE s.estado = 'Recibido' AND u.estado = 'Activo'")->fetch_row()[0];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Empleado</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-end;">
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="position: relative; right: 0; transform: none; margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu" style="top: 50px; right: 30px;">
            <a href="empleado.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container" style="max-width: 800px !important;">
        <h1 class="page-title" style="margin-bottom: 40px; max-width: 300px; margin-left: auto; margin-right: auto;">PANEL EMPLEADO</h1>

        <?php if (isset($_GET['baja']) && preg_match('/^POL-[0-9]{6}$/', $_GET['baja'])): ?>
        <p class="aviso-ok">Se registró la baja de la póliza <?= h($_GET['baja']) ?>. Si estaba activa, mantiene la cobertura hasta su vencimiento.</p>
        <?php endif; ?>

        <?php if ($polizasPend > 0 || $siniestrosPend > 0 || $porVencer > 0 || $chatsPend > 0 || $solicitudesPend > 0 || $devPend > 0): ?>
        <div class="alerta-pendientes">
            <strong>🔔 Tenés tareas pendientes</strong><br>
            <?php if ($polizasPend > 0): ?>• <a href="aprobar_polizas.php"><?= $polizasPend ?> póliza<?= $polizasPend > 1 ? 's' : '' ?> por aprobar</a><br><?php endif; ?>
            <?php if ($solicitudesPend > 0): ?>• <a href="solicitudes.php"><?= $solicitudesPend ?> solicitud<?= $solicitudesPend > 1 ? 'es' : '' ?> de cliente<?= $solicitudesPend > 1 ? 's' : '' ?> por revisar</a><br><?php endif; ?>
            <?php if ($siniestrosPend > 0): ?>• <a href="siniestros.php"><?= $siniestrosPend ?> siniestro<?= $siniestrosPend > 1 ? 's' : '' ?> sin resolver</a><br><?php endif; ?>
            <?php if ($chatsPend > 0): ?>• <a href="chat_empleado.php"><?= $chatsPend ?> conversación<?= $chatsPend > 1 ? 'es' : '' ?> de chat con mensajes sin leer</a><br><?php endif; ?>
            <?php if ($devPend > 0): ?>• <a href="devoluciones.php"><?= $devPend ?> reintegro<?= $devPend > 1 ? 's' : '' ?> por realizar</a><br><?php endif; ?>
            <?php if ($porVencer > 0): ?>• <a href="polizas_por_vencer.php"><?= $porVencer ?> póliza<?= $porVencer > 1 ? 's' : '' ?> por vencer en 30 días</a><?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="panel-columnas">

            <div class="desplegable">
                <button type="button" class="desplegable-toggle"><span>CLIENTES<?php if ($siniestrosPend + $solicitudesPend > 0): ?><span class="badge-alerta"><?= $siniestrosPend + $solicitudesPend ?></span><?php endif; ?></span></button>
                <div class="desplegable-opciones">
                    <a class="opcion" href="alta_cliente.php">ALTA CLIENTE</a>
                    <a class="opcion" href="baja_cliente.php">BAJA CLIENTE</a>
                    <a class="opcion" href="solicitudes.php">SOLICITUDES DE CLIENTES<?php if ($solicitudesPend > 0): ?><span class="badge-alerta"><?= $solicitudesPend ?></span><?php endif; ?></a>
                    <a class="opcion" href="siniestros.php">SINIESTROS DE CLIENTE<?php if ($siniestrosPend > 0): ?><span class="badge-alerta"><?= $siniestrosPend ?></span><?php endif; ?></a>
                </div>
            </div>

            <div class="desplegable">
                <button type="button" class="desplegable-toggle"><span>PÓLIZAS<?php if ($polizasPend + $porVencer + $devPend > 0): ?><span class="badge-alerta"><?= $polizasPend + $porVencer + $devPend ?></span><?php endif; ?></span></button>
                <div class="desplegable-opciones">
                    <a class="opcion" href="consultar_poliza.php">CONSULTAR PÓLIZA DE CLIENTE</a>
                    <a class="opcion" href="cotizacion_empleado.php">COTIZAR VEHÍCULO / BIEN</a>
                    <a class="opcion" href="alta_poliza.php">ALTA PÓLIZA</a>
                    <a class="opcion" href="baja_poliza.php">BAJA PÓLIZA</a>
                    <a class="opcion" href="polizas_por_vencer.php">PÓLIZAS POR VENCER<?php if ($porVencer > 0): ?><span class="badge-alerta"><?= $porVencer ?></span><?php endif; ?></a>
                    <a class="opcion" href="devoluciones.php">REINTEGROS<?php if ($devPend > 0): ?><span class="badge-alerta"><?= $devPend ?></span><?php endif; ?></a>
                    <a class="opcion" href="aprobar_polizas.php">PÓLIZAS PENDIENTES<?php if ($polizasPend > 0): ?><span class="badge-alerta"><?= $polizasPend ?></span><?php endif; ?></a>
                </div>
            </div>

            <a class="desplegable-toggle sin-flecha" href="registro_pagos_empleado.php">HISTORIAL DE PAGOS</a>

        </div>
    </div>

    <div class="social-links">
        <a class="social-link" href="chat_empleado.php" title="Chats con clientes" aria-label="Chats con clientes" style="position:relative;">
            <img src="img/chat.svg" alt="Chat">
            <?php if ($chatsPend > 0): ?><span class="badge-alerta" style="position:absolute;top:-6px;right:-6px;margin:0;"><?= $chatsPend ?></span><?php endif; ?>
        </a>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active');
        });

        document.querySelectorAll('button.desplegable-toggle:not(.sin-flecha)').forEach(function (b) {
            b.addEventListener('click', function () { b.parentElement.classList.toggle('abierto'); });
        });
    </script>
</body>
</html>
