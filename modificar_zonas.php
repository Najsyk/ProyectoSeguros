<?php
include("admin_helper.php");
requerirAdmin();

$mensaje = '';
$esError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $coefs = $_POST['coef'] ?? [];
    $ok = true;
    foreach ($coefs as $v) {
        if (!is_numeric($v) || (float)$v < 0.5 || (float)$v > 5) { $ok = false; break; }
    }
    if (!$ok) {
        $mensaje = "Los coeficientes deben estar entre 0.50 y 5.00.";
        $esError = true;
    } else {
        $conn->begin_transaction();
        try {
            $up = $conn->prepare("UPDATE zonas_riesgo SET coeficiente = ? WHERE id_zona = ?");
            foreach ($coefs as $id => $v) {
                $c = (float)$v; $i = (int)$id;
                $up->bind_param("di", $c, $i);
                $up->execute();
            }
            auditarAdmin($conn, 'MODIFICAR_ZONAS', "Se modificaron los coeficientes de localidad");
            $conn->commit();
            $mensaje = "Coeficientes guardados.";
        } catch (Throwable $e) {
            $conn->rollback();
            $mensaje = "No se pudieron guardar los cambios.";
            $esError = true;
        }
    }
}

$res = $conn->query("SELECT id_zona, jurisdiccion, partido, riesgo, coeficiente FROM zonas_riesgo ORDER BY jurisdiccion, coeficiente DESC, partido");
$zonas = [];
foreach ($res->fetch_all(MYSQLI_ASSOC) as $z) $zonas[$z['jurisdiccion']][] = $z;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Coeficientes por localidad</title>
<link rel="stylesheet" href="styles.css">
<style>
    .tabs { display:flex; gap:10px; justify-content:center; flex-wrap:wrap; margin:0 20px 10px; }
    .tabs a { padding:8px 18px; border-radius:14px; background:var(--azul-claro); color:#fff; text-decoration:none; font-weight:bold; }
    .tabs a.activa { background:var(--azul-oscuro); }
    .fila-prima .valor input { margin:0; padding:8px 4px; width:100%; border-radius:8px; background:#fff; color:#0a3d62; font-weight:700; text-align:center; box-sizing:border-box; }
    .fila-prima .etiqueta small { display:block; font-weight:400; opacity:.85; }
    .nota { max-width:900px; margin:0 auto 10px; padding:0 20px; color:#0d3f5c; text-align:center; font-size:14px; }
    .msg { max-width:600px; margin:10px auto; padding:10px; border-radius:10px; text-align:center; font-weight:bold; background:#dff5e1; color:#1b6e2d; }
    .msg.error { background:#ffe0e0; color:#a11; }
    .guardar { display:block; margin:10px auto 40px; padding:14px 40px; border:0; border-radius:14px; background:var(--azul-oscuro); color:#fff; font-size:18px; font-weight:bold; cursor:pointer; width:auto; }
    .columna-prima { background: rgba(255,255,255,0.25); backdrop-filter: blur(12px); box-shadow: 0 8px 32px rgba(0,0,0,0.15); }
</style>
</head>
<body>

<div class="header-top-n">
    <a href="administrador.php" class="btn-volver-n">VOLVER</a>
    <h1 class="page-title-n">Coeficientes por localidad</h1>
</div>

<div class="tabs">
    <a href="modificar_prima.php?tipo=auto">Auto</a>
    <a href="modificar_prima.php?tipo=moto">Moto</a>
    <a href="modificar_prima.php?tipo=bici">Bicicleta</a>
    <a href="modificar_prima.php?tipo=bienes">Bienes personales</a>
    <a href="modificar_zonas.php" class="activa">Localidades</a>
</div>

<p class="nota">El coeficiente multiplica la prima básica: 1.00 no cambia nada, 1.45 equivale a un recargo del 45%.</p>

<?php if ($mensaje): ?><div class="msg <?= $esError ? 'error' : '' ?>"><?= h($mensaje) ?></div><?php endif; ?>

<form method="POST" action="modificar_zonas.php">
<input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
<div class="grid-primas">
<?php foreach ($zonas as $jur => $lista): ?>
    <div class="columna-prima">
        <div class="titulo-col"><?= h($jur) ?></div>
        <?php foreach ($lista as $z): ?>
        <div class="fila-prima">
            <span class="etiqueta"><?= h($z['partido']) ?><small><?= h($z['riesgo']) ?></small></span>
            <span class="valor"><input type="number" name="coef[<?= (int)$z['id_zona'] ?>]" min="0.5" max="5" step="0.01" value="<?= h(number_format((float)$z['coeficiente'], 2, '.', '')) ?>"></span>
        </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
</div>
<button type="submit" class="guardar">GUARDAR</button>
</form>

</body>
</html>
