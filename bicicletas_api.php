<?php
// Modelos de bicicleta de una marca (catálogo), para el formulario de póliza. Solo lectura; devuelve los modelos activos.
include("admin_helper.php");
requerirRol(['Cliente', 'Empleado', 'Administrador'], true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$marca = trim($_GET['marca'] ?? '');
if (($_GET['accion'] ?? '') !== 'modelos' || !in_array($marca, listaMarcas($conn, 'Bicicleta'), true)) {
    echo json_encode(['ok' => false, 'modelos' => []]);
    exit;
}
$out = [];
$verTodos = !empty($_GET['todos']) && $_SESSION['rol'] === 'Administrador';   // el administrador también ve los inactivos
foreach (modelosBicicleta($conn, $marca, !$verTodos) as $m) {
    $out[] = [
        'id_modelo' => (int)$m['id_modelo'], 'modelo' => $m['modelo'], 'tipo' => $m['tipo'], 'rodado' => (float)$m['rodado'], 'material' => $m['material'],
        'anio_modelo' => (int)$m['anio_modelo'], 'precio_referencia' => (float)$m['precio_referencia'], 'precio_txt' => dineroAR($m['precio_referencia']),
        'fecha' => date('d/m/Y', strtotime($m['fecha_actualizacion'])), 'fuente' => $m['fuente'], 'estado' => $m['estado'],
    ];
}
echo json_encode(['ok' => true, 'modelos' => $out], JSON_UNESCAPED_UNICODE);
