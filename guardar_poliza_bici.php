<?php
include("polizas_helper.php");
soloPost();
[$idCliente, $esStaff] = clienteObjetivo($conn);

// Marca, modelo (del catálogo), año, tipo, rodado, material, valor declarado, uso (y serie y observaciones si las cargó el empleado)
$b = datosBicicletaDesdePost($conn);
$cobertura  = elegir('cobertura', COBERTURAS);
$frecuencia = $esStaff ? elegir('frecuencia_pago', ['Mensual', 'Anual']) : 'Mensual';

// La factura la carga el empleado en el alta; el cliente la informa recién al contratar (paso 2), igual que en bienes personales
$facturaRuta = null;
if ($esStaff) {
    if (empty($_FILES['factura']) || ($_FILES['factura']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) fallar("Falta adjuntar la factura de compra");
    $facturaRuta = guardarArchivo($_FILES['factura'], 'facturas', MIME_FACTURA);
}

$datos = $b + ['cobertura' => $cobertura, 'frecuencia' => $frecuencia, 'factura' => $facturaRuta, 'archivos' => $facturaRuta ? [$facturaRuta] : []];

if (!$esStaff) guardarConsulta('Bicicleta', $datos);   // cliente: resumen + CONTRATAR

$numero = persistirPoliza($conn, $idCliente, true, 'Bicicleta', $datos);
header("Location: inicio.php?alta=" . urlencode($numero));
exit;
?>
