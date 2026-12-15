<?php
// Modelos de una marca (para el desplegable del formulario de póliza)
include("admin_helper.php");
requerirRol(['Cliente', 'Empleado', 'Administrador'], true);
header('Content-Type: application/json; charset=utf-8');

$tipo = $_GET['tipo'] ?? '';
$marca = trim($_GET['marca'] ?? '');
if (!in_array($tipo, ['Auto', 'Moto'], true) || $marca === '') { echo json_encode([]); exit; }
echo json_encode(listaModelos($conn, $tipo, $marca), JSON_UNESCAPED_UNICODE);
?>
