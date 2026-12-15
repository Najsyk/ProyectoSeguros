<?php
// Lista de nacionalidades (valores únicos), para los desplegables de registro y alta
include("conexion.php");
header('Content-Type: application/json; charset=utf-8');
$r = $conn->query("SELECT nombre FROM nacionalidades ORDER BY (nombre = 'Otra'), nombre");
echo json_encode(array_column($r->fetch_all(MYSQLI_ASSOC), 'nombre'), JSON_UNESCAPED_UNICODE);
?>
