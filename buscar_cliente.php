<?php
include("admin_helper.php");
requerirRol(['Empleado'], true);
header('Content-Type: application/json; charset=utf-8');

$dni = trim($_GET['dni'] ?? '');
if (!preg_match('/^[0-9]{7,8}$/', $dni)) {
    echo json_encode(['ok' => false, 'mensaje' => 'DNI inválido']);
    exit;
}
$stmt = $conn->prepare("SELECT u.nombre, u.apellido, u.estado, c.localidad, c.cantidad_siniestros,
                               (SELECT COUNT(*) FROM polizas p WHERE p.id_cliente = c.id_cliente AND p.estado <> 'Cancelada') AS polizas
                        FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE c.dni = ?");
$stmt->bind_param("s", $dni);
$stmt->execute();
$c = $stmt->get_result()->fetch_assoc();
if (!$c) {
    echo json_encode(['ok' => false, 'mensaje' => 'No existe un cliente con ese DNI']);
    exit;
}
if ($c['estado'] !== 'Activo') {
    echo json_encode(['ok' => false, 'inactivo' => true,
        'mensaje' => "La cuenta de {$c['nombre']} {$c['apellido']} no está activa: no se puede dar de alta una póliza ni realizar acciones con ella."], JSON_UNESCAPED_UNICODE);
    exit;
}
unset($c['estado']);
echo json_encode(['ok' => true] + $c, JSON_UNESCAPED_UNICODE);
?>
