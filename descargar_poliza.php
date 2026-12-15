<?php
// Descarga en PDF de la póliza del cliente (solo pólizas activas): frente de póliza, plan de pago y, en autos y motos,
// el certificado Mercosur con la credencial y el seguro obligatorio. Solo el titular puede descargar sus propias pólizas.
include("admin_helper.php");
require_once __DIR__ . "/coberturas_helper.php";
require_once __DIR__ . "/pdf_poliza.php";
requerirRol(['Cliente']);

// ---------------------------------------------------------------------------
// Textos y datos fijos del certificado Mercosur y del seguro obligatorio.
// Revisalos con los datos reales de la aseguradora antes de usarlos: son los del modelo de póliza de referencia.
// ---------------------------------------------------------------------------
const POLIZA_MERCOSUR_TITULO_ES = 'CERTIFICADO DE PÓLIZA ÚNICA DE SEGURO DE RESPONSABILIDAD CIVIL DEL PROPIETARIO Y/O CONDUCTOR DE VEHÍCULOS DE PASEO O DE ALQUILER NO MATRICULADOS EN EL PAÍS DE INGRESO EN VIAJE INTERNACIONAL, DAÑOS CAUSADOS A PERSONAS O COSAS NO TRANSPORTADAS.';
const POLIZA_MERCOSUR_TITULO_PT = 'CERTIFICADO DE APÓLICE ÚNICA DE SEGURO DE RESPONSABILIDADE CIVIL DO PROPRIETÁRIO E/OU CONDUTOR DE VEÍCULOS DE PASSEIO OU DE ALUGUEL NÃO MATRICULADOS NO PAÍS DE INGRESSO EM VIAGEM INTERNACIONAL, DANOS CAUSADOS A PESSOAS OU OBJETOS NÃO TRANSPORTADOS.';
const POLIZA_MERCOSUR_CERT_ES = 'Certifica que el vehículo, cuyos datos se detallan anteriormente, se encuentra amparado en el riesgo de responsabilidad civil conforme a los montos y condiciones establecidas en la Resolución del Grupo Mercado Común a los países integrantes del Mercosur.';
const POLIZA_MERCOSUR_CERT_PT = 'Certifica que o veículo, cujos dados enumeram-se anteriormente, está amparado no risco de responsabilidade civil, segundo os valores e condições estabelecidas na Resolução do Grupo Mercado Comum para os países integrantes do Mercosul.';

// Límites en dólares: [muerte y/o daños personales por persona, límite por evento, daños materiales por tercero, límite por evento]
const POLIZA_MERCOSUR_LIMITES = [
    'BRASIL - PARAGUAY - URUGUAY' => [40000, 200000, 20000, 40000],
    'CHILE - BOLIVIA - PERU'      => [40000, 120000, 40000, 120000],
];

// País, aseguradora representante, dirección, teléfonos de denuncia
const POLIZA_MERCOSUR_REPRESENTANTES = [
    ['BRASIL',   'YELUM SEGURADORA.', 'Rua Dr. Geraldo C. Moreira, 110 SAO PABLO SP 04571-020', 'Denuncias (55) 40045423 (Cap. y reg. Metrop.). 0800-7095423 (demás regiones).'],
    ['PARAGUAY', 'EL COMERCIO PARAGUAYO S.A. CIA. DE SEGUROS GRALES.', 'Alberdi Nº 453 ASUNCIÓN (P)', 'Denuncias: (021) 439-3000'],
    ['URUGUAY',  'BANCO DE SEGUROS DEL ESTADO', 'Bvar. Artigas 3821 MONTEVIDEO (R.O.U.)', 'Denuncias: 02-1994 / 5982-203.37.73'],
    ['CHILE',    'HDI - CHILE', 'Av. Manquehue Norte N° 160, Piso 19 Los Condes SANTIAGO DE CHILE', 'Denuncias: +56 2 27154544, +56 2 24976234, +56 2 24974671'],
    ['BOLIVIA',  'CREDIFORM INTERNATIONAL S.A.', 'Potosí N° 1220 esq. Ayacucho LA PAZ - BOLIVIA', 'Denuncias: (00591-2) 2315566'],
    ['PERU',     'RIMAC SEGUROS Y REASEGUROS', 'Avenida Begonias N° 650, San Isidro, Lima PERÚ', 'Denuncias: 981939748'],
];

