<?php
include("polizas_helper.php");
soloPost();
[$idCliente, $esStaff] = clienteObjetivo($conn);

$patente = dominioDesdePost();                         // sin espacios, solo letras y números
exigirVehiculoNuevo($conn, 'patente', $patente);       // no puede haber dos pólizas vigentes con la misma patente

$anio = (int)($_POST['anio'] ?? 0);
if ($anio < 1900 || $anio > (int)date('Y') + 1) fallar("Año de fabricación inválido");

// El chasis y el motor los carga el empleado en el alta; el cliente los informa recién al contratar (paso 2)
$chasis      = $esStaff ? identificadorVehiculo('chasis') : '';
$uso         = elegir('uso', ['particular', 'laboral', 'plataformas-digitales', 'servicio-publico']);
$marca       = marcaDeCatalogo($conn, 'Auto');
$modelo      = modeloDeCatalogo($conn, 'Auto', $marca);
$valor       = valorDelSistema($conn, 'Auto', $marca, $modelo, $anio);   // el valor no lo ingresa el usuario
$motor       = $esStaff ? identificadorVehiculo('motor') : '';
$combustible = elegir('combustible', ['nafta', 'gasoil', 'gnc', 'otros']);
$cobertura   = elegir('cobertura', COBERTURAS);
// El empleado elige la forma de pago al cargar la póliza; el cliente la elige en el resumen, comparando la prima mensual con la anual
$frecuencia  = $esStaff ? elegir('frecuencia_pago', ['Mensual', 'Anual']) : 'Mensual';

if ($esStaff) { exigirVehiculoNuevo($conn, 'chasis', $chasis); exigirVehiculoNuevo($conn, 'motor', $motor); }   // el cliente informa chasis y motor al contratar

$datos = ['valor' => $valor, 'patente' => $patente, 'anio' => $anio, 'chasis' => $chasis, 'uso' => $uso, 'marca' => $marca, 'modelo' => $modelo,
          'motor' => $motor, 'combustible' => $combustible, 'cobertura' => $cobertura, 'frecuencia' => $frecuencia, 'archivos' => []];

if (!$esStaff) guardarConsulta('Auto', $datos);   // cliente: resumen + CONTRATAR

$numero = persistirPoliza($conn, $idCliente, true, 'Auto', $datos);
header("Location: inicio.php?alta=" . urlencode($numero));
exit;
?>
