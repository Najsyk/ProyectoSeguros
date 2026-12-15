<?php
include("polizas_helper.php");
soloPost();
[$idCliente, $esStaff] = clienteObjetivo($conn);

$patente = dominioDesdePost();                         // sin espacios, solo letras y números
exigirVehiculoNuevo($conn, 'patente', $patente);       // no puede haber dos pólizas vigentes con la misma patente

$anio = (int)($_POST['anio'] ?? 0);
if ($anio < 1900 || $anio > (int)date('Y') + 1) fallar("Año de fabricación inválido");

// El chasis y el motor los carga el empleado en el alta; el cliente los informa recién al contratar (paso 2)
$chasis = $esStaff ? identificadorVehiculo('chasis') : '';
$motor  = $esStaff ? identificadorVehiculo('motor') : '';
$marca  = marcaDeCatalogo($conn, 'Moto');
$modelo = modeloDeCatalogo($conn, 'Moto', $marca);
$valor  = valorDelSistema($conn, 'Moto', $marca, $modelo, $anio);   // el valor no lo ingresa el usuario
$uso    = elegir('uso', ['particular', 'comercial', 'recreativo']);
$cobertura  = elegir('cobertura', COBERTURAS);
$frecuencia = $esStaff ? elegir('frecuencia_pago', ['Mensual', 'Anual']) : 'Mensual';

if ($esStaff) { exigirVehiculoNuevo($conn, 'chasis', $chasis); exigirVehiculoNuevo($conn, 'motor', $motor); }   // el cliente informa chasis y motor al contratar

$datos = ['valor' => $valor, 'patente' => $patente, 'anio' => $anio, 'chasis' => $chasis, 'motor' => $motor, 'marca' => $marca, 'modelo' => $modelo,
          'uso' => $uso, 'cobertura' => $cobertura, 'frecuencia' => $frecuencia, 'archivos' => []];

if (!$esStaff) guardarConsulta('Moto', $datos);   // cliente: resumen + CONTRATAR

$numero = persistirPoliza($conn, $idCliente, true, 'Moto', $datos);
header("Location: inicio.php?alta=" . urlencode($numero));
exit;
?>
