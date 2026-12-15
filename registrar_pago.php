<?php
// El empleado registra que una cuota se pagó en mostrador (efectivo, transferencia). Si es el primer pago, la póliza se activa.
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Empleado']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: registro_pagos_empleado.php"); exit; }
csrfCheck();

$idPago = (int)($_POST['id_pago'] ?? 0);
$q = trim($_POST['q'] ?? '');
$volver = "registro_pagos_empleado.php" . ($q !== '' ? "?q=" . urlencode($q) : "");
$sep = $q !== '' ? '&' : '?';

$st = $conn->prepare("SELECT pg.estado_pago, pg.id_poliza, p.estado AS estado_poliza, p.fecha_aprobacion, p.numero_poliza, p.fecha_vencimiento, u.id_usuario AS dni, u.estado AS estado_cuenta
                      FROM pagos pg JOIN polizas p ON p.id_poliza = pg.id_poliza
                      JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                      WHERE pg.id_pago = ?");
$st->bind_param("i", $idPago);
$st->execute();
$c = $st->get_result()->fetch_assoc();

if (!$c) { header("Location: $volver{$sep}error=" . urlencode("No se encontró la cuota.")); exit; }
if ($c['estado_cuenta'] !== 'Activo') { header("Location: $volver{$sep}error=" . urlencode("La cuenta del cliente no está activa.")); exit; }
// Registrar un pago modifica la póliza del cliente: hay que haber autenticado al titular (código enviado a su correo)
requerirAutenticacionCliente((int)$c['dni'], $volver);
if (!in_array($c['estado_pago'], ['Pendiente', 'Rechazado'], true)) { header("Location: $volver{$sep}error=" . urlencode("Esa cuota no se puede registrar como paga.")); exit; }
if ($c['estado_poliza'] === 'Cancelada' || ($c['estado_poliza'] === 'Pendiente' && !$c['fecha_aprobacion'])) {
    header("Location: $volver{$sep}error=" . urlencode("La póliza no está en condiciones de recibir pagos.")); exit;
}

if ($c['estado_poliza'] === 'Activa' && $c['fecha_vencimiento'] < date('Y-m-d')) {
    header("Location: $volver{$sep}error=" . urlencode("La póliza está vencida: no admite pagos.")); exit;
}

$r = confirmarCuota($conn, $idPago, 'MOSTRADOR-' . (int)$_SESSION['id_usuario'] . '-' . date('Ymd'), 'Mostrador');
if (!$r['ok']) { header("Location: $volver{$sep}error=" . urlencode($r['error'] ?? 'No se pudo registrar el pago.')); exit; }

auditarAdmin($conn, 'PAGO_MOSTRADOR', "Cuota $idPago de la póliza {$c['numero_poliza']} registrada como paga en mostrador");
header("Location: $volver{$sep}ok=" . (!empty($r['activada']) ? 'activada' : '1'));
exit;
?>
