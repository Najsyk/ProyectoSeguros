<?php
// Descarga en PDF de una cuota del cliente: datos del cliente y de la póliza, número de póliza, valor de la cuota, tipo de pago
// (mensual o anual), fecha de emisión y datos del pago. Solo el titular puede descargar sus propias cuotas.
include("admin_helper.php");
require_once __DIR__ . "/pdf_simple.php";
requerirRol(['Cliente']);

$idPago = (int)($_GET['id_pago'] ?? 0);
$st = $conn->prepare("SELECT pg.id_pago, pg.fecha_pago, pg.fecha_pagado, pg.monto, pg.estado_pago, pg.nro_cuota, pg.total_cuotas, pg.referencia_transaccion, pg.metodo,
                             p.id_poliza, p.numero_poliza, p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.estado AS estado_poliza, p.fecha_inicio, p.fecha_vencimiento,
                             u.id_usuario AS dni, u.nombre, u.apellido, u.mail, c.localidad, c.direccion, c.celular
                      FROM pagos pg
                      JOIN polizas p ON p.id_poliza = pg.id_poliza
                      JOIN clientes c ON c.id_cliente = p.id_cliente
                      JOIN usuarios u ON u.id_usuario = c.id_usuario
                      WHERE pg.id_pago = ? AND c.id_usuario = ?");
$st->bind_param("ii", $idPago, $_SESSION['id_usuario']);
$st->execute();
$c = $st->get_result()->fetch_assoc();
if (!$c) { http_response_code(404); exit("No se encontró la cuota."); }

// Datos del bien asegurado (marca y modelo, o producto)
$tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];
$d = filaDetalle($conn, $tablas[$c['tipo_poliza']], (int)$c['id_poliza']);
$bien = $c['tipo_poliza'] === 'Bienes personales'
    ? trim(mb_strtoupper(($d['marca'] ?? '') . ' - ' . ($d['modelo'] ?? ''), 'UTF-8') . ' (' . ($d['nombre_producto'] ?? '') . ')')
    : mb_strtoupper(trim(($d['marca'] ?? '') . ' - ' . ($d['modelo'] ?? '')), 'UTF-8');

$anual = $c['frecuencia_pago'] === 'Anual';
$estadoTxt = ['Confirmado' => 'PAGADA', 'Pendiente' => 'PENDIENTE DE PAGO', 'Rechazado' => 'PAGO RECHAZADO', 'Anulado' => 'ANULADA'][$c['estado_pago']] ?? $c['estado_pago'];
$fmt = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '-';

$pdf = new PdfSimple("Cuota " . $c['numero_poliza']);
$pdf->linea($c['estado_pago'] === 'Confirmado' ? 'Comprobante de cuota' : 'Detalle de cuota', true, 16);
$pdf->linea("Fecha de emisión: " . date('d/m/Y H:i'), false, 9);
$pdf->espacio(10);

$pdf->linea("Datos del cliente", true, 11);
$pdf->tabla(['Dato', 'Valor'], [
    ['Nombre y apellido', $c['apellido'] . ', ' . $c['nombre']], ['DNI', (string)$c['dni']], ['Correo', $c['mail']],
    ['Domicilio', trim(($c['direccion'] ?? '') . ' ' . ($c['localidad'] ?? ''))], ['Celular', (string)($c['celular'] ?? '-')],
], [30, 70]);
$pdf->espacio(12);

$pdf->linea("Datos de la póliza", true, 11);
$pdf->tabla(['Dato', 'Valor'], array_values(array_filter([
    ['Número de póliza', $c['numero_poliza']], ['Tipo de póliza', $c['tipo_poliza']], ['Bien asegurado', $bien],
    $c['cobertura'] ? ['Cobertura', $c['cobertura']] : null,
    ['Estado de la póliza', $c['estado_poliza']], ['Vigencia', $c['estado_poliza'] === 'Pendiente' ? 'Comienza con el primer pago' : $fmt($c['fecha_inicio']) . ' al ' . $fmt($c['fecha_vencimiento'])],
])), [30, 70]);
$pdf->espacio(12);

$pdf->linea("Datos de la cuota", true, 11);
$pdf->tabla(['Dato', 'Valor'], array_values(array_filter([
    ['Tipo de pago', $anual ? 'Anual' : 'Mensual'],
    ['Cuota', $anual ? 'Cuota anual ' . date('Y', strtotime($c['fecha_pago'])) : ($c['nro_cuota'] ? (int)$c['nro_cuota'] . ' de ' . (int)$c['total_cuotas'] : '-')],
    ['Valor de la cuota', dineroAR($c['monto'])],
    ['Vencimiento', $fmt($c['fecha_pago'])],
    ['Estado del pago', $estadoTxt],
    $c['fecha_pagado'] ? ['Fecha de pago', date('d/m/Y H:i', strtotime($c['fecha_pagado']))] : null,
    $c['metodo'] ? ['Medio de pago', $c['metodo']] : null,
    $c['referencia_transaccion'] ? ['Referencia de la operación', $c['referencia_transaccion']] : null,
])), [30, 70]);
$pdf->espacio(12);
$pdf->linea($c['estado_pago'] === 'Confirmado'
    ? "Este documento certifica el pago registrado en el sistema. La póliza está activa mientras las cuotas se mantengan al día."
    : "Este documento no es un comprobante de pago: la cuota todavía no figura como paga.", false, 9);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="cuota_' . preg_replace('/[^A-Za-z0-9\-]/', '', $c['numero_poliza']) . '_' . ($c['nro_cuota'] ?: 'anual') . '.pdf"');
echo $pdf->salida();
exit;
