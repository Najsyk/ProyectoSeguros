<?php
// Pantalla de información de coberturas: beneficios, alcances y diferencias, para comparar antes de contratar.
include("admin_helper.php");
require_once __DIR__ . "/coberturas_helper.php";
requerirRol(['Cliente', 'Empleado']);

$tipos = ['Auto' => 'poliza_auto.php', 'Moto' => 'poliza_moto.php', 'Bicicleta' => 'poliza_bicicleta.php', 'Bienes personales' => 'poliza_bienes.php'];
$tipo = $_GET['tipo'] ?? 'Auto';
if (!isset($tipos[$tipo])) $tipo = 'Auto';
$esCliente = ($_SESSION['rol'] === 'Cliente');
$volver = $esCliente ? 'usuario_sin_poliza.php' : 'alta_poliza.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Coberturas</title>
<link rel="stylesheet" href="styles.css">
<style>
    .tabs { display:flex; gap:10px; justify-content:center; margin-bottom:14px; flex-wrap:wrap; }
    .tabs a { padding:8px 22px; border-radius:14px; background:#4facfe; color:#fff; text-decoration:none; font-weight:bold; }
    .tabs a.activa { background:#1e5a8e; }
</style>
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="<?= h($volver) ?>" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">COBERTURAS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="inicio.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container sin-zoom" style="max-width:900px !important; margin-top:30px;">
    <div class="tabs">
        <?php foreach ($tipos as $t => $pagina): ?><a href="?tipo=<?= h(urlencode($t)) ?>" class="<?= $t === $tipo ? 'activa' : '' ?>"><?= h(mb_strtoupper($t)) ?></a><?php endforeach; ?>
    </div>
    <div class="tarjeta" style="margin-top:0;">
        <h3>Coberturas para <?= h(mb_strtolower($tipo)) ?></h3>
        <?= coberturasContenido($conn, $tipo) ?>
    </div>
    <?php if ($esCliente): ?>
    <div class="form-action"><a class="btn-submit" style="text-decoration:none;text-align:center;line-height:26px;" href="<?= h($tipos[$tipo]) ?>">CONSULTAR PÓLIZA DE <?= h(mb_strtoupper($tipo)) ?></a></div>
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
