<?php
// Endpoint JSON de la consulta de vehículos. Lo usan la pantalla "Consultar vehículo" y los formularios de póliza.
// Disponible para cliente, empleado y administrador (solo lectura). Las consultas a la API externa se hacen siempre desde acá (servidor):
// el navegador nunca ve claves ni llama directamente a servicios externos.
include("admin_helper.php");
requerirRol(['Cliente', 'Empleado', 'Administrador'], true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function salidaJson(array $d, int $http = 200): void {
    http_response_code($http);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = $_GET['accion'] ?? '';
$tipo = $_GET['tipo'] ?? '';
$marca = trim($_GET['marca'] ?? '');
$modelo = trim($_GET['modelo'] ?? '');
$anio = (int)($_GET['anio'] ?? 0);

// Límite de consultas externas por sesión (protege los límites de uso de la API)
function permitirConsultaExterna(): bool {
    $max = (int)(configValuacion()['limite_consultas'] ?? 20);
    $ahora = time();
    $_SESSION['consultas_ext'] = array_values(array_filter($_SESSION['consultas_ext'] ?? [], fn($t) => $t > $ahora - 600));
    if (count($_SESSION['consultas_ext']) >= $max) return false;
    $_SESSION['consultas_ext'][] = $ahora;
    return true;
}

if ($accion === 'marcas') {                         // marcas del catálogo para un tipo (autos, motos y bicicletas)
    if (!in_array($tipo, ['Auto', 'Moto', 'Bicicleta'], true)) salidaJson(['ok' => true, 'marcas' => []]);
    salidaJson(['ok' => true, 'marcas' => array_values(array_filter(listaMarcas($conn, $tipo), fn($m) => mb_strtoupper($m) !== 'OTRA'))]);
}

if ($accion === 'referencia') {                     // valor de referencia + detalle del cálculo + fuente y fecha
    if (!in_array($tipo, ['Auto', 'Moto'], true)) salidaJson(['ok' => false, 'motivo' => 'Elegí si es auto o moto.'], 400);
    $r = referenciaVehiculo($conn, $tipo, $marca, $modelo, $anio);
    if (!$r['ok']) salidaJson(['ok' => false, 'motivo' => $r['motivo'], 'avisos' => $r['avisos']]);
    $d = $r['detalle'];
    salidaJson([
        'ok' => true,
        'valor' => round($r['valor'], 2), 'valor_txt' => dineroAR($r['valor']),
        'fuente' => $r['fuente'], 'fecha_consulta' => date('d/m/Y H:i', strtotime($r['fecha_consulta'])),
        'fecha_dato' => $r['fecha_dato'] ? date('d/m/Y', strtotime($r['fecha_dato'])) : null,
        'calculo' => ($d['origen'] ?? '') === 'catalogo' ? [
            'valor_0km' => dineroAR($d['valor_0km']), 'anios' => $d['anios'],
            'depreciacion_anual' => number_format($d['depreciacion_anual'], 2, ',', '.') . '%',
            'piso' => number_format($d['piso_pct'], 2, ',', '.') . '%', 'factor' => number_format($d['factor'] * 100, 2, ',', '.') . '%',
        ] : null,
        'avisos' => $r['avisos'],
        'aclaracion' => 'Valor de referencia para cotizar. No es una tasación oficial ni el precio que acepte la aseguradora: se confirma al aprobar la póliza.',
    ]);
}

if ($accion === 'modelos_api') {                    // ¿el modelo existe en NHTSA para esa marca y año? (características, sin precios)
    if ($marca === '' || $anio < 1980 || $anio > (int)date('Y') + 1) salidaJson(['ok' => false, 'motivo' => 'Elegí marca y año.'], 400);
    if (!permitirConsultaExterna()) salidaJson(['ok' => false, 'motivo' => 'Hiciste muchas consultas seguidas. Esperá unos minutos y volvé a intentar.'], 429);
    $r = nhtsaModelos($conn, $marca, $anio, $modelo);
    if (!$r['ok']) salidaJson(['ok' => false, 'motivo' => 'No pudimos consultar la base externa de vehículos en este momento. Podés continuar igual: el valor de referencia sale del sistema.', 'detalle' => $r['error']]);
    salidaJson([
        'ok' => true, 'cantidad' => count($r['modelos']), 'modelos' => array_slice($r['modelos'], 0, 40), 'coincide' => $r['coincide'],
        'fuente' => 'NHTSA vPIC (base de EE.UU. y Canadá)', 'fecha' => date('d/m/Y H:i', strtotime($r['fecha'])),
        'aviso' => $r['desactualizado'] ? 'La base externa no respondió: se muestran datos guardados anteriormente.' : null,
    ]);
}

if ($accion === 'vin') {                            // características a partir del chasis/VIN
    if (!permitirConsultaExterna()) salidaJson(['ok' => false, 'motivo' => 'Hiciste muchas consultas seguidas. Esperá unos minutos y volvé a intentar.'], 429);
    $r = nhtsaVin($conn, $_GET['vin'] ?? '');
    if (!$r['ok']) salidaJson(['ok' => false, 'motivo' => $r['error']]);
    salidaJson([
        'ok' => true, 'datos' => $r['datos'], 'anio' => $r['anio'], 'combustible_sugerido' => $r['combustible_sugerido'], 'avisos' => $r['avisos'],
        'fuente' => 'NHTSA vPIC (base de EE.UU. y Canadá)', 'fecha' => date('d/m/Y H:i', strtotime($r['fecha'])),
        'aviso' => $r['desactualizado'] ? 'La base externa no respondió: se muestran datos guardados anteriormente.' : null,
    ]);
}

salidaJson(['ok' => false, 'motivo' => 'Acción inválida.'], 400);
