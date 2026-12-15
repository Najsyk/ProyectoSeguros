<?php
// Aviso automático de Mercado Pago (solo funciona si el sitio es público; en localhost no llega).
// No se confía en el contenido del aviso: el pago se consulta a la API de Mercado Pago.
include("conexion.php");
require_once __DIR__ . "/calcular_prima.php";
require_once __DIR__ . "/pagos_helper.php";

$in = json_decode(file_get_contents("php://input"), true) ?: [];
$tipo = $in['type'] ?? $_GET['type'] ?? $_GET['topic'] ?? '';
$id = preg_replace('/[^0-9]/', '', (string)($in['data']['id'] ?? $_GET['data_id'] ?? $_GET['data.id'] ?? $_GET['id'] ?? ''));

if ($tipo === 'payment' && $id !== '') {
    $r = mpLlamar('GET', '/v1/payments/' . $id);
    if ($r['http'] === 200 && is_array($r['json'])) aplicarPagoMP($conn, $r['json']);
}
http_response_code(200);
echo "ok";
?>
