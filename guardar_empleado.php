<?php
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
require_once __DIR__ . "/perfil_helper.php";
requerirRol(['Administrador']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: alta_empleado.php"); exit; }

function volver(string $msg): void {
    http_response_code(400);
    echo h($msg) . "<br><a href='javascript:history.back()'>Volver</a>";
    exit;
}

$nombre   = trim($_POST['nombre'] ?? '');
$apellido = trim($_POST['apellido'] ?? '');
$dni      = trim($_POST['dni'] ?? '');
$fechaNac = trim($_POST['fecha_nacimiento'] ?? '');
$email    = trim($_POST['email'] ?? '');
$celular  = trim($_POST['celular'] ?? '');
$nacionalidad = trim($_POST['nacionalidad'] ?? '');

foreach ([$nombre, $apellido, $dni, $fechaNac, $email, $celular, $nacionalidad] as $v) {
    if ($v === '') volver("Todos los campos son obligatorios");
}
if (!preg_match('/^[\p{L}\s]+$/u', $nombre) || !preg_match('/^[\p{L}\s]+$/u', $apellido)) volver("Nombre y apellido solo admiten letras");
if (!preg_match('/^[0-9]{7,8}$/', $dni)) volver("DNI inválido");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) volver("Email inválido");
if (!preg_match('/^[0-9]{8,15}$/', $celular)) volver("Celular inválido (entre 8 y 15 números)");
if (!in_array($nacionalidad, listaNacionalidades($conn), true)) volver("Elegí una nacionalidad de la lista");
$nac = DateTime::createFromFormat('Y-m-d', $fechaNac);
if (!$nac || $nac->format('Y-m-d') !== $fechaNac || $nac > new DateTime()) volver("Fecha de nacimiento inválida");
if ($nac->diff(new DateTime())->y < 18) volver("El empleado debe ser mayor de 18 años");

$dniNum = (int)$dni;
$st = $conn->prepare("SELECT id_usuario, mail, rol, estado FROM usuarios WHERE mail = ? OR id_usuario = ?");
$st->bind_param("si", $email, $dniNum);
$st->execute();
$existentes = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Un empleado que fue dado de baja se puede volver a dar de alta (se reactiva su cuenta): el DNI ya figura en la base, pero no hay un empleado vigente.
$reactivar = false;
foreach ($existentes as $e) {
    if ((int)$e['id_usuario'] === $dniNum) {
        if ($e['rol'] === 'Empleado' && $e['estado'] !== 'Activo') $reactivar = true;
        elseif ($e['rol'] === 'Empleado') volver("Ese DNI ya corresponde a un empleado activo.");
        else volver("Ese DNI ya está registrado con otro rol (" . $e['rol'] . "): una misma cuenta no puede tener dos roles.");
    } elseif (strcasecmp($e['mail'], $email) === 0) {
        volver("Ya existe un usuario con ese mail");
    }
}

$passwordInutilizable = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);
$legajoTmp = 'TMP-' . bin2hex(random_bytes(6));

$conn->begin_transaction();
try {
  if ($reactivar) {
    // Se reactiva la cuenta del empleado con los datos actualizados y una contraseña nueva (la define con el enlace del mail)
    $st = $conn->prepare("UPDATE usuarios SET nombre = ?, apellido = ?, mail = ?, contrasena_hash = ?, estado = 'Activo', mail_verificado = 0,
                                 token_recuperacion = ?, token_expira = DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE id_usuario = ? AND rol = 'Empleado'");
    $st->bind_param("sssssi", $nombre, $apellido, $email, $passwordInutilizable, $tokenHash, $dniNum);
    $st->execute();
    $st = $conn->prepare("UPDATE empleados SET fecha_nacimiento = ?, celular = ?, nacionalidad = ? WHERE id_usuario = ?");
    $st->bind_param("sssi", $fechaNac, $celular, $nacionalidad, $dniNum);
    $st->execute();
    $st = $conn->prepare("SELECT legajo FROM empleados WHERE id_usuario = ?");
    $st->bind_param("i", $dniNum);
    $st->execute();
    $legajo = $st->get_result()->fetch_assoc()['legajo'] ?? '';
    auditarAdmin($conn, 'REACTIVAR_EMPLEADO', "Empleado $legajo (DNI $dni) dado de alta nuevamente");
    $conn->commit();
  } else {
    $st = $conn->prepare("INSERT INTO usuarios (id_usuario, nombre, apellido, mail, contrasena_hash, rol, mail_verificado, token_recuperacion, token_expira)
                          VALUES (?, ?, ?, ?, ?, 'Empleado', 0, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))");
    $st->bind_param("isssss", $dniNum, $nombre, $apellido, $email, $passwordInutilizable, $tokenHash);
    $st->execute();
    $idUsuario = $dniNum;   // el id del usuario es su DNI

    $st = $conn->prepare("INSERT INTO empleados (id_usuario, legajo, dni, fecha_nacimiento, celular, nacionalidad) VALUES (?, ?, ?, ?, ?, ?)");
    $st->bind_param("isssss", $idUsuario, $legajoTmp, $dni, $fechaNac, $celular, $nacionalidad);
    $st->execute();
    $idEmpleado = $conn->insert_id;

    $legajo = 'LEG-' . str_pad((string)$idEmpleado, 4, '0', STR_PAD_LEFT);
    $st = $conn->prepare("UPDATE empleados SET legajo = ? WHERE id_empleado = ?");
    $st->bind_param("si", $legajo, $idEmpleado);
    $st->execute();

    auditarAdmin($conn, 'ALTA_EMPLEADO', "Empleado $legajo (DNI $dni) dado de alta");
    $conn->commit();
  }
} catch (Throwable $e) {
    $conn->rollback();
    volver("No se pudo registrar al empleado. Intentá de nuevo.");
}

$link  = urlBase() . "/reset.php?token=" . $token;
$envio = mailInvitacion($email, $nombre, $link, 'empleado');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $reactivar ? 'Empleado reactivado' : 'Empleado registrado' ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="container alta-cliente-container" style="max-width:600px !important; margin-top:60px;">
    <h2 style="text-align:center;"><?= $reactivar ? 'Empleado dado de alta nuevamente' : 'Empleado registrado' ?></h2>
    <p><strong><?= h($nombre . ' ' . $apellido) ?></strong> — legajo <strong><?= h($legajo) ?></strong></p>
    <?php if ($envio['enviado']): ?>
        <p>Enviamos un mail a <strong><?= h($email) ?></strong> con el enlace para que defina su contraseña (vence en 7 días).</p>
    <?php else: ?>
        <p style="color:#a11;font-weight:bold;">No se pudo enviar el mail<?= $envio['modo'] === 'log' ? ' (el envío no está configurado todavía)' : '' ?>.</p>
        <p>Entregale este enlace para que defina su contraseña (vence en 7 días):</p>
        <p style="word-break:break-all;"><a href="<?= h($link) ?>"><?= h($link) ?></a></p>
    <?php endif; ?>
    <div class="form-action">
        <button class="btn-submit" onclick="window.location.href='alta_empleado.php'">REGISTRAR OTRO</button>
        <button class="btn-cancel" onclick="window.location.href='administrador.php'">VOLVER AL PANEL</button>
    </div>
</div>
</body>
</html>