const POLIZA_SORC_TITULO = 'SEGURO OBLIGATORIO DEL AUTOMOTOR CONFORME DECRETO 1716/08 (Reglamentario de la Ley Nacional de Tránsito y Seguridad Vial N°26363)';
const POLIZA_SORC_TEXTO_1 = 'La posesión de este comprobante obligatorio será prueba suficiente de la vigencia del seguro obligatorio de automotores exigido por el art. 68 de la Ley N°24449. Conforme el art. 2° de la Disp. N°70/2009 de la AGENCIA NACIONAL DE SEGURIDAD VIAL, la falta de portación del recibo de pago de la prima del seguro obligatorio por parte del conductor del vehículo, no podrá ser aducida por la Autoridad de Constatación para determinar el incumplimiento de los requisitos para la circulación.';
const POLIZA_SORC_TEXTO_2 = 'EN CASO DE SINIESTRO obtenga los siguientes datos: Nombre, dirección, teléfono y registro del conductor. Marca, patente, propietario y seguro de tercero. Nombre, dirección y teléfono de los testigos. Luego diríjase a la Compañía.';

// ---------------------------------------------------------------------------
// Piezas de diseño
// ---------------------------------------------------------------------------
function encabezadoPoliza(PdfPoliza $pdf, string $titulo, string $empresa, string $seccion, ?string $cobertura, string $numero): void {
    $ts = $pdf->ancho($titulo, 15, true) > 330 ? 11 : 15;
    $pdf->texto(40, 50, $titulo, $ts, true, '#000000');
    $pdf->texto(300, 50, $empresa, 15, true, '#1e5a8e', 'R', 255);
    $pdf->rect(40, 58, 515, 4, '#1e5a8e');
    $pdf->rect(40, 68, 515, 22, null, '#aaaaaa', 0.8);
    $pdf->texto(47, 83, 'SECCIÓN', 8.5, true, '#1e5a8e');
    $pdf->rect(92, 72, 118, 14, '#808080');
    $pdf->texto(92, 82, $seccion, 8, true, '#ffffff', 'C', 118);
    $pdf->texto(222, 83, 'COBERTURA', 8.5, true, '#1e5a8e');
    $pdf->rect(282, 72, 138, 14, '#808080');
    $pdf->texto(282, 82, $pdf->ajustar($cobertura ? mb_strtoupper($cobertura, 'UTF-8') : '-', 132, 7.5, true), 7.5, true, '#ffffff', 'C', 138);
    $pdf->texto(430, 83, 'PÓLIZA', 8.5, true, '#1e5a8e');
    $pdf->rect(470, 72, 78, 14, '#808080');
    $pdf->texto(470, 82, $numero, 8, true, '#ffffff', 'C', 78);
}

function barraPoliza(PdfPoliza $pdf, float $y, string $titulo, float $x = 40, float $w = 515): void {
    $pdf->rect($x, $y, $w, 16, '#808080');
    $pdf->texto($x + 8, $y + 11.5, $titulo, 9, true, '#ffffff');
}

// Etiqueta sobre fondo gris y, debajo, el valor
function campoPoliza(PdfPoliza $pdf, float $x, float $y, float $w, string $etiqueta, string $valor): void {
    $pdf->rect($x, $y, $w, 13, '#e6e6e6');
    $pdf->texto($x + 4, $y + 9.5, $etiqueta, 7.5, true, '#333333');
    $pdf->texto($x + 4, $y + 25, $pdf->ajustar($valor, $w - 8, 9), 9);
}

function cabeceraCuotas(PdfPoliza $pdf, float $y): void {
    $cols = [[40, 200, 'CUOTA Y VENCIMIENTO'], [244, 55, 'MONEDA'], [303, 85, 'MONTO CUOTA'], [392, 85, 'SALDO CUOTA'], [481, 74, 'ESTADO']];
    foreach ($cols as $c) {
        $pdf->rect($c[0], $y, $c[1], 22, '#808080', '#555555', 0.5);
        $pdf->texto($c[0], $y + 14, $c[2], 8, true, '#ffffff', 'C', $c[1]);
    }
}

