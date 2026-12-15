<?php
// Reintegros a clientes (por cambios de cobertura en pólizas de pago anual). El empleado marca cada devolución como realizada.
include("admin_helper.php");
requerirRol(['Empleado']);

$mensaje = '';
$esError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id_devolucion'] ?? 0);
    $st = $conn->prepare("SELECT d.monto, p.numero_poliza, c.id_usuario FROM devoluciones d
                          JOIN polizas p ON p.id_poliza = d.id_poliza JOIN clientes c ON c.id_cliente = p.id_cliente
                          WHERE d.id_devolucion = ? AND d.estado = 'Pendiente'");
    $st->bind_param("i", $id);
    $st->execute();
    $d = $st->get_result()->fetch_assoc();
    if (!$d) { $mensaje = "Ese reintegro ya fue realizado."; $esError = true; }
    else {
        $up = $conn->prepare("UPDATE devoluciones SET estado = 'Devuelta', id_empleado = ?, fecha_devolucion = NOW() WHERE id_devolucion = ? AND estado = 'Pendiente'");
        $up->bind_param("ii", $_SESSION['id_usuario'], $id);
        $up->execute();
        if ($up->affected_rows > 0) {
            auditarAdmin($conn, 'REINTEGRO', "Reintegro $id de " . dineroAR($d['monto']) . " (póliza {$d['numero_poliza']}) marcado como realizado");
            notificar($conn, (int)$d['id_usuario'], 'reintegro_realizado', "Realizamos tu reintegro de la póliza {$d['numero_poliza']}",
                      "Te devolvimos " . dineroAR($d['monto']) . " por el cambio de cobertura de tu póliza.", null);
            $mensaje = "Reintegro marcado como realizado. Se avisó al cliente.";
        }
    }
}

$pend = $conn->query("SELECT d.id_devolucion, d.monto, d.motivo, d.fecha, p.numero_poliza, u.id_usuario AS dni, u.nombre, u.apellido, u.mail, c.celular
                      FROM devoluciones d JOIN polizas p ON p.id_poliza = d.id_poliza JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                      WHERE d.estado = 'Pendiente' ORDER BY d.id_devolucion")->fetch_all(MYSQLI_ASSOC);
$hechas = $conn->query("SELECT d.monto, d.fecha_devolucion, p.numero_poliza, u.nombre, u.apellido
                        FROM devoluciones d JOIN polizas p ON p.id_poliza = d.id_poliza JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                        WHERE d.estado = 'Devuelta' ORDER BY d.fecha_devolucion DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reintegros</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">REINTEGROS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:700px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>

    <div class="perfil-titulo" style="margin-top:0;">REINTEGROS POR REALIZAR (<?= count($pend) ?>)</div>
    <?php if (!$pend): ?><p style="text-align:center;font-weight:bold;">No hay reintegros pendientes.</p><?php endif; ?>
    <?php foreach ($pend as $d): ?>
    <div class="info-box" style="display:block;border-left-color:#f39c12;margin-bottom:15px;">
        <p><strong><?= h($d['numero_poliza']) ?></strong> · <?= h(dineroAR($d['monto'])) ?> · <?= h(date('d/m/Y', strtotime($d['fecha']))) ?></p>
        <p><strong>Cliente:</strong> <?= h($d['nombre'] . ' ' . $d['apellido']) ?> (DNI <?= h($d['dni']) ?>) · <?= h($d['mail']) ?><?= $d['celular'] ? ' · ' . h($d['celular']) : '' ?></p>
        <p><?= h($d['motivo']) ?></p>
        <form method="POST" action="devoluciones.php" class="form-action" style="margin-top:10px;" onsubmit="return confirm('¿Confirmás que el reintegro ya se realizó?');">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id_devolucion" value="<?= (int)$d['id_devolucion'] ?>">
            <button type="submit" class="btn-submit">MARCAR COMO DEVUELTO</button>
        </form>
    </div>
    <?php endforeach; ?>

    <?php if ($hechas): ?>
    <div class="perfil-titulo">ÚLTIMOS REINTEGROS REALIZADOS</div>
    <?php foreach ($hechas as $d): ?>
    <div class="fila-lista compacta" style="border-left-color:#27ae60;">
        <div class="datos"><strong><?= h($d['numero_poliza']) ?></strong> · <?= h($d['apellido'] . ', ' . $d['nombre']) ?><br>
            <small><?= h(dineroAR($d['monto'])) ?> · devuelto el <?= h(date('d/m/Y H:i', strtotime($d['fecha_devolucion']))) ?></small></div>
    </div>
    <?php endforeach; endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
