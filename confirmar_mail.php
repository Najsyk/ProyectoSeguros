<?php
include("conexion.php");

$token = $_GET['token'] ?? '';
if (!preg_match('/^[0-9a-f]{64}$/', $token)) { header("Location: index.html?error=token"); exit; }

$hash = hash('sha256', $token);
$stmt = $conn->prepare("UPDATE usuarios SET mail_verificado = 1, token_verificacion = NULL, token_verificacion_expira = NULL
                        WHERE token_verificacion = ? AND token_verificacion_expira > NOW()");
$stmt->bind_param("s", $hash);
$stmt->execute();

header("Location: index.html?" . ($stmt->affected_rows > 0 ? "msg=mail_ok" : "error=token"));
exit;
?>