// Credencial para recortar. Con $conSorc se agrega, a la derecha, el texto del seguro obligatorio (autos y motos).
function credencialPoliza(PdfPoliza $pdf, float $y, string $empresa, array $p, array $filas, bool $conSorc): void {
    $fmt = fn($f) => date('d/m/Y', strtotime($f));
    $h = 205;
    $wl = $conSorc ? 300 : 515;

    $pdf->rect(40, $y, $wl, $h, '#ffffff', '#1e5a8e', 1);
    $pdf->rect(40, $y, $wl, 26, '#1b3a5c');
    $pdf->texto(50, $y + 17, 'Póliza ' . $p['numero_poliza'], 9.5, true, '#ffffff');
    $pdf->texto(40, $y + 17, $empresa, 11, true, '#ffffff', 'R', $wl - 10);
    $cliente = 'Cliente: ' . $p['dni'] . ' ' . mb_strtoupper($p['nombre'] . ' ' . $p['apellido'], 'UTF-8');
    $pdf->texto(50, $y + 48, $pdf->ajustar($cliente, $wl - 20, 10, true), 10, true, '#1e5a8e');

    $xv = 40 + $wl - 120;
    $yy = $y + 68;
    foreach ($filas as $f) {
        $pdf->texto(50, $yy, $f[0], 7.5, false, '#555555');
        $pdf->texto(96, $yy, $pdf->ajustar($f[1], $xv - 96 - 6, 7.5, true), 7.5, true);
        $yy += 13;
    }
    $pdf->rect($xv, $y + 62, 110, 52, '#e6e6e6');
    $pdf->texto($xv + 6, $y + 76, 'Vigencia desde', 8, true, '#1e5a8e');
    $pdf->texto($xv + 6, $y + 87, $fmt($p['fecha_inicio']), 8.5, true);
    $pdf->texto($xv + 6, $y + 100, 'Vigencia hasta', 8, true, '#1e5a8e');
    $pdf->texto($xv + 6, $y + 111, $fmt($p['fecha_vencimiento']), 8.5, true);
    $pdf->texto($xv, $y + 128, 'Plan de pago: ' . $p['frecuencia_pago'], 7.5, true);

    $pdf->rect(40, $y + $h - 36, $wl, 36, '#e6e6e6');
    $pdf->parrafo(50, $y + $h - 23, $wl - 20, 'Para consultas o denuncias de siniestros comuníquese con un asesor desde el chat del sistema.', 7.5, true, '#333333', 9.5);

    if ($conSorc) {
        $x = 40 + $wl + 8;
        $w = 555 - $x;
        $pdf->rect($x, $y, $w, $h, '#ffffff', '#1e5a8e', 1);
        $pdf->rect($x, $y, $w, 26, '#1b3a5c');
        $pdf->texto($x + 8, $y + 17, 'Póliza ' . $p['numero_poliza'], 9.5, true, '#ffffff');
        $yy = $pdf->parrafo($x + 8, $y + 40, $w - 16, POLIZA_SORC_TITULO, 6.6, true, '#000000', 8);
        $yy = $pdf->parrafo($x + 8, $yy + 3, $w - 16, POLIZA_SORC_TEXTO_1, 6.2, false, '#000000', 7.4);
        $pdf->parrafo($x + 8, $yy + 3, $w - 16, POLIZA_SORC_TEXTO_2, 6.2, true, '#000000', 7.4);
    }
}

// ---------------------------------------------------------------------------
// Datos
// ---------------------------------------------------------------------------
$numero = trim($_GET['numero'] ?? '');
$st = $conn->prepare("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.estado, p.cobertura, p.frecuencia_pago, p.valor, p.fecha_inicio, p.fecha_vencimiento, p.motivo_baja,
                             u.id_usuario AS dni, u.nombre, u.apellido, u.mail, c.direccion, c.localidad
                      FROM polizas p
                      JOIN clientes c ON c.id_cliente = p.id_cliente
                      JOIN usuarios u ON u.id_usuario = c.id_usuario
                      WHERE p.numero_poliza = ? AND c.id_usuario = ?");
$st->bind_param("si", $numero, $_SESSION['id_usuario']);
$st->execute();
$p = $st->get_result()->fetch_assoc();
if (!$p) { http_response_code(404); exit("No se encontró la póliza."); }
if ($p['estado'] !== 'Activa' || polizaVencida($p)) {
    http_response_code(409);
    exit("La póliza se puede descargar cuando está activa (después de pagar la primera cuota).");
}

$tipo = $p['tipo_poliza'];
$esVeh = in_array($tipo, ['Auto', 'Moto'], true);
$tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];
$d = filaDetalle($conn, $tablas[$tipo], (int)$p['id_poliza']);

