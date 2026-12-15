<?php
// Crea la preferencia de pago de Mercado Pago para UNA cuota del cliente que inició sesión.
// El monto y todos los datos salen de la base: nunca se aceptan desde el navegador.
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente'], true);
header("Content-Type: application/json; charset=utf-8");

function salir(array $d, int $codigo = 200): void { http_response_code($codigo); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

$in = json_decode(file_get_contents("php://input"), true) ?: [];
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($in['csrf'] ?? ''))) salir(["error" => "Solicitud inválida."], 403);

$cuota = cuotaDeCliente($conn, (int)($in['id_pago'] ?? 0), (int)$_SESSION['id_usuario']);
if (!$cuota) salir(["error" => "No se encontró la cuota."], 404);
if ($motivo = motivoNoPagable($cuota)) salir(["error" => $motivo], 409);

$base = urlBasePago();
$nro = $cuota['nro_cuota'] ? "Cuota {$cuota['nro_cuota']}/{$cuota['total_cuotas']} - " : '';
$preferencia = [
    "items" => [[
        "title"       => $nro . "Póliza " . $cuota['numero_poliza'] . " (" . $cuota['tipo_poliza'] . ")",
        "quantity"    => 1,
        "currency_id" => "ARS",
        "unit_price"  => round((float)$cuota['monto'], 2),
    ]],
    "external_reference" => "cuota-" . $cuota['id_pago'],
    "back_urls" => [
        "success" => $base . "/pago_resultado.php",
        "failure" => $base . "/pago_resultado.php",
        "pending" => $base . "/pago_resultado.php",
    ],
    "auto_return" => "approved",
];
$cfg = configPagos();
if (!empty($cfg['notification_url'])) $preferencia["notification_url"] = $cfg['notification_url'];

$r = mpLlamar('POST', '/checkout/preferences', $preferencia);
// Algunos entornos locales no aceptan auto_return: se reintenta sin él
if (!in_array($r['http'], [200, 201], true) && stripos(json_encode($r['json']), 'auto_return') !== false) {
    unset($preferencia['auto_return']);
    $r = mpLlamar('POST', '/checkout/preferences', $preferencia);
}

if (in_array($r['http'], [200, 201], true) && !empty($r['json']['init_point'])) {
    $up = $conn->prepare("UPDATE pagos SET preference_id = ? WHERE id_pago = ?");
    $up->bind_param("si", $r['json']['id'], $cuota['id_pago']);
    $up->execute();
    salir(["link_de_pago" => $r['json']['init_point']]);
}

$detalle = $r['error'] !== '' ? $r['error'] : (string)($r['json']['message'] ?? ('HTTP ' . $r['http']));
salir(["error" => "No se pudo crear el pago en Mercado Pago.", "detalle" => $detalle], 502);
?>
