<?php
// Pregunta si una patente, un chasis o un motor ya figuran en una póliza vigente (activa o pendiente).
// Solo responde si existe o no: nunca informa de quién es la póliza.
include("admin_helper.php");
include_once __DIR__ . "/polizas_helper.php";
requerirRol(['Cliente', 'Empleado'], true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$campo = $_GET['campo'] ?? '';
$valor = mb_strtoupper(trim((string)($_GET['valor'] ?? '')), 'UTF-8');
if (!in_array($campo, ['patente', 'chasis', 'motor', 'serie'], true) || $valor === '' || mb_strlen($valor) > ($campo === 'serie' ? 100 : 20)) {
    echo json_encode(['ok' => false, 'existe' => false, 'mensaje' => '']);
    exit;
}
$existe = $campo === 'serie' ? serieBienDuplicada($conn, $valor) : vehiculoDuplicado($conn, $campo, $valor);
echo json_encode(['ok' => true, 'existe' => $existe, 'mensaje' => $existe ? mensajeDuplicado($campo) : ''], JSON_UNESCAPED_UNICODE);
