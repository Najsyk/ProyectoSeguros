<?php
// El cliente confirma la consulta: se crea la solicitud de póliza (pendiente de aprobación de un empleado) con la forma de pago elegida.
// En autos y motos se piden acá, recién al contratar, el N° de chasis y el N° de motor.
// En bienes personales se piden acá el N° de serie (opcional), la factura y las imágenes.
include("admin_helper.php");
include_once __DIR__ . "/polizas_helper.php";
requerirRol(['Cliente']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: usuario_sin_poliza.php"); exit; }
// Si los archivos superan post_max_size, PHP descarta todo el formulario sin avisar
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fallar("Los archivos son demasiado pesados para el servidor (máximo " . ini_get('post_max_size') . " en total). Probá con fotos más livianas.");
}
csrfCheck();

$consulta = $_SESSION['consulta'] ?? null;
if (!$consulta) { header("Location: usuario_sin_poliza.php"); exit; }

if (($_POST['accion'] ?? '') === 'cancelar') {
    unset($_SESSION['consulta']);
    borrarArchivos($consulta['d']['archivos'] ?? []);
    header("Location: usuario_sin_poliza.php");
    exit;
}

// Se valida antes de usar la consulta: si falta algo, la consulta sigue en pie y el cliente puede corregir
$frecuencia = elegir('frecuencia', ['Mensual', 'Anual']);
$idCliente = requerirCliente($conn);
$d = $consulta['d'];
$d['frecuencia'] = $frecuencia;
if (in_array($consulta['tipo'], ['Auto', 'Moto'], true)) {
    $d['chasis'] = identificadorVehiculo('chasis');   // hasta 17 caracteres, en mayúsculas
    $d['motor'] = identificadorVehiculo('motor');
    // Si la patente, el chasis o el motor ya figuran en una póliza vigente no se puede contratar (la consulta sigue en pie para corregir)
    exigirVehiculoNuevo($conn, 'patente', (string)($d['patente'] ?? ''));
    exigirVehiculoNuevo($conn, 'chasis', $d['chasis']);
    exigirVehiculoNuevo($conn, 'motor', $d['motor']);
}
if ($consulta['tipo'] === 'Bienes personales') {
    $serie = serieBienDesdePost();
    exigirSerieBienNueva($conn, $serie);   // no puede haber dos pólizas vigentes con el mismo N° de serie
    if (empty($_FILES['factura']) || ($_FILES['factura']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) fallar("Falta adjuntar la factura de compra o tasación");
    $imagenes = archivosMultiples('imagenes');
    if (!$imagenes) fallar("Falta adjuntar al menos una imagen");
    if (count($imagenes) > 8) fallar("Podés subir hasta 8 imágenes");
    $guardados = [];
    $d['factura'] = guardarArchivo($_FILES['factura'], 'facturas', MIME_FACTURA); $guardados[] = $d['factura'];
    $d['imagenes'] = [];
    foreach ($imagenes as $img) { $ruta = guardarArchivo($img, 'bienes', MIME_IMAGEN); $guardados[] = $ruta; $d['imagenes'][] = $ruta; }
    $d['serie'] = $serie;
    $d['archivos'] = $guardados;
}

if ($consulta['tipo'] === 'Bicicleta') {   // serie, factura y observaciones se piden recién al contratar
    $d['serie'] = texto('serie', 100, false);
    $d['observaciones'] = texto('observaciones', 500, false);
    if (empty($_FILES['factura']) || ($_FILES['factura']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) fallar("Falta adjuntar la factura de compra");
    $d['factura'] = guardarArchivo($_FILES['factura'], 'facturas', MIME_FACTURA);
    $d['archivos'] = [$d['factura']];
}

unset($_SESSION['consulta']);   // la consulta se usa una sola vez (evita duplicar la póliza con un doble clic)
$numero = persistirPoliza($conn, $idCliente, false, $consulta['tipo'], $d);
header("Location: mis_polizas.php?alta=" . urlencode($numero));
exit;
?>
