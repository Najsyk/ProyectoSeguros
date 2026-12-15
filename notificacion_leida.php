<?php
// El cliente marca una alerta como leída (deja de mostrarse en su panel)
include("admin_helper.php");
requerirRol(['Cliente']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id'] ?? 0);
    $st = $conn->prepare("UPDATE notificaciones SET leida = 1 WHERE id_notificacion = ? AND id_usuario = ?");
    $st->bind_param("ii", $id, $_SESSION['id_usuario']);
    $st->execute();
}
// Vuelve al panel que corresponde: con pólizas vigentes o sin ellas
$q = $conn->prepare("SELECT COUNT(*) FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE c.id_usuario = ? AND p.estado <> 'Cancelada'");
$q->bind_param("i", $_SESSION['id_usuario']);
$q->execute();
header("Location: " . ((int)$q->get_result()->fetch_row()[0] > 0 ? "consultar_polizas.php" : "usuario_sin_poliza.php"));
exit;
?>
