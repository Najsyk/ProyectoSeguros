<?php
include("admin_helper.php");
requerirRol(['Administrador']);

$yo = (int)$_SESSION['id_usuario'];
$q = trim($_GET['q'] ?? '');
$mensaje = '';
$esError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id_usuario'] ?? 0);
    if ($id === $yo) {
        $mensaje = "No podés darte de baja a vos mismo."; $esError = true;
    } else {
        $up = $conn->prepare("UPDATE usuarios SET estado = 'Inactivo' WHERE id_usuario = ? AND rol = 'Administrador' AND estado = 'Activo'");
        $up->bind_param("i", $id);
        $up->execute();
        if ($up->affected_rows > 0) {
            auditarAdmin($conn, 'BAJA_ADMINISTRADOR', "Administrador $id dado de baja");
            $mensaje = "Administrador dado de baja. Ya no puede iniciar sesión.";
        } else {
            $mensaje = "No se pudo dar de baja al administrador."; $esError = true;
        }
    }
}

$sql = "SELECT u.id_usuario AS dni, u.nombre, u.apellido, u.mail FROM usuarios u WHERE u.rol = 'Administrador' AND u.estado = 'Activo' AND u.id_usuario <> ?";
$tipos = 'i'; $vals = [$yo];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $sql .= " AND (CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ?)";
    $tipos .= 'ssss';
    array_push($vals, $like, $like, $like, $like);
}
$sql .= " ORDER BY u.apellido, u.nombre LIMIT 100";
$st = $conn->prepare($sql);
$st->bind_param($tipos, ...$vals);
$st->execute();
$lista = $st->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Baja de administradores</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">BAJA ADMINISTRADORES</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:620px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>
    <form method="GET" action="baja_administrador.php" class="form-cliente" style="margin-bottom:16px;">
        <div class="form-group"><label>BUSCAR POR DNI O NOMBRE</label><input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456 o Pérez" autocomplete="off"></div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>
    <div class="perfil-titulo">ADMINISTRADORES ACTIVOS (<?= count($lista) ?>)</div>
    <p style="font-size:12px;text-align:center;">Tu propia cuenta no aparece: no podés darte de baja a vos mismo.</p>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay otros administradores para mostrar.</p><?php endif; ?>
    <?php foreach ($lista as $a): ?>
    <form method="POST" action="baja_administrador.php?q=<?= h(urlencode($q)) ?>" class="fila-lista"
          onsubmit="return confirm('¿Dar de baja a <?= h(addslashes($a['nombre'] . ' ' . $a['apellido'])) ?>? Ya no podrá iniciar sesión.');">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="id_usuario" value="<?= (int)$a['dni'] ?>">
        <div class="datos"><strong><?= h($a['apellido'] . ', ' . $a['nombre']) ?></strong><br><small>DNI <?= h($a['dni'] >= 1000000 ? $a['dni'] : '—') ?> · <?= h($a['mail']) ?></small></div>
        <button type="submit" style="margin:0;width:auto;padding:9px 14px;background:#ff4d4d;color:#fff;font-weight:bold;font-size:12px;">DAR DE BAJA</button>
    </form>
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
