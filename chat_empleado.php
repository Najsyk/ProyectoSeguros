<?php
include("admin_helper.php");
requerirRol(['Empleado']);   // el administrador no participa del chat
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chats con clientes</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="chat_cliente.css">
    <link rel="stylesheet" href="chat_empleado.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
        <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">CHATS CON CLIENTES</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="empleado.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="empleado-chat-layout">

        <div class="chat-lista" id="chatLista">
            <p class="chat-lista-vacio" id="chatListaVacio">No hay conversaciones todavía.</p>
        </div>

        <div class="chat-ventana chat-ventana-empleado" id="chatVentana">
            <div class="chat-estado" id="chatEstado">
                <button type="button" class="btn-cerrar-chat" id="btnCerrarChat" disabled>Cerrar</button>
                <span id="chatEstadoTexto">Seleccioná una conversación de la izquierda</span>
            </div>
            <div class="chat-mensajes" id="chatMensajes"></div>
            <form class="chat-form" id="chatForm">
                <input type="text" id="inputMensaje" placeholder="Escribí tu respuesta..." maxlength="2000" autocomplete="off" disabled>
                <div class="chat-acciones"><button type="submit" class="btn-submit chat-btn-enviar" disabled>Enviar</button></div>
            </form>
        </div>

    </div>

    <script>window.CHAT_CSRF = <?= json_encode(csrfToken()) ?>;</script>
    <script src="chat_empleado.js"></script>
    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
    </script>
</body>
</html>
