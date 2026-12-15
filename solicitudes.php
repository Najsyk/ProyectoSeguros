<?php
// Solicitudes de contacto enviadas por clientes (formulario de solicitud). El empleado las revisa y las marca como revisadas.
include("admin_helper.php");
requerirRol(['Empleado']);

$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id_solicitud'] ?? 0);
    $st = $conn->prepare("UPDATE solicitudes SET estado = 'Revisada', id_empleado_revision = ?, fecha_revision = NOW() WHERE id_solicitud = ? AND estado = 'Nueva'");
    $st->bind_param("ii", $_SESSION['id_usuario'], $id);
    $st->execute();
    if ($st->affected_rows > 0) {
        auditarAdmin($conn, 'SOLICITUD_REVISADA', "Solicitud de cliente $id marcada como revisada");
        $mensaje = "Solicitud marcada como revisada.";
    }
}

$ver = (($_GET['ver'] ?? '') === 'revisadas') ? 'Revisada' : 'Nueva';
$st = $conn->prepare("SELECT s.id_solicitud, s.tipo_seguro, s.medio_contacto, s.mensaje, s.fecha, s.fecha_revision,
                             u.id_usuario AS dni, u.nombre, u.apellido, u.mail, c.celular, c.localidad
                      FROM solicitudes s
                      JOIN usuarios u ON u.id_usuario = s.id_usuario
                      LEFT JOIN clientes c ON c.id_usuario = u.id_usuario
                      WHERE s.estado = ? ORDER BY s.fecha DESC LIMIT 200");
$st->bind_param("s", $ver);
$st->execute();
$lista = $st->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Solicitudes de clientes</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">SOLICITUDES</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:700px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="aviso-ok"><?= h($mensaje) ?></div><?php endif; ?>

    <div style="display:flex;gap:10px;justify-content:center;margin-bottom:15px;">
        <a class="<?= $ver === 'Nueva' ? 'btn-submit' : 'btn-cancel' ?>" style="flex:none;text-decoration:none;text-align:center;padding:8px 18px;height:auto;" href="solicitudes.php">POR REVISAR</a>
        <a class="<?= $ver === 'Revisada' ? 'btn-submit' : 'btn-cancel' ?>" style="flex:none;text-decoration:none;text-align:center;padding:8px 18px;height:auto;" href="solicitudes.php?ver=revisadas">REVISADAS</a>
    </div>

    <div class="perfil-titulo" style="margin-top:0;"><?= $ver === 'Nueva' ? 'SOLICITUDES POR REVISAR' : 'SOLICITUDES REVISADAS' ?> (<?= count($lista) ?>)</div>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay solicitudes.</p><?php endif; ?>

    <?php foreach ($lista as $s): ?>
    <div class="info-box" style="display:block;border-left-color:<?= $ver === 'Nueva' ? '#f39c12' : '#27ae60' ?>;margin-bottom:15px;">
        <p><strong><?= h($s['nombre'] . ' ' . $s['apellido']) ?></strong> (DNI <?= h($s['dni']) ?>) · <?= h(date('d/m/Y H:i', strtotime($s['fecha']))) ?></p>
        <p><strong>Consulta por:</strong> <?= h($s['tipo_seguro']) ?></p>
        <p><strong>Prefiere que lo contacten por:</strong> <?= h($s['medio_contacto']) ?> — <?= h($s['mail']) ?><?= $s['celular'] ? ' · ' . h($s['celular']) : '' ?></p>
        <p><strong>Localidad:</strong> <?= h($s['localidad'] ?: '—') ?></p>
        <p><strong>Mensaje:</strong><br><?= nl2br(h($s['mensaje'])) ?></p>
        <?php if ($ver === 'Nueva'): ?>
        <form method="POST" action="solicitudes.php" class="form-action" style="margin-top:10px;">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id_solicitud" value="<?= (int)$s['id_solicitud'] ?>">
            <button type="submit" class="btn-submit">MARCAR COMO REVISADA</button>
        </form>
        <?php else: ?>
        <p style="font-size:12px;">Revisada el <?= h(date('d/m/Y H:i', strtotime($s['fecha_revision']))) ?></p>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
