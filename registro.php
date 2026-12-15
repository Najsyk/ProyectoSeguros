<?php
include("conexion.php");
require_once __DIR__ . "/mailer.php";
require_once __DIR__ . "/perfil_helper.php";

$nombre    = trim($_POST['nombre'] ?? '');
$apellido  = trim($_POST['apellido'] ?? '');
$dni       = trim($_POST['dni'] ?? '');
$fechaNac  = trim($_POST['fecha_nacimiento'] ?? '');
$localidad = trim($_POST['localidad'] ?? '');
$nacionalidad = trim($_POST['nacionalidad'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');
$celular   = trim($_POST['celular'] ?? '');
$email     = trim($_POST['email'] ?? '');
$password  = trim($_POST['password'] ?? '');
$confirmar = trim($_POST['confirmar'] ?? '');

function rechazar(string $msg): void {
    http_response_code(400);
    paginaAviso('No se pudo crear la cuenta', $msg, null, 'crear_cuenta.html', 'VOLVER', true);
    exit;
}

if ($nombre === '' || $apellido === '' || $dni === '' || $fechaNac === '' || $localidad === '' || $nacionalidad === '' || $direccion === '' || $celular === '' ||
    $email === '' || $password === '' || $confirmar === '') {
    rechazar("Todos los campos son obligatorios.");
}
if (!preg_match("/^[\\p{L}\\s'\\-]+$/u", $nombre) || !preg_match("/^[\\p{L}\\s'\\-]+$/u", $apellido)) rechazar("El nombre y el apellido solo admiten letras y espacios.");
if (!preg_match('/^[0-9]{7,8}$/', $dni)) rechazar("DNI inválido.");
$nac = DateTime::createFromFormat('Y-m-d', $fechaNac);
if (!$nac || $nac->format('Y-m-d') !== $fechaNac || $nac > new DateTime()) rechazar("Fecha de nacimiento inválida.");
if ($nac->diff(new DateTime())->y < 18) rechazar("Tenés que ser mayor de 18 años para registrarte.");
if (mb_strlen($localidad) > 100) rechazar("La localidad ingresada no es válida.");
if (mb_strlen($direccion) > 255) rechazar("La dirección es demasiado larga.");
if (!preg_match('/^[0-9]{8,15}$/', $celular)) rechazar("Celular inválido (solo números, entre 8 y 15).");
if (!in_array($nacionalidad, listaNacionalidades($conn), true)) rechazar("Elegí una nacionalidad de la lista.");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) rechazar("Correo electrónico inválido.");
if (strlen($password) < 6) rechazar("La contraseña debe tener al menos 6 caracteres.");
if ($password !== $confirmar) rechazar("Las contraseñas no coinciden.");

// Si la localidad está en la tabla de zonas, se guarda con su escritura oficial
$stmt = $conn->prepare("SELECT nombre FROM zonas_localidades WHERE nombre = ? LIMIT 1");
$stmt->bind_param("s", $localidad);
$stmt->execute();
if ($fila = $stmt->get_result()->fetch_assoc()) $localidad = $fila['nombre'];
else rechazar("Elegí una localidad de la lista.");

$stmt = $conn->prepare("SELECT (SELECT COUNT(*) FROM usuarios WHERE mail = ?) AS m, (SELECT COUNT(*) FROM usuarios WHERE id_usuario = ?) AS d");
$dniNum = (int)$dni;
$stmt->bind_param("si", $email, $dniNum);
$stmt->execute();
$r = $stmt->get_result()->fetch_assoc();
if ($r['m'] > 0) rechazar("Ya existe una cuenta con ese correo.");
if ($r['d'] > 0) rechazar("Ya existe un usuario registrado con ese DNI.");

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("INSERT INTO usuarios (id_usuario, nombre, apellido, mail, contrasena_hash, rol, mail_verificado, token_verificacion, token_verificacion_expira)
                            VALUES (?, ?, ?, ?, ?, 'Cliente', 0, ?, DATE_ADD(NOW(), INTERVAL 48 HOUR))");
    $stmt->bind_param("isssss", $dniNum, $nombre, $apellido, $email, $passwordHash, $tokenHash);
    $stmt->execute();
    $idUsuario = $dniNum;   // el id del usuario es su DNI

    $stmt = $conn->prepare("INSERT INTO clientes (id_usuario, dni, localidad, nacionalidad, fecha_nacimiento, direccion, celular) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssss", $idUsuario, $dni, $localidad, $nacionalidad, $fechaNac, $direccion, $celular);
    $stmt->execute();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    rechazar("Error al registrar. Intentá de nuevo.");
}

// Mail de confirmación (después de guardar, para no perder la cuenta si el envío falla)
$enlace = urlBase() . "/confirmar_mail.php?token=" . $token;
$envio = mailConfirmacion($email, $nombre, $enlace);

if ($envio['enviado']) {
    header("Location: index.html?msg=registro_ok");
} elseif (!empty(configMail()['mostrar_enlace_si_no_hay_smtp']) && empty(configMail()['smtp_activo'])) {
    paginaAviso('Cuenta creada', 'Tu cuenta fue creada, pero falta confirmar el correo.', $enlace);
} else {
    header("Location: index.html?msg=registro_sin_mail&mail=" . urlencode($email));
}
exit;
?>

