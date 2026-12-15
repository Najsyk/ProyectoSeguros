<?php
include("conexion.php");
require_once __DIR__ . "/mailer.php";

$email = trim($_POST['email'] ?? '');
$enlaceDev = null;

if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $stmt = $conn->prepare("SELECT id_usuario, nombre FROM usuarios WHERE mail = ? AND estado = 'Activo'");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    if ($u = $stmt->get_result()->fetch_assoc()) {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token); // en la BD se guarda solo el hash
        $up = $conn->prepare("UPDATE usuarios SET token_recuperacion = ?, token_expira = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id_usuario = ?");
        $up->bind_param("si", $hash, $u['id_usuario']);
        $up->execute();

        $enlace = urlBase() . "/reset.php?token=" . $token;
        $envio = mailRecuperacion($email, $u['nombre'], $enlace);
        if (!$envio['enviado'] && !empty(configMail()['mostrar_enlace_si_no_hay_smtp']) && empty(configMail()['smtp_activo'])) {
            $enlaceDev = $enlace;
        }
    }
}

// Mismo mensaje exista o no la cuenta, para no revelar qué correos están registrados
paginaAviso('Revisá tu correo',
    'Si el correo está registrado, te enviamos un enlace para cambiar tu contraseña. Vence en 1 hora. Revisá también la carpeta de spam.',
    $enlaceDev);
?>
