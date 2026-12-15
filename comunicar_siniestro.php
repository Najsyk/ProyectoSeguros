<?php
include("admin_helper.php");
requerirRol(['Cliente']);

$st = $conn->prepare("SELECT id_cliente FROM clientes WHERE id_usuario = ?");
$st->bind_param("i", $_SESSION['id_usuario']);
$st->execute();
$idCliente = (int)($st->get_result()->fetch_assoc()['id_cliente'] ?? 0);

$mensaje = '';
$esError = false;

// Pólizas sobre las que se puede comunicar un siniestro
$st = $conn->prepare("SELECT id_poliza, numero_poliza, tipo_poliza, fecha_inicio FROM polizas WHERE id_cliente = ? AND estado = 'Activa' ORDER BY id_poliza DESC");
$st->bind_param("i", $idCliente);
$st->execute();
$activas = $st->get_result()->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $numero = trim($_POST['numero'] ?? '');
    $fecha  = trim($_POST['fecha'] ?? '');
    $desc   = trim($_POST['descripcion'] ?? '');

    $poliza = null;
    foreach ($activas as $p) if ($p['numero_poliza'] === $numero) $poliza = $p;

    $f = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$poliza) {
        $mensaje = "Elegí una de tus pólizas activas."; $esError = true;
    } elseif (!$f || $f->format('Y-m-d') !== $fecha) {
        $mensaje = "Indicá la fecha en que ocurrió."; $esError = true;
    } elseif (mb_strlen($desc) > 2000) {
        $mensaje = "La descripción es demasiado larga."; $esError = true;
    } else {
        try {
            // Las reglas (fecha, póliza activa, descripción mínima) las valida el procedimiento almacenado
            $q = $conn->prepare("CALL sp_registrar_siniestro(?, ?, ?)");
            $q->bind_param("iss", $poliza['id_poliza'], $fecha, $desc);
            $q->execute();
            $q->close();
            auditarAdmin($conn, 'SINIESTRO', "Siniestro comunicado sobre la póliza $numero");
            $mensaje = "Recibimos tu comunicación del siniestro. Un empleado la va a revisar.";
            $_POST = [];
        } catch (mysqli_sql_exception $e) {
            $mensaje = $e->getMessage(); $esError = true;
        }
    }
}

// Siniestros ya comunicados por el cliente
$st = $conn->prepare("SELECT s.fecha_siniestro, s.fecha_denuncia, s.estado, s.descripcion, p.numero_poliza
                      FROM siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza
                      WHERE p.id_cliente = ? ORDER BY s.id_siniestro DESC");
$st->bind_param("i", $idCliente);
$st->execute();
$historial = $st->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Comunicar siniestro</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="consultar_polizas.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">COMUNICAR SINIESTRO</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="consultar_polizas.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:560px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>

<?php if (!$activas): ?>
    <p style="text-align:center;font-weight:bold;">Necesitás una póliza activa para comunicar un siniestro.</p>
<?php else: ?>
    <form method="POST" action="comunicar_siniestro.php" class="form-cliente">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <div class="form-group">
            <label>PÓLIZA</label>
            <select name="numero" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;">
                <option value="">Seleccione una póliza...</option>
                <?php foreach ($activas as $p): ?>
                <option value="<?= h($p['numero_poliza']) ?>" <?= ($_POST['numero'] ?? '') === $p['numero_poliza'] ? 'selected' : '' ?>><?= h($p['numero_poliza'] . ' · ' . $p['tipo_poliza']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>FECHA EN QUE OCURRIÓ</label>
            <input type="date" name="fecha" max="<?= date('Y-m-d') ?>" value="<?= h($_POST['fecha'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label>¿QUÉ PASÓ?</label>
            <textarea name="descripcion" rows="5" minlength="10" maxlength="2000" required
                      style="width:100%;box-sizing:border-box;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-family:inherit;"
                      placeholder="Contanos lo ocurrido: lugar, daños, si hubo terceros..."><?= h($_POST['descripcion'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="btn-submit">COMUNICAR SINIESTRO</button>
    </form>
<?php endif; ?>

<?php if ($historial): ?>
    <div class="perfil-titulo">MIS SINIESTROS COMUNICADOS</div>
    <?php foreach ($historial as $s): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;margin-bottom:10px;">
        <p><strong><?= h($s['numero_poliza']) ?></strong> · ocurrió el <?= h(date('d/m/Y', strtotime($s['fecha_siniestro']))) ?> · <strong><?= h($s['estado']) ?></strong></p>
        <p><?= h($s['descripcion']) ?></p>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
