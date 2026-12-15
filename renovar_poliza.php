<?php
// Renovación de una póliza vencida: se crea una póliza nueva con los mismos datos (y un nuevo vencimiento: un año desde que se active)
// que pasa por la aprobación de un empleado y se activa con el primer pago. La póliza vencida queda solo para consulta.
include("admin_helper.php");
include_once __DIR__ . "/polizas_helper.php";
requerirRol(['Cliente']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: mis_polizas.php"); exit; }
csrfCheck();
$idCliente = requerirCliente($conn);

const DETALLE_RENOVACION = [
    'Auto' => ['poliza_auto', 'id_auto'], 'Moto' => ['poliza_moto', 'id_moto'],
    'Bicicleta' => ['poliza_bici', 'id_bici'], 'Bienes personales' => ['poliza_bienespersonales', 'id_bien'],
];

$numero = trim($_POST['numero'] ?? '');
$st = $conn->prepare("SELECT p.*, (SELECT COUNT(*) FROM polizas r WHERE r.renovada_de = p.id_poliza) AS renovaciones
                      FROM polizas p WHERE p.numero_poliza = ? AND p.id_cliente = ?");
$st->bind_param("si", $numero, $idCliente);
$st->execute();
$vieja = $st->get_result()->fetch_assoc();
if (!$vieja || !polizaVencida($vieja)) fallar("Solo se pueden renovar las pólizas vencidas.");
if ((int)$vieja['renovaciones'] > 0) fallar("Esa póliza ya fue renovada.");

[$tabla, $pk] = DETALLE_RENOVACION[$vieja['tipo_poliza']];
$d = filaDetalle($conn, $tabla, (int)$vieja['id_poliza']);
if (!$d) fallar("No se encontraron los datos del bien asegurado.");
if (in_array($vieja['tipo_poliza'], ['Auto', 'Moto'], true)) {   // mientras tanto el vehículo pudo asegurarse en otra póliza vigente
    foreach (['patente', 'chasis', 'motor'] as $c) exigirVehiculoNuevo($conn, $c, isset($d[$c]) ? (string)$d[$c] : null, (int)$vieja['id_poliza']);
}

if ($vieja['tipo_poliza'] === 'Bienes personales') exigirSerieBienNueva($conn, isset($d['numero_serie']) ? (string)$d['numero_serie'] : null, (int)$vieja['id_poliza']);

// El valor de un auto o moto se actualiza con la valuación del sistema para el año del vehículo
$valor = $vieja['valor'] !== null ? (float)$vieja['valor'] : null;
if (in_array($vieja['tipo_poliza'], ['Auto', 'Moto'], true)) {
    $v = valorVehiculo($conn, $vieja['tipo_poliza'], (string)$d['marca'], (string)$d['modelo'], (int)$d['anio']);
    if ($v !== null) $valor = $v;
}
$monto = $vieja['monto_cubierto'] !== null ? (float)$vieja['monto_cubierto'] : null;

$conn->begin_transaction();
try {
    [$idNueva, $numeroNuevo] = crearPoliza($conn, $idCliente, $vieja['tipo_poliza'], $valor, $monto, $vieja['cobertura'], $vieja['frecuencia_pago'], 'Pendiente');
    $up = $conn->prepare("UPDATE polizas SET renovada_de = ? WHERE id_poliza = ?");
    $up->bind_param("ii", $vieja['id_poliza'], $idNueva);
    $up->execute();

    // Se copian los datos del bien (sin la clave propia de la fila vieja)
    unset($d[$pk]);
    $d['id_poliza'] = $idNueva;
    $cols = array_keys($d);
    $ins = $conn->prepare("INSERT INTO $tabla (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")");
    $vals = array_values($d);
    $ins->bind_param(str_repeat('s', count($vals)), ...$vals);
    $ins->execute();

    if ($vieja['tipo_poliza'] === 'Bienes personales') {   // también las imágenes
        $idBienNuevo = $conn->insert_id;
        $im = $conn->prepare("SELECT ruta FROM poliza_bienes_imagenes WHERE id_bien = ?");
        $idBienViejo = (int)filaDetalle($conn, $tabla, (int)$vieja['id_poliza'])['id_bien'];
        $im->bind_param("i", $idBienViejo);
        $im->execute();
        $copia = $conn->prepare("INSERT INTO poliza_bienes_imagenes (id_bien, ruta) VALUES (?, ?)");
        foreach ($im->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $copia->bind_param("is", $idBienNuevo, $r['ruta']);
            $copia->execute();
        }
    }

    $c = calcularPrima($conn, $idNueva);
    if (!$c['ok']) throw new RuntimeException($c['motivo']);
    if ($vieja['tipo_poliza'] === 'Bienes personales') refrescarReferenciaBien($conn, $idNueva);   // copia del precio de referencia vigente del catálogo
    if ($vieja['tipo_poliza'] === 'Bicicleta') refrescarReferenciaBici($conn, $idNueva);   // copia del precio de referencia vigente del catálogo
    if (in_array($vieja['tipo_poliza'], ['Auto', 'Moto'], true)) registrarValuacion($conn, $idNueva, $vieja['tipo_poliza'], (string)$d['marca'], (string)$d['modelo'], (int)$d['anio'], (float)$valor);
    auditar($conn, 'RENOVAR_POLIZA', "Póliza $numero vencida: se creó la renovación $numeroNuevo");
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    fallar("No se pudo renovar la póliza. Intentá de nuevo o consultá con un asesor.", 500);
}

header("Location: mis_polizas.php?alta=" . urlencode($numeroNuevo));
exit;
?>
