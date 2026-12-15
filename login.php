<?php
session_start();
include("conexion.php");
require_once __DIR__ . "/perfil_helper.php";

$mail     = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

function irA(string $destino): void { header("Location: $destino"); exit; }

$stmt = $conn->prepare("SELECT id_usuario, nombre, apellido, contrasena_hash, rol, estado, mail_verificado FROM usuarios WHERE mail = ?");
$stmt->bind_param("s", $mail);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) irA("index.html?error=credenciales");

$hash = $user['contrasena_hash'];
$migrar = false;
if (password_get_info($hash)['algo'] !== null) {
    $ok = password_verify($password, $hash);                 // bcrypt (password_hash)
} else {
    $ok = hash_equals($hash, hash('sha256', $password));     // SHA-256 de usuarios cargados a mano
    $migrar = $ok;
}
if (!$ok) irA("index.html?error=credenciales");
if ($user['estado'] !== 'Activo') irA("index.html?error=inactivo");
if ((int)$user['mail_verificado'] !== 1) irA("index.html?error=sinconfirmar&mail=" . urlencode($mail));

if ($migrar) {
    $nuevo = password_hash($password, PASSWORD_DEFAULT);
    $up = $conn->prepare("UPDATE usuarios SET contrasena_hash = ? WHERE id_usuario = ?");
    $up->bind_param("si", $nuevo, $user['id_usuario']);
    $up->execute();
}

$up = $conn->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id_usuario = ?");
$up->bind_param("i", $user['id_usuario']);
$up->execute();

$aud = $conn->prepare("INSERT INTO auditoria (id_usuario, accion, fecha_hora, detalle) VALUES (?, 'LOGIN', NOW(), ?)");
$detalle = "Inicio de sesión de " . $mail;
$aud->bind_param("is", $user['id_usuario'], $detalle);
$aud->execute();

session_regenerate_id(true);
$_SESSION['id_usuario'] = $user['id_usuario'];
$_SESSION['nombre']     = $user['nombre'];
$_SESSION['apellido']   = $user['apellido'];
$_SESSION['rol']        = $user['rol'];

// Si faltan datos personales, se piden antes de seguir
$perfil = cargarPerfil($conn, (int)$user['id_usuario']);
if (camposFaltantes($user['rol'], $perfil['extra'], (int)$user['id_usuario'])) irA("mi_perfil.php?completar=1");

switch ($user['rol']) {
    case 'Administrador':
        irA("administrador.php");
    case 'Cliente':
        $q = $conn->prepare("SELECT COUNT(*) AS total FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE c.id_usuario = ? AND p.estado <> 'Cancelada'");
        $q->bind_param("i", $user['id_usuario']);
        $q->execute();
        $total = $q->get_result()->fetch_assoc()['total'];
        irA($total > 0 ? "consultar_polizas.php" : "usuario_sin_poliza.php");
    default:
        irA("empleado.php");
}
?>

