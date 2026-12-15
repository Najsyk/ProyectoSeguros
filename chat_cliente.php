<?php
include("admin_helper.php");
// Sin sesión: se pide iniciar sesión primero. El administrador no participa del chat.
if (empty($_SESSION['id_usuario'])) { header("Location: index.html?msg=chat"); exit; }
requerirRol(['Cliente']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat con un asesor</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="chat_cliente.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
        <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">CHAT CON UN ASESOR</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="inicio.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="chat-container">

        <div class="chat-inicio" id="chatInicio">
            <p style="margin:0;text-align:center;color:#1e5a8e;font-weight:bold;">Hola, <?= h($_SESSION['nombre']) ?>. Un asesor te va a responder en este chat.</p>
            <p class="chat-error" id="chatAvisoInicio" style="color:#1e5a8e;text-align:center;"></p>
            <button class="btn-submit" id="btnIniciarChat" type="button">INICIAR CHAT</button>
        </div>

        <div class="chat-ventana" id="chatVentana" style="display:none;">
            <div class="chat-estado" id="chatEstado">Conectado con un asesor</div>
            <div class="chat-mensajes" id="chatMensajes"></div>
            <form class="chat-form" id="chatForm">
                <input type="text" id="inputMensaje" placeholder="Escribí tu mensaje..." maxlength="2000" autocomplete="off">
                <div class="chat-acciones"><button type="submit" class="btn-submit chat-btn-enviar">Enviar</button></div>
            </form>
            <button type="button" class="btn-submit" id="btnNuevoChat" style="display:none;margin:0 12px 12px;width:auto;">INICIAR UN NUEVO CHAT</button>
        </div>

    </div>

    <script>window.CHAT_CSRF = <?= json_encode(csrfToken()) ?>;</script>
    <script src="chat_cliente.js"></script>
    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
    </script>
</body>
</html>

