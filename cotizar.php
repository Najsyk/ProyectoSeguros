<?php
// Devuelve una estimación de la prima antes de crear la póliza (no guarda nada).
include("admin_helper.php");
require_once __DIR__ . "/calcular_prima.php";
requerirRol(['Cliente', 'Empleado'], true);
header('Content-Type: application/json; charset=utf-8');

$tipos = ['Auto', 'Moto', 'Bicicleta', 'Bienes personales'];
$tipo = $_POST['tipo'] ?? '';
if (!in_array($tipo, $tipos, true)) { echo json_encode(['ok' => false, 'motivo' => 'Tipo inválido']); exit; }

// Datos del cliente: el propio usuario, o el cliente elegido por el empleado (DNI)
if ($_SESSION['rol'] === 'Cliente') {
    $st = $conn->prepare("SELECT localidad, fecha_nacimiento, cantidad_siniestros FROM clientes WHERE id_usuario = ?");
    $st->bind_param("i", $_SESSION['id_usuario']);
} else {
    $dni = (int)($_POST['dni_cliente'] ?? 0);
    $st = $conn->prepare("SELECT localidad, fecha_nacimiento, cantidad_siniestros FROM clientes WHERE id_usuario = ?");
    $st->bind_param("i", $dni);
}
$st->execute();
$c = $st->get_result()->fetch_assoc();
if (!$c) { echo json_encode(['ok' => false, 'motivo' => 'No se encontraron los datos del cliente']); exit; }

// Autos y motos: el valor lo calcula el sistema con marca, modelo y año. Bicicletas y bienes: el valor declarado.
$valorVeh = null;
$ref = null;
if (in_array($tipo, ['Auto', 'Moto'], true)) {
    // Valor de referencia con su fuente y fecha (mismo cálculo que usa el alta de la póliza)
    $ref = referenciaVehiculo($conn, $tipo, trim($_POST['marca'] ?? ''), trim($_POST['modelo'] ?? ''), (int)($_POST['anio'] ?? 0));
    if (!$ref['ok']) { echo json_encode(['ok' => false, 'motivo' => $ref['motivo'] ?: 'Elegí marca, modelo y año para ver la estimación.'], JSON_UNESCAPED_UNICODE); exit; }
    $valorVeh = $ref['valor'];
    $valor = $valorVeh;
} else {
    $valor = $_POST['valor'] ?? '';
    if (!is_numeric($valor) || (float)$valor <= 0) { echo json_encode(['ok' => false, 'motivo' => 'Ingresá el valor para ver la estimación']); exit; }
}

$cob = $_POST['cobertura'] ?? '';
$r = cotizarPrima($conn, [
    'tipo' => $tipo, 'valor' => (float)$valor,
    'cobertura' => in_array($cob, $tipo === 'Bienes personales' ? COBERTURAS_BIENES : ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'], true) ? $cob : '',
    'localidad' => $c['localidad'], 'fecha_nacimiento' => $c['fecha_nacimiento'], 'siniestros' => (int)$c['cantidad_siniestros'],
    'uso' => $_POST['uso'] ?? '', 'combustible' => $_POST['combustible'] ?? '',
]);

if (!$r['ok']) { echo json_encode(['ok' => false, 'motivo' => $r['motivo']], JSON_UNESCAPED_UNICODE); exit; }
echo json_encode([
    'ok' => true,
    'mensual' => dineroAR($r['prima_final']),
    'anual' => dineroAR($r['prima_anual']),
    'descuento_anual' => $r['descuento_anual'],
    'valor' => $valorVeh !== null ? dineroAR($valorVeh) : null,
    'referencia' => $ref ? [
        'fuente' => $ref['fuente'], 'fecha_consulta' => date('d/m/Y', strtotime($ref['fecha_consulta'])),
        'fecha_dato' => $ref['fecha_dato'] ? date('d/m/Y', strtotime($ref['fecha_dato'])) : null, 'avisos' => $ref['avisos'],
    ] : null,
], JSON_UNESCAPED_UNICODE);
?>
