<?php
// Catálogo de bienes personales para el formulario de alta: tipos de una categoría, marcas de un tipo y modelos de una marca. Solo lectura.
include("admin_helper.php");
requerirRol(['Cliente', 'Empleado', 'Administrador'], true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$accion = $_GET['accion'] ?? '';
if ($accion === 'tipos') {
    echo json_encode(['ok' => true, 'tipos' => tiposBien($conn, (int)($_GET['categoria'] ?? 0))], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($accion === 'marcas') {
    echo json_encode(['ok' => true, 'marcas' => marcasBien($conn, (int)($_GET['tipo'] ?? 0))], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($accion === 'modelos') {
    $out = [];
    foreach (modelosBien($conn, (int)($_GET['tipo'] ?? 0), trim($_GET['marca'] ?? '')) as $m) {
        $out[] = ['id_modelo' => (int)$m['id_modelo'], 'modelo' => $m['modelo'], 'precio_referencia' => (float)$m['precio_referencia'],
                  'precio_txt' => dineroAR($m['precio_referencia']), 'fecha' => date('d/m/Y', strtotime($m['fecha_actualizacion'])), 'fuente' => $m['fuente']];
    }
    echo json_encode(['ok' => true, 'modelos' => $out], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode(['ok' => false, 'tipos' => [], 'marcas' => [], 'modelos' => []]);
