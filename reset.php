<?php
include("conexion.php");
require_once __DIR__ . "/mailer.php";

$token = $_GET['token'] ?? '';
$valido = false;
if (preg_match('/^[0-9a-f]{64}$/', $token)) {
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare("SELECT id_usuario FROM usuarios WHERE token_recuperacion = ? AND token_expira > NOW()");
    $stmt->bind_param("s", $hash);
    $stmt->execute();
    $valido = (bool)$stmt->get_result()->fetch_assoc();
}

if (!$valido) {
    http_response_code(400);
    paginaAviso('Enlace no válido', 'El enlace es inválido o ya venció. Pedí uno nuevo.', null, 'recuperar_contrasena.html', 'PEDIR OTRO ENLACE', true);
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Nueva contraseña</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="container alta-cliente-container" style="max-width:420px !important; margin-top:80px;">
    <form method="POST" action="guardar_password.php" class="form-cliente">
        <h2 style="text-align:center;margin-top:0;">Nueva contraseña</h2>
        <input type="hidden" name="token" value="<?= esc($token) ?>">
        <div class="form-group">
            <label>NUEVA CONTRASEÑA</label>
            <input type="password" name="password" minlength="6" required autocomplete="new-password" placeholder="Mínimo 6 caracteres">
            <small style="font-size:12px;">Tiene que ser distinta de la contraseña anterior.</small>
        </div>
        <div class="form-group">
            <label>CONFIRMAR CONTRASEÑA</label>
            <input type="password" name="confirmar" minlength="6" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn-submit">GUARDAR</button>
    </form>
</div>
<script src="ver_clave.js"></script>
</body>
</html>
