<?php
include("admin_helper.php");
requerirRol(['Administrador']);

$mensaje = '';
$esError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id_empleado'] ?? 0);
    $up = $conn->prepare("UPDATE usuarios u JOIN empleados e ON e.id_usuario = u.id_usuario
                          SET u.estado = 'Inactivo'
                          WHERE e.id_empleado = ? AND u.rol = 'Empleado' AND u.estado = 'Activo'");
    $up->bind_param("i", $id);
    $up->execute();
    if ($up->affected_rows > 0) {
        auditarAdmin($conn, 'BAJA_EMPLEADO', "Empleado id $id dado de baja");
        $mensaje = "Empleado dado de baja. Ya no puede iniciar sesión.";
    } else {
        $mensaje = "No se pudo dar de baja al empleado."; $esError = true;
    }
}

// Lista de empleados activos, con búsqueda por DNI, nombre o legajo
$q = trim($_GET['q'] ?? '');
$sql = "SELECT e.id_empleado, e.legajo, u.id_usuario AS dni, u.nombre, u.apellido, u.mail
        FROM empleados e JOIN usuarios u ON u.id_usuario = e.id_usuario
        WHERE u.estado = 'Activo' AND u.rol = 'Empleado'";
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $sql .= " AND (CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ? OR e.legajo LIKE ?)";
}
$sql .= " ORDER BY u.apellido, u.nombre LIMIT 100";
$st = $conn->prepare($sql);
if ($q !== '') $st->bind_param("sssss", $like, $like, $like, $like, $like);
$st->execute();
$empleados = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$avisoCuenta = '';
if (!$empleados && preg_match('/^[0-9]{7,8}$/', $q)) {
    $n = (int)$q;
    $st = $conn->prepare("SELECT nombre, apellido, estado FROM usuarios WHERE id_usuario = ? AND rol = 'Empleado'");
    $st->bind_param("i", $n);
    $st->execute();
    if (($f = $st->get_result()->fetch_assoc()) && $f['estado'] !== 'Activo') $avisoCuenta = "La cuenta de {$f['nombre']} {$f['apellido']} (DNI $q) ya no está activa.";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Baja de empleados</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">BAJA EMPLEADOS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:800px !important; margin-top:40px;">
    <?php if ($mensaje): ?>
    <p style="padding:10px;border-radius:10px;text-align:center;font-weight:bold;background:<?= $esError ? '#ffe0e0' : '#dff5e1' ?>;color:<?= $esError ? '#a11' : '#1b6e2d' ?>;"><?= h($mensaje) ?></p>
    <?php endif; ?>

    <?php if ($avisoCuenta): ?><div class="aviso-faltantes"><?= h($avisoCuenta) ?></div><?php endif; ?>

    <form method="GET" action="baja_empleado.php" class="form-cliente" style="margin-bottom:18px;">
        <div class="form-group">
            <label>BUSCAR POR DNI, NOMBRE O LEGAJO</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456 o LEG-0001" autocomplete="off">
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

    <?php if (!$empleados): ?><p style="text-align:center;font-weight:bold;">No hay empleados para mostrar.</p><?php endif; ?>

    <div style="display:flex;flex-direction:column;gap:12px;">
    <?php foreach ($empleados as $e): ?>
        <form method="POST" action="baja_empleado.php" style="background:#4facfe;padding:14px;border-radius:12px;display:flex;gap:15px;align-items:center;"
              onsubmit="return confirm('¿Dar de baja a <?= h(addslashes($e['nombre'] . ' ' . $e['apellido'])) ?>? Ya no podrá iniciar sesión.');">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="id_empleado" value="<?= (int)$e['id_empleado'] ?>">
            <div style="flex:2;background:#fff;border-radius:10px;padding:10px;text-align:center;font-weight:bold;color:#333;"><?= h($e['nombre'] . ' ' . $e['apellido']) ?><br><small style="font-weight:400;"><?= h($e['mail']) ?></small></div>
            <div style="flex:1;background:#fff;border-radius:10px;padding:10px;text-align:center;font-weight:bold;color:#333;"><?= h($e['legajo']) ?><br><small style="font-weight:400;">DNI <?= h($e['dni'] >= 1000000 ? $e['dni'] : '—') ?></small></div>
            <button type="submit" style="margin:0;width:auto;padding:12px 18px;background:#ff4d4d;color:#fff;font-weight:bold;">DAR DE BAJA</button>
        </form>
    <?php endforeach; ?>
    </div>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
