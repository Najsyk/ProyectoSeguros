<?php
include("admin_helper.php");
requerirRol(['Empleado']);

$rango = $_GET['rango'] ?? 'prox30';
$r = consultaVencimientos($conn, $rango);
$rango = $r['rango'];
$lista = $r['filas'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pólizas por vencer</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">POR VENCER</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:660px !important; margin-top:40px;">
    <form method="GET" action="polizas_por_vencer.php" class="form-cliente">
        <div class="form-group">
            <label>VER</label>
            <select name="rango" onchange="this.form.submit()" style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;">
                <?php foreach (RANGOS_VENCIMIENTO as $k => $v): ?><option value="<?= h($k) ?>" <?= $k === $rango ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
            </select>
        </div>
    </form>

    <div class="form-action" style="margin:6px 0 4px;">
        <a class="btn-submit" style="text-decoration:none;text-align:center;font-size:12px;" href="informe.php?tipo=vencimientos&rango=<?= h(urlencode($rango)) ?>&formato=pdf">DESCARGAR PDF</a>
        <a class="btn-cancel" style="text-decoration:none;text-align:center;font-size:12px;line-height:26px;" href="informe.php?tipo=vencimientos&rango=<?= h(urlencode($rango)) ?>&formato=csv">DESCARGAR EXCEL</a>
    </div>

    <div class="perfil-titulo"><?= h(mb_strtoupper($r['etiqueta'])) ?> (<?= count($lista) ?>)</div>
    <?php if ($r['futuro']): ?><p style="font-size:12px;text-align:center;color:#1e5a8e;">Al llegar la fecha de vencimiento, la póliza se da de baja automáticamente.</p><?php endif; ?>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay pólizas en este período.</p><?php endif; ?>
    <?php foreach ($lista as $p): $dias = (int)$p['faltan']; $urgente = $r['futuro'] && $dias <= 7; ?>
    <div class="fila-lista" style="border-left-color:<?= !$r['futuro'] ? '#999' : ($urgente ? '#ff4d4d' : '#f39c12') ?>;">
        <div class="datos">
            <strong><?= h($p['numero_poliza']) ?></strong> · <?= h($p['tipo_poliza']) ?>
            <?php if ($dias >= 0): ?>
                <span class="etiqueta-estado <?= $urgente ? 'estado-malo' : 'estado-pendiente' ?>"><?= $dias === 0 ? 'VENCE HOY' : 'EN ' . $dias . ' DÍA' . ($dias === 1 ? '' : 'S') ?></span>
            <?php else: ?>
                <span class="etiqueta-estado" style="background:#999;">VENCIÓ HACE <?= abs($dias) ?> DÍA<?= abs($dias) === 1 ? '' : 'S' ?></span>
            <?php endif; ?>
            <?php if ($p['fecha_solicitud_baja']): ?><span class="etiqueta-estado estado-malo">BAJA SOLICITADA</span><?php endif; ?><br>
            <small>Vence el <?= h(date('d/m/Y', strtotime($p['fecha_vencimiento']))) ?> · <?= h($p['apellido'] . ', ' . $p['nombre']) ?> · DNI <?= h($p['dni']) ?><br>
            <?= h($p['mail']) ?><?= $p['celular'] ? ' · ' . h($p['celular']) : '' ?></small>
        </div>
        <a class="btn-fila" href="consultar_poliza.php?numero=<?= h(urlencode($p['numero_poliza'])) ?>">VER</a>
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
