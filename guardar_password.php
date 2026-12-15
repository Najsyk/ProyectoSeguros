<?php
include("conexion.php");
require_once __DIR__ . "/mailer.php";

$token     = $_POST['token'] ?? '';
$password  = $_POST['password'] ?? '';
$confirmar = $_POST['confirmar'] ?? '';
$volver    = 'reset.php?token=' . urlencode($token);

if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
    paginaAviso('Enlace no válido', 'El enlace es inválido o ya venció.', null, 'recuperar_contrasena.html', 'PEDIR OTRO ENLACE', true);
    exit;
}
if (strlen($password) < 6) {
    paginaAviso('No se pudo guardar', 'La contraseña debe tener al menos 6 caracteres.', null, $volver, 'VOLVER', true);
    exit;
}
if ($password !== $confirmar) {
    paginaAviso('No se pudo guardar', 'Las contraseñas no coinciden.', null, $volver, 'VOLVER', true);
    exit;
}

$hashToken = hash('sha256', $token);

// La nueva contraseña no puede ser igual a la anterior (la que figura hoy en la cuenta)
$st = $conn->prepare("SELECT contrasena_hash FROM usuarios WHERE token_recuperacion = ? AND token_expira > NOW()");
$st->bind_param("s", $hashToken);
$st->execute();
$actual = $st->get_result()->fetch_assoc();
if ($actual && password_verify($password, $actual['contrasena_hash'])) {
    paginaAviso('No se pudo guardar', 'La nueva contraseña no puede ser igual a la anterior. Elegí una distinta.', null, $volver, 'VOLVER', true);
    exit;
}

$nuevoHash = password_hash($password, PASSWORD_DEFAULT);

// Entrar por el enlace del mail también confirma que el correo es del usuario
$stmt = $conn->prepare("UPDATE usuarios SET contrasena_hash = ?, token_recuperacion = NULL, token_expira = NULL,
                               mail_verificado = 1, token_verificacion = NULL, token_verificacion_expira = NULL
                        WHERE token_recuperacion = ? AND token_expira > NOW()");
$stmt->bind_param("ss", $nuevoHash, $hashToken);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    header("Location: index.html?msg=password_ok");
} else {
    paginaAviso('Enlace no válido', 'El enlace es inválido o ya venció.', null, 'recuperar_contrasena.html', 'PEDIR OTRO ENLACE', true);
}
exit;
?>

