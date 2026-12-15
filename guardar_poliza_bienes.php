<?php
include("polizas_helper.php");
soloPost();
[$idCliente, $esStaff] = clienteObjetivo($conn);

// Categoría y tipo de bien (el tipo tiene que pertenecer a la categoría) y marca/modelo del catálogo (o escritos a mano)
$tipoBien = datosTipoBienDesdePost($conn);
$modeloBien = datosModeloBienDesdePost($conn, (int)$tipoBien['id_tipo_bien']);
$color = texto('color', 50);
$suma = valorBien('suma_asegurada');
$cobertura = elegir('cobertura', COBERTURAS_BIENES);
$frecuencia = $esStaff ? elegir('frecuencia_pago', ['Mensual', 'Anual']) : 'Mensual';   // el cliente elige la forma de pago en el resumen

// Serie, factura e imágenes: el cliente los informa recién al contratar; el empleado los carga en el alta
$serie = null; $factura = null; $rutasImagenes = []; $guardados = [];
if ($esStaff) {
    $serie = serieBienDesdePost();
    exigirSerieBienNueva($conn, $serie);
    if (empty($_FILES['factura']) || ($_FILES['factura']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) fallar("Falta adjuntar la factura de compra o tasación");
    $imagenes = archivosMultiples('imagenes');
    if (!$imagenes) fallar("Falta adjuntar al menos una imagen");
    if (count($imagenes) > 8) fallar("Podés subir hasta 8 imágenes");
    $factura = guardarArchivo($_FILES['factura'], 'facturas', MIME_FACTURA); $guardados[] = $factura;
    foreach ($imagenes as $img) { $ruta = guardarArchivo($img, 'bienes', MIME_IMAGEN); $guardados[] = $ruta; $rutasImagenes[] = $ruta; }
}

// El nombre del producto es el tipo de bien
$datos = $tipoBien + $modeloBien + ['valor' => $suma, 'nombre_producto' => $tipoBien['tipo_bien'], 'color' => $color, 'serie' => $serie, 'cobertura' => $cobertura,
          'frecuencia' => $frecuencia, 'factura' => $factura, 'imagenes' => $rutasImagenes, 'archivos' => $guardados];

if (!$esStaff) guardarConsulta('Bienes personales', $datos);   // cliente: resumen + CONTRATAR

$numero = persistirPoliza($conn, $idCliente, true, 'Bienes personales', $datos);
header("Location: inicio.php?alta=" . urlencode($numero));
exit;
?>
