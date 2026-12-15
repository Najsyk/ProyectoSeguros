<?php
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
require_once __DIR__ . "/perfil_helper.php";
requerirRol(['Administrador']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: alta_administrador.php"); exit; }
csrfCheck();

function volver(string $msg): void {
    http_response_code(400);
    echo h($msg) . "<br><a href='javascript:history.back()'>Volver</a>";
    exit;
}

$nombre   = trim($_POST['nombre'] ?? '');
$apellido = trim($_POST['apellido'] ?? '');
$dni      = trim($_POST['dni'] ?? '');
$email    = trim($_POST['email'] ?? '');
$nacionalidad = trim($_POST['nacionalidad'] ?? '');

foreach ([$nombre, $apellido, $dni, $email, $nacionalidad] as $v) if ($v === '') volver("Todos los campos son obligatorios");
if (!preg_match('/^[\p{L}\s]+$/u', $nombre) || !preg_match('/^[\p{L}\s]+$/u', $apellido)) volver("Nombre y apellido solo admiten letras");
if (!preg_match('/^[0-9]{7,8}$/', $dni)) volver("DNI inválido");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) volver("Email inválido");
if (!in_array($nacionalidad, listaNacionalidades($conn), true)) volver("Elegí una nacionalidad de la lista");

$dniNum = (int)$dni;
$st = $conn->prepare("SELECT (SELECT COUNT(*) FROM usuarios WHERE mail = ?) AS m, (SELECT COUNT(*) FROM usuarios WHERE id_usuario = ?) AS d");
$st->bind_param("si", $email, $dniNum);
$st->execute();
$r = $st->get_result()->fetch_assoc();
if ($r['m'] > 0) volver("Ya existe un usuario con ese mail");
if ($r['d'] > 0) volver("Ya existe un usuario registrado con ese DNI");

$passwordInutilizable = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);

$conn->begin_transaction();
try {
    $st = $conn->prepare("INSERT INTO usuarios (id_usuario, nombre, apellido, mail, contrasena_hash, rol, mail_verificado, token_recuperacion, token_expira)
                          VALUES (?, ?, ?, ?, ?, 'Administrador', 0, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))");
    $st->bind_param("isssss", $dniNum, $nombre, $apellido, $email, $passwordInutilizable, $tokenHash);
    $st->execute();
    $st = $conn->prepare("INSERT INTO administradores (id_usuario, nacionalidad) VALUES (?, ?)");
    $st->bind_param("is", $dniNum, $nacionalidad);
    $st->execute();
    auditarAdmin($conn, 'ALTA_ADMINISTRADOR', "Administrador DNI $dni dado de alta");
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    volver("No se pudo registrar al administrador. Intentá de nuevo.");
}

$link  = urlBase() . "/reset.php?token=" . $token;
$envio = mailInvitacion($email, $nombre, $link, 'administrador');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Administrador registrado</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="container alta-cliente-container" style="max-width:600px !important; margin-top:60px;">
    <h2 style="text-align:center;">Administrador registrado</h2>
    <p><strong><?= h($nombre . ' ' . $apellido) ?></strong> (DNI <?= h($dni) ?>)</p>
    <?php if ($envio['enviado']): ?>
        <p>Enviamos un mail a <strong><?= h($email) ?></strong> con el enlace para que defina su contraseña (vence en 7 días).</p>
    <?php else: ?>
        <p style="color:#a11;font-weight:bold;">No se pudo enviar el mail.</p>
        <p>Entregale este enlace para que defina su contraseña (vence en 7 días):</p>
        <p style="word-break:break-all;"><a href="<?= h($link) ?>"><?= h($link) ?></a></p>
    <?php endif; ?>
    <div class="form-action">
        <button class="btn-submit" onclick="window.location.href='alta_administrador.php'">REGISTRAR OTRO</button>
        <button class="btn-cancel" onclick="window.location.href='administrador.php'">VOLVER AL PANEL</button>
    </div>
</div>
</body>
</html>
