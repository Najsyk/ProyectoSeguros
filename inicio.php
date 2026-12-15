<?php
// Redirige al inicio que corresponde al rol del usuario. Los botones VOLVER de las páginas compartidas apuntan acá.
session_start();
include("conexion.php");
require_once __DIR__ . "/sesion_helper.php";
validarSesionActual($conn);   // una cuenta dada de baja deja de tener rol: va al login
$destinos = [
    'Cliente'       => 'consultar_polizas.php',
    'Empleado'      => 'empleado.php',
    'Administrador' => 'administrador.php',
];
header("Location: " . ($destinos[$_SESSION['rol'] ?? ''] ?? 'index.html'));
exit;
?>

