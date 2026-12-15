<?php
include("admin_helper.php");
requerirRol(['Administrador']);

// Registro de los informes pedidos, filtrable por día, mes, año o rango
[$desde, $hasta, $etiqueta] = rangoPeriodo($_GET);
$sql = "SELECT r.fecha_generacion, r.tipo_reporte, r.formato, r.detalle, u.nombre, u.apellido
        FROM reportes r LEFT JOIN usuarios u ON u.id_usuario = r.id_usuario WHERE 1 = 1";
$tipos = ''; $vals = [];
if ($desde) { $sql .= " AND DATE(r.fecha_generacion) >= ?"; $tipos .= 's'; $vals[] = $desde; }
if ($hasta) { $sql .= " AND DATE(r.fecha_generacion) <= ?"; $tipos .= 's'; $vals[] = $hasta; }
$sql .= " ORDER BY r.fecha_generacion DESC, r.id_reporte DESC LIMIT 200";
$st = $conn->prepare($sql);
if ($tipos !== '') $st->bind_param($tipos, ...$vals);
$st->execute();
$lista = $st->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registro de informes</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="pedir_informe.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">REGISTRO DE INFORMES</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:660px !important; margin-top:40px;">
    <form method="GET" action="registro_informes.php" class="form-cliente">
        <?php filtroPeriodo($_GET); ?>
        <button type="submit" class="btn-submit">FILTRAR</button>
    </form>

    <div class="perfil-titulo">INFORMES PEDIDOS — <?= h(mb_strtoupper($etiqueta)) ?> (<?= count($lista) ?>)</div>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay informes en ese período.</p><?php endif; ?>
    <?php foreach ($lista as $r): ?>
    <div class="fila-lista compacta">
        <div class="datos">
            <strong><?= h($r['tipo_reporte']) ?></strong> · <?= h($r['formato']) ?><br>
            <small><?= h(date('d/m/Y H:i', strtotime($r['fecha_generacion']))) ?> · <?= h(trim(($r['nombre'] ?? '') . ' ' . ($r['apellido'] ?? '')) ?: 'usuario desconocido') ?><?= $r['detalle'] ? ' · ' . h($r['detalle']) : '' ?></small>
        </div>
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
