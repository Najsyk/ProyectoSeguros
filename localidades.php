<?php
// Lista de localidades/barrios con coeficiente, para el desplegable del registro
include("conexion.php");
header('Content-Type: application/json; charset=utf-8');
$r = $conn->query("SELECT DISTINCT nombre FROM zonas_localidades ORDER BY nombre");
echo json_encode(array_column($r->fetch_all(MYSQLI_ASSOC), 'nombre'), JSON_UNESCAPED_UNICODE);
?>
