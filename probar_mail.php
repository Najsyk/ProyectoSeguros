<?php
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
requerirRol(['Administrador']);

$st = $conn->prepare("SELECT mail, nombre FROM usuarios WHERE id_usuario = ?");
$st->bind_param("i", $_SESSION['id_usuario']);
$st->execute();
$yo = $st->get_result()->fetch_assoc();

$r = enviarMail($yo['mail'], 'Prueba de correo',
    plantillaMail('Prueba de correo', "Hola {$yo['nombre']},", 'Si estás leyendo esto, el envío de correos funciona.', 'ABRIR EL SISTEMA', urlBase() . '/inicio.php', 'Mensaje de prueba.'));

if ($r['enviado']) paginaAviso('Correo enviado', "Se envió un mail de prueba a {$yo['mail']}.", null, 'administrador.php', 'VOLVER AL PANEL');
elseif ($r['modo'] === 'log') paginaAviso('Envío desactivado', "Poné 'smtp_activo' => true en config_mail.php. Mientras tanto el mail quedó registrado en logs/mail.log.", null, 'administrador.php', 'VOLVER AL PANEL', true);
else paginaAviso('Falló el envío', $r['error'] . ' (detalle en logs/mail.log)', null, 'administrador.php', 'VOLVER AL PANEL', true);
?>
