<?php
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
require_once __DIR__ . "/perfil_helper.php";
requerirRol(['Empleado']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: alta_cliente.php"); exit; }

function volver(string $msg): void {
    http_response_code(400);
    echo h($msg) . "<br><a href='javascript:history.back()'>Volver</a>";
    exit;
}

$nombre       = trim($_POST['nombre'] ?? '');
$apellido     = trim($_POST['apellido'] ?? '');
$dni          = trim($_POST['dni'] ?? '');
$fechaNac     = trim($_POST['fecha_nacimiento'] ?? '');
$email        = trim($_POST['email'] ?? '');
$direccion    = trim($_POST['direccion'] ?? '');
$celular      = trim($_POST['celular'] ?? '');
$nacionalidad = trim($_POST['nacionalidad'] ?? '');
$localidad    = trim($_POST['localidad'] ?? '');

foreach ([$nombre, $apellido, $dni, $fechaNac, $email, $direccion, $celular, $nacionalidad, $localidad] as $v) {
    if ($v === '') volver("Todos los campos son obligatorios");
}
if (!preg_match('/^[0-9]{7,8}$/', $dni)) volver("DNI inválido");
if (!preg_match('/^[0-9]{8,15}$/', $celular)) volver("Celular inválido (solo números)");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) volver("Email inválido");
if (!in_array($nacionalidad, listaNacionalidades($conn), true)) volver("Elegí una nacionalidad de la lista");
$nac = DateTime::createFromFormat('Y-m-d', $fechaNac);
if (!$nac || $nac->format('Y-m-d') !== $fechaNac || $nac > new DateTime()) volver("Fecha de nacimiento inválida");
if ($nac->diff(new DateTime())->y < 18) volver("El cliente debe ser mayor de 18 años");
if (mb_strlen($direccion) > 255 || mb_strlen($localidad) > 100 || mb_strlen($nacionalidad) > 100) volver("Algún campo es demasiado largo");

// Escritura oficial de la localidad si figura en la tabla de zonas
$stmt = $conn->prepare("SELECT nombre FROM zonas_localidades WHERE nombre = ? LIMIT 1");
$stmt->bind_param("s", $localidad);
$stmt->execute();
if ($f = $stmt->get_result()->fetch_assoc()) $localidad = $f['nombre'];
else volver("Elegí una localidad de la lista.");

$dniNum = (int)$dni;
$stmt = $conn->prepare("SELECT id_usuario, mail, rol, ultimo_acceso, fecha_alta FROM usuarios WHERE mail = ? OR id_usuario = ?");
$stmt->bind_param("si", $email, $dniNum);
$stmt->execute();
$existentes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// El envío del mail por SMTP puede tardar varios segundos y, si se toca REGISTRAR dos veces o se recarga la página, el segundo envío
// encontraba al cliente recién creado y mostraba "ya existe un usuario con ese mail" aunque el alta (y el mail) ya se habían hecho.
// Si el que existe es exactamente este cliente, creado hace instantes y sin haber ingresado nunca, se muestra el resultado del alta.
$yaRegistrado = false;
foreach ($existentes as $e) {
    if ((int)$e['id_usuario'] === $dniNum && strcasecmp($e['mail'], $email) === 0 && $e['rol'] === 'Cliente'
        && $e['ultimo_acceso'] === null && strtotime($e['fecha_alta']) >= time() - 15 * 60) {
        $yaRegistrado = true;
    }
}
if (!$yaRegistrado) {
    foreach ($existentes as $e) {
        if (strcasecmp($e['mail'], $email) === 0) volver("Ya existe otro usuario con ese mail. Usá un correo distinto.");
        if ((int)$e['id_usuario'] === $dniNum) volver("Ya existe un usuario registrado con ese DNI");
    }
}

$envio = ['enviado' => true, 'modo' => 'smtp', 'error' => ''];
$link = '';
if (!$yaRegistrado) {
// El cliente define su propia contraseña con un enlace de un solo uso (válido 7 días)
$passwordInutilizable = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("INSERT INTO usuarios (id_usuario, nombre, apellido, mail, contrasena_hash, rol, mail_verificado, token_recuperacion, token_expira)
                            VALUES (?, ?, ?, ?, ?, 'Cliente', 0, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))");
    $stmt->bind_param("isssss", $dniNum, $nombre, $apellido, $email, $passwordInutilizable, $tokenHash);
    $stmt->execute();
    $idUsuario = $dniNum;   // el id del usuario es su DNI

    $stmt = $conn->prepare("INSERT INTO clientes (id_usuario, dni, direccion, localidad, nacionalidad, celular, fecha_nacimiento)
                            VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssss", $idUsuario, $dni, $direccion, $localidad, $nacionalidad, $celular, $fechaNac);
    $stmt->execute();

    auditarAdmin($conn, 'ALTA_CLIENTE', "Cliente DNI $dni dado de alta");
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    volver("No se pudo registrar al cliente. Intentá de nuevo.");
}

$link  = urlBase() . "/reset.php?token=" . $token;
$envio = mailInvitacion($email, $nombre, $link, 'cliente');
}   // fin de !$yaRegistrado
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cliente registrado</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="container alta-cliente-container" style="max-width:600px !important; margin-top:60px;">
    <h2 style="text-align:center;">Cliente registrado</h2>
    <p><strong><?= h($nombre . ' ' . $apellido) ?></strong> (DNI <?= h($dni) ?>)</p>
    <?php if ($yaRegistrado): ?>
        <p style="background:#dff5e1;color:#1b6e2d;padding:10px;border-radius:10px;font-weight:bold;">Este cliente ya había sido registrado hace instantes: no se creó de nuevo. El mail con el enlace para definir su contraseña ya se envió a <?= h($email) ?>.</p>
    <?php elseif ($envio['enviado']): ?>
        <p>Enviamos un mail a <strong><?= h($email) ?></strong> con el enlace para que defina su contraseña (vence en 7 días).</p>
    <?php else: ?>
        <p style="color:#a11;font-weight:bold;">No se pudo enviar el mail<?= $envio['modo'] === 'log' ? ' (el envío no está configurado todavía)' : '' ?>.</p>
        <p>Entregale este enlace para que defina su contraseña (vence en 7 días):</p>
        <p style="word-break:break-all;"><a href="<?= h($link) ?>"><?= h($link) ?></a></p>
    <?php endif; ?>
    <div class="form-action">
        <button class="btn-submit" onclick="window.location.href='alta_poliza.php?dni=<?= h(urlencode($dni)) ?>'">ALTA DE PÓLIZA PARA ESTE CLIENTE</button>
        <button class="btn-cancel" onclick="window.location.href='inicio.php'">VOLVER AL PANEL</button>
    </div>
</div>
</body>
</html>
