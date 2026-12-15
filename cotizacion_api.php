<?php
// Cotización de un vehículo (auto, moto, bicicleta) o de un bien personal SIN cliente asociado (la usa el empleado).
// Devuelve el valor de referencia y la prima mensual/anual de las 3 coberturas. No guarda nada.
// Datos del cliente que todavía no se conocen: localidad (opcional; si falta, coeficiente neutro 1,00), fecha de nacimiento (opcional; si falta,
// no hay recargo por edad) y siniestros (se asume 0). Al contratar se usan los datos reales del cliente.
include("admin_helper.php");
requerirRol(['Empleado'], true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function fin(array $d): void { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function no(string $m): void { fin(['ok' => false, 'motivo' => $m]); }
$p = fn(string $k): string => trim((string)($_POST[$k] ?? ''));

$tipo = $p('tipo');
if (!in_array($tipo, ['Auto', 'Moto', 'Bicicleta', 'Bienes personales'], true)) no('Elegí qué querés cotizar.');

// ---- Datos opcionales del cliente ----
$localidad = $p('localidad');
$sinZona = ($localidad === '');
if (!$sinZona && !buscarZona($conn, $localidad)) no('Elegí una localidad de la lista (o dejala vacía).');

$fnac = $p('fecha_nacimiento');
if ($fnac !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $fnac);
    if (!$d || $d->format('Y-m-d') !== $fnac || $d > new DateTime()) no('Fecha de nacimiento inválida.');
    $edad = $d->diff(new DateTime())->y;
    if ($edad < 18 || $edad > 110) no('La edad tiene que estar entre 18 y 110 años.');
}

// ---- Valor y datos propios de cada tipo ----
$uso = ''; $comb = ''; $valor = 0.0;
$titulo = ''; $etiqueta = ''; $fuente = ''; $detalle = []; $avisos = [];

if ($tipo === 'Auto' || $tipo === 'Moto') {
    $marca = $p('marca'); $modelo = $p('modelo'); $anio = (int)$p('anio');
    if (!in_array($marca, listaMarcas($conn, $tipo), true)) no('Elegí una marca de la lista.');
    if (!in_array($modelo, listaModelos($conn, $tipo, $marca), true)) no('Elegí un modelo de la lista.');
    $usos = $tipo === 'Auto' ? ['particular', 'laboral', 'plataformas-digitales', 'servicio-publico'] : ['particular', 'comercial', 'recreativo'];
    $uso = $p('uso');
    if (!in_array($uso, $usos, true)) no('Elegí el uso del vehículo.');
    if ($tipo === 'Auto') {
        $comb = $p('combustible');
        if (!in_array($comb, ['nafta', 'gasoil', 'gnc', 'otros'], true)) no('Elegí el tipo de combustible.');
    }
    $r = referenciaVehiculo($conn, $tipo, $marca, $modelo, $anio);
    if (!$r['ok']) no($r['motivo']);
    $valor = (float)$r['valor'];
    $titulo = "$marca $modelo $anio";
    $etiqueta = 'Valor de referencia del vehículo';
    $fuente = $r['fuente'] . ($r['fecha_dato'] ? ' · valor actualizado el ' . date('d/m/Y', strtotime($r['fecha_dato'])) : '') . ' · consultado el ' . date('d/m/Y H:i', strtotime($r['fecha_consulta']));
    if (($r['detalle']['origen'] ?? '') === 'catalogo') {
        $dc = $r['detalle'];
        $detalle = [['Valor 0 km del modelo', dineroAR($dc['valor_0km'])], ['Antigüedad', $dc['anios'] . ' año(s)'],
                    ['Valor resultante', number_format($dc['factor'] * 100, 2, ',', '.') . '% del 0 km']];
    }
    $avisos = $r['avisos'];

} elseif ($tipo === 'Bicicleta') {
    $marca = $p('marca'); $anio = (int)$p('anio');
    if (!in_array($marca, listaMarcas($conn, 'Bicicleta'), true)) no('Elegí una marca de la lista.');
    $m = modeloBicicletaPorId($conn, (int)$p('id_modelo'), $marca);
    if (!$m) no('Elegí un modelo de la lista de esa marca.');
    if ($anio < 1980 || $anio > (int)date('Y') + 1) no('Indicá el año de fabricación.');
    $uso = $p('uso');
    if (!in_array($uso, ['particular', 'comercial'], true)) no('Elegí el uso de la bicicleta.');
    $valor = (float)$m['precio_referencia'];
    $titulo = $marca . ' ' . $m['modelo'] . ' ' . $anio;
    $etiqueta = 'Precio de referencia de la bicicleta';
    $fuente = $m['fuente'] . ' (catálogo de bicicletas) · actualizado el ' . date('d/m/Y', strtotime($m['fecha_actualizacion']));
    $detalle = [['Tipo', ucfirst($m['tipo'])], ['Rodado', (string)(float)$m['rodado']], ['Material del cuadro', $m['material']], ['Año del modelo', (string)(int)$m['anio_modelo']]];
    $avisos[] = 'Precio de referencia orientativo cargado por la administración. No es una tasación.';

} else { // Bienes personales
    $idCat = (int)$p('id_categoria'); $idTipo = (int)$p('id_tipo_bien');
    $t = tipoBienPorId($conn, $idTipo, $idCat);
    if (!$t) no('Elegí la categoría y el tipo de bien.');
    $idModelo = (int)$p('id_modelo');
    $refVal = null;
    if ($idModelo > 0) {
        $m = modeloBienPorId($conn, $idModelo, $idTipo);
        if (!$m) no('El modelo elegido no corresponde al tipo de bien.');
        $refVal = (float)$m['precio_referencia'];
        $marca = $m['marca']; $modelo = $m['modelo'];
    } else {
        $marca = $p('marca') === '__otra__' ? mayus($p('marca_otra')) : $p('marca');
        $modelo = mayus($p('modelo'));
        if ($marca === '' || $modelo === '') no('Indicá la marca y el modelo del bien.');
    }
    $suma = $p('suma_asegurada');
    if ($suma === '' && $refVal !== null) $suma = (string)$refVal;
    if (!is_numeric($suma) || (float)$suma <= 0 || (float)$suma > 9999999999) no('Ingresá la suma asegurada.');
    $valor = (float)$suma;
    $titulo = $t['tipo'] . ' · ' . $marca . ' ' . $modelo;
    $etiqueta = 'Suma asegurada';
    if ($refVal !== null) {
        $dif = $refVal > 0 ? ($valor - $refVal) / $refVal * 100 : 0;
        $fuente = 'Catálogo de bienes personales (valor de referencia)';
        $detalle = [['Precio de referencia del modelo', dineroAR($refVal)], ['Suma frente a la referencia', ($dif >= 0 ? '+' : '') . number_format($dif, 1, ',', '.') . '%']];
        $avisos[] = 'Precio de referencia orientativo. No es una tasación.';
    }
    if ($refVal === null || abs($valor - $refVal) >= 0.01) {
        $avisos[] = 'Cotización personalizada: ' . ($refVal === null ? 'el bien no figura en el catálogo' : 'la suma difiere de la referencia') . '. Al contratar, un empleado revisa los datos y la factura antes de aprobar.';
    }
}

// ---- Cotización de las 3 coberturas ----
$coberturas = $tipo === 'Bienes personales' ? COBERTURAS_BIENES : ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'];
$sel = $p('cobertura');
if (!in_array($sel, $coberturas, true)) $sel = '';

$planes = [];
foreach ($coberturas as $c) {
    $r = cotizarPrima($conn, [
        'tipo' => $tipo, 'valor' => $valor, 'cobertura' => $c, 'localidad' => $localidad, 'sin_zona' => $sinZona,
        'fecha_nacimiento' => $fnac !== '' ? $fnac : null, 'siniestros' => 0, 'uso' => $uso, 'combustible' => $comb,
    ]);
    if (!$r['ok']) no($r['motivo']);
    $fmtPct = fn($x) => ['concepto' => $x['concepto'], 'pct' => number_format((float)$x['pct'], 2, ',', '.')];
    $planes[] = [
        'cobertura' => $c, 'seleccionada' => $c === $sel,
        'mensual_txt' => dineroAR($r['prima_final']), 'anual_txt' => dineroAR($r['prima_anual']),
        'ahorro_txt' => dineroAR($r['prima_final'] * 12 - $r['prima_anual']), 'descuento' => number_format((float)$r['descuento_anual'], 2, ',', '.'),
        'base_txt' => dineroAR($r['prima_base']),
        'recargos' => array_map($fmtPct, $r['recargos']), 'descuentos' => array_map($fmtPct, $r['descuentos']),
    ];
}

if ($sinZona) $avisos[] = 'Sin localidad: se usó un coeficiente neutro (x1,00). Al contratar se aplica el de la localidad del cliente.';
if ($fnac === '') $avisos[] = 'Sin fecha de nacimiento: no se aplicó recargo por edad.';
$avisos[] = 'Se asumió que el cliente no tiene siniestros previos (con descuento por buen historial). Al contratar se aplica su historial real.';

fin(['ok' => true, 'titulo' => $titulo, 'etiqueta_valor' => $etiqueta, 'valor_txt' => dineroAR($valor), 'fuente' => $fuente,
     'detalle_valor' => $detalle, 'avisos' => $avisos, 'planes' => $planes]);
