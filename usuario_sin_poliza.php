<?php
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>USUARIO SIN POLIZA</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="consultar_polizas.php" class="btn-volver"
            style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">
            CONSULTAR POR</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="consultar_polizas.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Contenedor centrado para la lista de opciones -->
    <div class="container alta-cliente-container" style="max-width: 500px !important; margin-top: 40px;">

        <?php mostrarNotificaciones($conn, (int)$_SESSION['id_usuario']); ?>

        <div style="display: flex; flex-direction: column; gap: 15px;">
            <button type="button" class="btn-submit" style="margin: 0; height: 100%; white-space: pre-line; line-height: 1.5;" onclick="window.location.href='poliza_auto.php'">PÓLIZA PARA AUTOS</button>
            <button type="button" class="btn-submit" style="margin: 0; height: 100%; white-space: pre-line; line-height: 1.5;" onclick="window.location.href='poliza_moto.php'">PÓLIZA PARA MOTOS</button>
            <button type="button" class="btn-submit" style="margin: 0; height: 100%; white-space: pre-line; line-height: 1.5;" onclick="window.location.href='poliza_bicicleta.php'">PÓLIZA PARA BICICLETAS</button>
            <button type="button" class="btn-submit" style="margin: 0; height: 100%; white-space: pre-line; line-height: 1.5;" onclick="window.location.href='poliza_bienes.php'">PÓLIZA PARA BIENES PERSONALES</button>
            <button type="button" class="btn-cancel" style="height:auto;padding:12px;font-size:13px;" onclick="window.location.href='coberturas.php'">VER Y COMPARAR COBERTURAS</button>

            <!-- Separador visual opcional para las acciones de contacto -->
            <div style="height: 2px; background: rgba(255,255,255,0.3); margin: 10px 0; border-radius: 2px;"></div>
            <button class="btn-submit" style="height: 55px; font-size: 14px; margin: 0; background: #1e5a8e;" onclick="window.location.href='formulario_solicitud.php'">OTRAS CONSULTAS</button>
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

        menuBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle('active');
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('.header-top')) {
                dropdownMenu.classList.remove('active');
            }
        });
    </script>
</body>

</html>