$st = $conn->prepare("SELECT prima_final, prima_anual FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
$st->bind_param("i", $p['id_poliza']);
$st->execute();
$cot = $st->get_result()->fetch_assoc() ?: [];

$st = $conn->prepare("SELECT nro_cuota, total_cuotas, fecha_pago, monto, estado_pago, concepto FROM pagos
                      WHERE id_poliza = ? AND estado_pago <> 'Anulado' ORDER BY fecha_pago, id_pago");
$st->bind_param("i", $p['id_poliza']);
$st->execute();
$cuotas = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$cfgMail = require __DIR__ . '/config_mail.php';
$empresa = mb_strtoupper((string)($cfgMail['nombre_remitente'] ?? 'Seguros'), 'UTF-8');

$fmt = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '-';
$up = fn($s) => mb_strtoupper(trim((string)$s), 'UTF-8');
$secciones = ['Auto' => 'AUTOMOTORES', 'Moto' => 'MOTOVEHÍCULOS', 'Bicicleta' => 'BICICLETAS', 'Bienes personales' => 'BIENES PERSONALES'];
$seccion = $secciones[$tipo];
$anual = ($p['frecuencia_pago'] === 'Anual');
$nombreCompleto = $up($p['nombre'] . ' ' . $p['apellido']);
$marcaModelo = $up(($d['marca'] ?? '') . ' ' . ($d['modelo'] ?? ''));
$usoTxt = $up(str_replace('-', ' ', (string)($d['uso'] ?? '')));

// Datos del bien asegurado
switch ($tipo) {
    case 'Auto':
        $bien = ['Marca' => $up($d['marca'] ?? ''), 'Modelo' => $up($d['modelo'] ?? ''), 'Año' => (string)($d['anio'] ?? ''), 'Dominio' => $up($d['patente'] ?? ''),
                 'N° de motor' => $up($d['motor'] ?? ''), 'N° de chasis' => $up($d['chasis'] ?? ''), 'Combustible' => $up($d['combustible'] ?? ''), 'Uso' => $usoTxt];
        $filasCred = [['Modelo', $marcaModelo], ['T. Vehículo', 'AUTO'], ['Motor', $up($d['motor'] ?? '')], ['Chasis', $up($d['chasis'] ?? '')],
                      ['Año', (string)($d['anio'] ?? '')], ['Patente', $up($d['patente'] ?? '')]];
        break;
    case 'Moto':
        $bien = ['Marca' => $up($d['marca'] ?? ''), 'Modelo' => $up($d['modelo'] ?? ''), 'Año' => (string)($d['anio'] ?? ''), 'Dominio' => $up($d['patente'] ?? ''),
                 'N° de motor' => $up($d['motor'] ?? ''), 'N° de chasis' => $up($d['chasis'] ?? ''), 'Uso' => $usoTxt];
        $filasCred = [['Modelo', $marcaModelo], ['T. Vehículo', 'MOTO'], ['Motor', $up($d['motor'] ?? '')], ['Chasis', $up($d['chasis'] ?? '')],
                      ['Año', (string)($d['anio'] ?? '')], ['Patente', $up($d['patente'] ?? '')]];
        break;
    case 'Bicicleta':
        $rodado = isset($d['rodado']) ? (string)(float)$d['rodado'] : '';
        $bien = ['Marca' => $up($d['marca'] ?? ''), 'Modelo' => $up($d['modelo'] ?? ''), 'Año' => (string)($d['anio'] ?? ''), 'Tipo' => $up($d['tipo'] ?? ''),
                 'Rodado' => $rodado, 'Material del cuadro' => $up($d['material'] ?? ''), 'N° de cuadro / serie' => $up($d['cuadro_serie'] ?? ''), 'Uso' => $usoTxt];
        $filasCred = [['Modelo', $marcaModelo], ['Tipo', $up($d['tipo'] ?? '')], ['Rodado', $rodado], ['Material', $up($d['material'] ?? '')],
                      ['N° de serie', $up($d['cuadro_serie'] ?? '')], ['Año', (string)($d['anio'] ?? '')]];
        break;
    default:
        $bien = ['Categoría' => $up($d['categoria_bien'] ?? ''), 'Tipo de bien' => $up($d['tipo_bien'] ?? ''), 'Marca' => $up($d['marca'] ?? ''), 'Modelo' => $up($d['modelo'] ?? ''),
                 'N° de serie' => $up($d['numero_serie'] ?? ''), 'Color' => $up($d['color'] ?? '')];
        $filasCred = [['Producto', $up($d['tipo_bien'] ?? '')], ['Modelo', $marcaModelo], ['N° de serie', $up($d['numero_serie'] ?? '')], ['Color', $up($d['color'] ?? '')]];
}
$bien = array_filter($bien, fn($v) => trim((string)$v) !== '');
$filasCred = array_values(array_filter($filasCred, fn($f) => trim((string)$f[1]) !== ''));

$pdf = new PdfPoliza('Póliza ' . $p['numero_poliza'] . ' · impresa el ' . date('d/m/Y'));
$enc = fn(string $titulo) => encabezadoPoliza($pdf, $titulo, $empresa, $seccion, $p['cobertura'], $p['numero_poliza']);

// ---------------------------------------------------------------------------
// Página 1: frente de póliza
// ---------------------------------------------------------------------------
$pdf->nuevaPagina();
$enc('FRENTE DE PÓLIZA');

barraPoliza($pdf, 108, 'DATOS DE LA PÓLIZA', 40, 250);
$dias = (int)round((strtotime($p['fecha_vencimiento']) - strtotime($p['fecha_inicio'])) / 86400);
$etqValor = ($tipo === 'Bienes personales') ? 'Suma asegurada' : 'Valor del bien';
campoPoliza($pdf, 40, 130, 121, 'Vigencia desde', $fmt($p['fecha_inicio']));
campoPoliza($pdf, 169, 130, 121, 'Vigencia hasta', $fmt($p['fecha_vencimiento']));
campoPoliza($pdf, 40, 164, 121, 'Término (en días)', (string)$dias);
campoPoliza($pdf, 169, 164, 121, 'Fecha de emisión', $fmt($p['fecha_inicio']));
campoPoliza($pdf, 40, 198, 121, 'Forma de pago', $up($p['frecuencia_pago']));
campoPoliza($pdf, 169, 198, 121, $etqValor, $p['valor'] !== null ? dineroAR($p['valor']) : '-');

barraPoliza($pdf, 108, 'DATOS DEL ASEGURADO', 305, 250);
$pdf->rect(305, 124, 250, 108, '#f2f2f2');
$aseg = ['NOMBRE' => $nombreCompleto, 'DNI' => (string)$p['dni'], 'DOMICILIO' => $up($p['direccion'] ?? '') ?: '-',
         'LOCALIDAD' => $up($p['localidad'] ?? '') ?: '-', 'CORREO' => (string)$p['mail']];
$yy = 142;
foreach ($aseg as $k => $v) {
    $pdf->texto(313, $yy, $k, 8, true, '#1e5a8e');
    $x = 313 + $pdf->ancho($k, 8, true) + 6;
    $pdf->texto($x, $yy, $pdf->ajustar($v, 547 - $x, 9), 9);
    $yy += 19;
}

barraPoliza($pdf, 246, 'DESCRIPCIÓN DEL OBJETO ASEGURADO');
$i = 0;
foreach ($bien as $k => $v) {
    campoPoliza($pdf, 40 + ($i % 3) * 175, 268 + intdiv($i, 3) * 34, 165, $k, (string)$v);
    $i++;
}
$y = 268 + (int)ceil(count($bien) / 3) * 34 + 10;

// Riesgos cubiertos según la cobertura contratada
$col = array_search($p['cobertura'], coberturasOrden($tipo), true);
if ($col !== false) {
    $info = coberturasInfo($tipo);
    barraPoliza($pdf, $y, 'RIESGOS CUBIERTOS');
    $y += 31;
    foreach ($info['filas'] as $f) {
        if (empty($f[$col + 1])) continue;
        $pdf->texto(48, $y, '•', 9, true, '#1e5a8e');
        $pdf->texto(60, $y, $f[0], 9);
        $y += 15;
    }
    $y = $pdf->parrafo(40, $y + 6, 515, 'Los alcances son orientativos. El detalle completo, los límites y las exclusiones figuran en las condiciones de la póliza.', 7.5, false, '#555555');
    $y += 10;
}

// Prima
barraPoliza($pdf, $y, 'PRIMA');
$base = $anual ? ($cot['prima_anual'] ?? null) : ($cot['prima_final'] ?? null);
campoPoliza($pdf, 40, $y + 22, 165, 'Forma de pago', $up($p['frecuencia_pago']));
campoPoliza($pdf, 215, $y + 22, 165, $anual ? 'Prima anual' : 'Prima mensual', $base !== null ? dineroAR($base) : '-');
campoPoliza($pdf, 390, $y + 22, 165, 'Cantidad de cuotas', $anual ? '1' : '12');

// ---------------------------------------------------------------------------
// Página 2: plan de pago
// ---------------------------------------------------------------------------
$pdf->nuevaPagina();
$enc('PAGO CONSOLIDADO al ' . date('d-m-Y'));
$pdf->rect(40, 108, 515, 36, '#ececec');
$pdf->texto(48, 122, 'Período facturado ' . date('d-m-Y', strtotime($p['fecha_inicio'])) . ' al ' . date('d-m-Y', strtotime($p['fecha_vencimiento'])), 9, true);
$riesgo = trim(($esVeh && !empty($d['patente']) ? 'Pat.' . $up($d['patente']) . ' ' : '') . $marcaModelo);
$pdf->texto(48, 136, $pdf->ajustar('* Póliza: ' . $p['numero_poliza'] . ' Riesgo: ' . $riesgo, 500, 9, true), 9, true);
$pdf->rect(40, 150, 515, 20, '#f2f2f2');
$pdf->texto(48, 163, $pdf->ajustar('ASEGURADO: ' . $p['dni'] . ' ' . $nombreCompleto, 500, 8.5, true), 8.5, true, '#1e5a8e');

$y = 182;
cabeceraCuotas($pdf, $y);
$y += 36;
$total = 0.0;
$saldo = 0.0;
$hoyIso = date('Y-m-d');
if (!$cuotas) {
    $pdf->texto(48, $y, 'Todavía no hay cuotas emitidas.', 9);
    $y += 18;
}
foreach ($cuotas as $q) {
    if ($y > 770) {
        $pdf->nuevaPagina();
        $enc('PAGO CONSOLIDADO (continuación)');
        $y = 112;
        cabeceraCuotas($pdf, $y);
        $y += 36;
    }
    $monto = (float)$q['monto'];
    $pagada = ($q['estado_pago'] === 'Confirmado');
    $total += $monto;
    if (!$pagada) $saldo += $monto;
    if ($pagada) { $est = 'PAGADA'; $colEst = '#1b6e2d'; }
    elseif ($q['estado_pago'] === 'Rechazado') { $est = 'RECHAZADA'; $colEst = '#a11111'; }
    elseif ($q['fecha_pago'] < $hoyIso) { $est = 'VENCIDA'; $colEst = '#a11111'; }
    else { $est = 'PENDIENTE'; $colEst = '#b36b00'; }
    $etq = $q['nro_cuota'] ? (int)$q['nro_cuota'] . '/' . (int)$q['total_cuotas'] : ($q['concepto'] ?: 'Ajuste');
    $etq .= ' Vencimiento ' . date('d/m/Y', strtotime($q['fecha_pago'])) . '.';

    $pdf->rect(40, $y - 11, 515, 15, '#ececec');
    $pdf->texto(44, $y, $pdf->ajustar($etq, 192, 8.5), 8.5, false, '#000000', 'C', 192);
    $pdf->texto(244, $y, 'PESOS', 8, false, '#333333', 'C', 55);
    $pdf->texto(303, $y, number_format($monto, 2, ',', '.'), 8.5, true, '#000000', 'R', 77);
    $pdf->texto(392, $y, number_format($pagada ? 0 : $monto, 2, ',', '.'), 8.5, true, '#000000', 'R', 77);
    $pdf->texto(481, $y, $est, 7.5, true, $colEst, 'C', 74);
    $y += 18;
}
if ($cuotas) {
    $pdf->linea(40, $y - 6, 555, $y - 6, '#999999', 0.6);
    $pdf->texto(44, $y + 8, 'TOTAL DEL PLAN', 8.5, true);
    $pdf->texto(303, $y + 8, number_format($total, 2, ',', '.'), 8.5, true, '#000000', 'R', 77);
    $pdf->texto(392, $y + 8, number_format($saldo, 2, ',', '.'), 8.5, true, '#000000', 'R', 77);
    $y += 14;
}
$y = $pdf->parrafo(40, $y + 22, 515, 'La póliza se mantiene activa mientras las cuotas se paguen al día. El saldo de cada cuota es el importe que todavía falta pagar.', 8, false, '#555555');

// Bicicletas y bienes personales: no llevan certificado Mercosur, la credencial va a continuación del plan de pago
if (!$esVeh) {
    if ($y + 230 > 790) {
        $pdf->nuevaPagina();
        $enc('CREDENCIAL DE LA PÓLIZA');
        $y = 112;
    }
    $yc = $y + 14;
    $pdf->linea(40, $yc, 555, $yc, '#777777', 0.8, true);
    credencialPoliza($pdf, $yc + 12, $empresa, $p, $filasCred, false);
}

// ---------------------------------------------------------------------------
// Autos y motos: certificado Mercosur (con credencial) y límites
// ---------------------------------------------------------------------------
if ($esVeh) {
    $pdf->nuevaPagina();
    $enc('CERTIFICADO DE MERCOSUR / CERTIFICADO DE MERCOSUL');
    $y = $pdf->parrafo(40, 116, 515, POLIZA_MERCOSUR_TITULO_ES, 7.5, true, '#000000', 9.5);
    $y = $pdf->parrafo(40, $y + 4, 515, POLIZA_MERCOSUR_TITULO_PT, 7.5, true, '#000000', 9.5);
    $pdf->linea(40, $y, 555, $y, '#cccccc');
    $y += 12;

    campoPoliza($pdf, 40, $y, 200, 'ASEGURADORA / SEGURADORA', $empresa);
    campoPoliza($pdf, 250, $y, 150, 'País / país', 'ARGENTINA');
    campoPoliza($pdf, 410, $y, 145, 'POLIZA Nro. / APOLICE Nro.', $p['numero_poliza']);
    $y += 36;
    campoPoliza($pdf, 40, $y, 200, 'Asegurado / segurado', $nombreCompleto);
    campoPoliza($pdf, 250, $y, 305, 'Validez / vigencia', $fmt($p['fecha_inicio']) . ' AL ' . $fmt($p['fecha_vencimiento']));
    $y += 36;
    campoPoliza($pdf, 40, $y, 360, 'Domicilio / endereço', trim($up($p['direccion'] ?? '') . ' ' . $up($p['localidad'] ?? '')));
    campoPoliza($pdf, 410, $y, 145, 'Matrícula / Placa', $up($d['patente'] ?? ''));
    $y += 36;
    campoPoliza($pdf, 40, $y, 360, 'Motor - chasis / motor - chassis', $up($d['motor'] ?? '') . ' / ' . $up($d['chasis'] ?? ''));
    $y += 36;
    campoPoliza($pdf, 40, $y, 360, 'Marca - modelo - año / marca - modelo - ano', $marcaModelo . ' ' . ($d['anio'] ?? ''));
    $y += 38;

    $y = $pdf->parrafo(40, $y + 8, 515, POLIZA_MERCOSUR_CERT_ES, 8.5, false, '#000000', 11);
    $y = $pdf->parrafo(40, $y + 4, 515, POLIZA_MERCOSUR_CERT_PT, 8.5, false, '#000000', 11);
    $pdf->texto(40, $y + 22, 'Fecha / Data: ' . date('d/m/Y'), 9);
    $yc = $y + 48;
    $pdf->linea(40, $yc, 555, $yc, '#777777', 0.8, true);
    credencialPoliza($pdf, $yc + 12, $empresa, $p, $filasCred, true);

    // Límites de responsabilidad y aseguradoras representantes
    $pdf->nuevaPagina();
    $enc('CERTIFICADO DE MERCOSUR / CERTIFICADO DE MERCOSUL');
    $pdf->texto(40, 114, 'SUMAS ASEGURADAS Y LÍMITES MÁXIMOS DE RESPONSABILIDAD POR VEHÍCULO Y EVENTO', 8, true);
    $pdf->texto(40, 125, 'IMPORTANCIA SEGURADOS E LIMITES MAXIMOS DE RESPONSABILIDADE POR VEICULO E EVENTO', 8, true);
    $x0 = 40;
    foreach (POLIZA_MERCOSUR_LIMITES as $paises => $v) {
        $pdf->rect($x0, 136, 252, 30, '#808080');
        $pdf->texto($x0 + 8, 148, 'DAÑOS A TERCEROS NO TRANSPORTADOS', 8.5, true, '#ffffff');
        $pdf->texto($x0 + 8, 160, 'DANOS A TERCEIROS NAO TRANSPORTADOS', 8.5, true, '#ffffff');
        $pdf->rect($x0, 166, 252, 18, '#ffffff', '#cccccc');
        $pdf->texto($x0 + 6, 178, 'LÍMITES PARA ' . $paises, 8.5);
        $filasLim = [
            ['Muerte y/o Daños Personales', 'Morte e/ou Danos Pessoais', 'Por Persona / Por Pessoa', $v[0]],
            ['Muerte y/o Daños Personales', 'Morte e/ou Danos Pessoais', 'Límite Máximo por evento', $v[1]],
            ['Daños Materiales', 'Danos Materiais', 'Por Tercero / Por Terceiro', $v[2]],
            ['Daños Materiales', 'Danos Materiais', 'Límite Máximo por evento', $v[3]],
        ];
        $yl = 190;
        foreach ($filasLim as $f) {
            $pdf->rect($x0, $yl, 252, 26, '#ececec');
            $pdf->texto($x0 + 6, $yl + 11, $f[0], 7.5);
            $pdf->texto($x0 + 6, $yl + 21, $f[1], 7, false, '#666666');
            $pdf->parrafo($x0 + 112, $yl + 11, 74, $f[2], 7.5, false, '#000000', 9);
            $pdf->texto($x0 + 190, $yl + 16, 'u$s ' . number_format($f[3], 0, '.', ','), 8, true, '#000000', 'R', 56);
            $yl += 29;
        }
        $x0 += 263;
    }

    $y = 328;
    $pdf->texto(40, $y, 'DIRECCIONES DE ASEGURADORAS REPRESENTANTES EN LOS PAÍSES DEL CONO SUR', 8, true);
    $pdf->texto(40, $y + 10, 'ENDEREÇOS DAS SEGURADORAS REPRESENTANTES', 8, true);
    $pdf->texto(40, $y + 24, 'Esta cobertura comprende a los siguientes países / Esta cobertura comprende os seguintes paises', 7.5);
    $y += 34;
    $cols = [[40, 60, 'País'], [104, 120, 'Aseguradora / Seguradora'], [228, 140, 'Dirección / Endereço'], [372, 183, 'T.E.']];
    foreach ($cols as $c) {
        $pdf->rect($c[0], $y, $c[1], 18, '#808080');
        $pdf->texto($c[0], $y + 12, $c[2], 8, true, '#ffffff', 'C', $c[1]);
    }
    $y += 22;
    foreach (POLIZA_MERCOSUR_REPRESENTANTES as $r) {
        $n = max(count($pdf->lineas($r[1], 116, 7.5)), count($pdf->lineas($r[2], 136, 7.5)), count($pdf->lineas($r[3], 179, 7.5)), 1);
        $h = $n * 9 + 8;
        $pdf->rect(40, $y, 515, $h, '#f4f4f4', '#dddddd', 0.5);
        $pdf->texto(40, $y + $h / 2 + 3, $r[0], 8, true, '#000000', 'C', 60);
        $pdf->parrafo(108, $y + 11, 116, $r[1], 7.5, false, '#000000', 9);
        $pdf->parrafo(232, $y + 11, 136, $r[2], 7.5, false, '#000000', 9);
        $pdf->parrafo(376, $y + 11, 179, $r[3], 7.5, false, '#000000', 9);
        $y += $h + 3;
    }
    $y = $pdf->parrafo(40, $y + 12, 515, 'OBSERVACIÓN: En el caso de siniestros debe haber contacto con el representante del Asegurador del país donde ocurrió el hecho.', 7.5);
    $pdf->parrafo(40, $y + 2, 515, 'OBSERVAÇÃO: No caso de sinistros deve haver contacto com o representante da Seguradora no país onde ocorreu o fato.', 7.5);
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="poliza_' . preg_replace('/[^A-Za-z0-9\-]/', '', $p['numero_poliza']) . '.pdf"');
echo $pdf->salida();
exit;
