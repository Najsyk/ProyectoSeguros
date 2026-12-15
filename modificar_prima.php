<?php
include("admin_helper.php");
requerirAdmin();

$tipos = ['auto' => 'Auto', 'moto' => 'Moto', 'bici' => 'Bicicleta', 'bienes' => 'Bienes personales'];
$clave = $_GET['tipo'] ?? 'auto';
if (!isset($tipos[$clave])) $clave = 'auto';
$tipo = $tipos[$clave];
$mensaje = '';
$esError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $errores = [];
    $pcts = $_POST['pct'] ?? [];
    $base = $_POST['tasa_mensual'] ?? '';
    if (!is_numeric($base) || (float)$base < 0 || (float)$base > 20) $errores[] = "La tasa mensual debe estar entre 0 y 20 (%).";
    foreach ($pcts as $v) {
        if (!is_numeric($v) || (float)$v < 0) {
            $errores[] = "Los porcentajes no pueden ser negativos.";
            break;
        }
    }
    if (!$errores) {
        $conn->begin_transaction();
        try {
            $up = $conn->prepare("UPDATE primas_config SET porcentaje = ? WHERE id_prima = ? AND tipo_poliza = ?");
            foreach ($pcts as $id => $v) {
                $p = (float)$v; $i = (int)$id;
                $up->bind_param("dis", $p, $i, $tipo);
                $up->execute();
            }
            $b = (float)$base;
            $ub = $conn->prepare("INSERT INTO primas_base (tipo_poliza, tasa_mensual) VALUES (?, ?) ON DUPLICATE KEY UPDATE tasa_mensual = VALUES(tasa_mensual)");
            $ub->bind_param("sd", $tipo, $b);
            $ub->execute();
            auditarAdmin($conn, 'MODIFICAR_PRIMAS', "Se modificaron las primas de $tipo");
            $conn->commit();
            $mensaje = "Cambios guardados.";
        } catch (Throwable $e) {
            $conn->rollback();
            $errores[] = "No se pudieron guardar los cambios.";
        }
    }
    if ($errores) { $mensaje = implode(' ', $errores); $esError = true; }
}

$stmt = $conn->prepare("SELECT id_prima, grupo, concepto, porcentaje FROM primas_config WHERE tipo_poliza = ? ORDER BY id_prima");
$stmt->bind_param("s", $tipo);
$stmt->execute();
$grupos = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $f) $grupos[$f['grupo']][] = $f;

$stmt = $conn->prepare("SELECT tasa_mensual FROM primas_base WHERE tipo_poliza = ?");
$stmt->bind_param("s", $tipo);
$stmt->execute();
$montoBase = (float)($stmt->get_result()->fetch_assoc()['tasa_mensual'] ?? 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Modificar prima - <?= h($tipo) ?></title>
<link rel="stylesheet" href="styles.css">
<style>
    .tabs { display:flex; gap:10px; justify-content:center; flex-wrap:wrap; margin:0 20px 10px; }
    .tabs a { padding:8px 18px; border-radius:14px; background:var(--azul-claro); color:#fff; text-decoration:none; font-weight:bold; }
    .tabs a.activa { background:var(--azul-oscuro); }
    .fila-prima .valor input { margin:0; padding:8px 4px; width:100%; border-radius:8px; background:#fff; color:#0a3d62; font-weight:700; text-align:center; box-sizing:border-box; }
    .nota { max-width:900px; margin:0 auto 10px; padding:0 20px; color:#0d3f5c; text-align:center; font-size:14px; }
    .msg { max-width:600px; margin:10px auto; padding:10px; border-radius:10px; text-align:center; font-weight:bold; background:#dff5e1; color:#1b6e2d; }
    .msg.error { background:#ffe0e0; color:#a11; }
    .guardar { display:block; margin:10px auto 40px; padding:14px 40px; border:0; border-radius:14px; background:var(--azul-oscuro); color:#fff; font-size:18px; font-weight:bold; cursor:pointer; width:auto; }
    .columna-prima a.link { display:block; text-align:center; color:#1e5a8e; font-weight:bold; margin-top:6px; }
    .columna-prima { background: rgba(255,255,255,0.25); backdrop-filter: blur(12px); box-shadow: 0 8px 32px rgba(0,0,0,0.15); }
</style>
</head>
<body>

<div class="header-top-n">
    <a href="administrador.php" class="btn-volver-n">VOLVER</a>
    <h1 class="page-title-n">Modificar prima - <?= h($tipo) ?></h1>
</div>

<div class="tabs">
<?php foreach ($tipos as $k => $nombre): ?>
    <a href="?tipo=<?= h($k) ?>" class="<?= $k === $clave ? 'activa' : '' ?>"><?= h($nombre) ?></a>
<?php endforeach; ?>
    <a href="modificar_zonas.php">Localidades</a>
</div>

<p class="nota">Prima mensual = valor del bien × tasa mensual × (1 + recargos − descuentos). El recargo por localidad sale del coeficiente de cada zona. "Pago anual" es el descuento por pagar los 12 meses juntos.</p>

<?php if ($mensaje): ?><div class="msg <?= $esError ? 'error' : '' ?>"><?= h($mensaje) ?></div><?php endif; ?>

<form method="POST" action="?tipo=<?= h($clave) ?>">
<input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
<div class="grid-primas">

    <div class="columna-prima">
        <div class="titulo-col">Tasa mensual (% del valor)</div>
        <div class="fila-prima">
            <span class="etiqueta">Tasa</span>
            <span class="valor"><input type="number" name="tasa_mensual" min="0" max="20" step="0.001" value="<?= h(number_format($montoBase, 3, '.', '')) ?>"></span>
        </div>
        <a class="link" href="modificar_zonas.php">Editar coeficientes por localidad ▸</a>
    </div>

<?php if (!$grupos): ?>
    <div class="columna-prima"><div class="titulo-col">Sin porcentajes</div>
        <div class="fila-prima"><span class="etiqueta">Este tipo solo usa la tasa mensual y el coeficiente de localidad.</span></div>
    </div>
<?php endif; ?>

<?php foreach ($grupos as $grupo => $filas): ?>
    <div class="columna-prima">
        <div class="titulo-col"><?= h($grupo) ?><?= $grupo === 'Descuentos' ? ' (restan)' : '' ?></div>
        <?php foreach ($filas as $f): ?>
        <div class="fila-prima">
            <span class="etiqueta"><?= h($f['concepto']) ?><?= $f['concepto'] === 'Historial siniestros' ? ' (por siniestro)' : ($f['concepto'] === 'Pago anual' ? ' (pagando el año completo)' : '') ?></span>
            <span class="valor"><input type="number" name="pct[<?= (int)$f['id_prima'] ?>]" min="0" step="0.01" value="<?= h(number_format((float)$f['porcentaje'], 2, '.', '')) ?>" title="Porcentaje (%)"></span>
        </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

</div>
<button type="submit" class="guardar">GUARDAR</button>
</form>

</body>
</html>
