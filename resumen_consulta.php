<?php
// Resumen de una consulta de póliza (cliente): datos recopilados, prima mensual y prima anual en renglones separados para compararlas,
// descarga del resumen en PDF y botón para contratar. La póliza recién se crea al contratar (contratar_poliza.php).
include("admin_helper.php");
include_once __DIR__ . "/polizas_helper.php";
require_once __DIR__ . "/pdf_simple.php";
requerirRol(['Cliente']);

$consulta = $_SESSION['consulta'] ?? null;
if (!$consulta) { header("Location: usuario_sin_poliza.php"); exit; }
$tipo = $consulta['tipo'];
$d = $consulta['d'];
$idCliente = requerirCliente($conn);

$st = $conn->prepare("SELECT c.localidad, c.fecha_nacimiento, c.cantidad_siniestros, u.nombre, u.apellido, u.id_usuario AS dni
                      FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE c.id_cliente = ?");
$st->bind_param("i", $idCliente);
$st->execute();
$cli = $st->get_result()->fetch_assoc();

$r = cotizarPrima($conn, [
    'tipo' => $tipo, 'valor' => (float)$d['valor'], 'cobertura' => $d['cobertura'] ?? '',
    'localidad' => $cli['localidad'], 'fecha_nacimiento' => $cli['fecha_nacimiento'], 'siniestros' => (int)$cli['cantidad_siniestros'],
    'uso' => $d['uso'] ?? '', 'combustible' => $d['combustible'] ?? '',
]);

$lineas = lineasResumen($tipo, $d);
$fechaConsulta = date('d/m/Y H:i', (int)$consulta['ts']);

// ---------- Descarga en PDF ----------
if ($r['ok'] && isset($_GET['pdf'])) {
    $mensual = (float)$r['prima_final'];
    $anual = (float)$r['prima_anual'];
    $filas = [];
    foreach ($lineas as $k => $v) if ($v !== '' && $v !== null) $filas[] = [$k, (string)$v];

    $pdf = new PdfSimple("Resumen de consulta de póliza");
    $pdf->linea("Resumen de consulta de póliza - $tipo", true, 16);
    $pdf->linea("Consulta del $fechaConsulta - " . $cli['nombre'] . " " . $cli['apellido'] . " (DNI " . $cli['dni'] . ")", false, 9);
    $pdf->espacio(10);
    $pdf->linea("Datos de la consulta", true, 11);
    $pdf->tabla(['Dato', 'Valor'], $filas, [40, 60]);
    $pdf->espacio(12);
    $pdf->linea("Prima", true, 11);
    $pdf->tabla(['Concepto', 'Valor', 'Detalle'], [
        ['Prima mensual', dineroAR($mensual), '12 cuotas mensuales'],
        ['Prima anual', dineroAR($anual), 'Un solo pago por el año completo (' . number_format((float)$r['descuento_anual'], 2, ',', '.') . '% de descuento)'],
        ['Ahorro pagando el año', dineroAR($mensual * 12 - $anual), 'Frente a pagar los 12 meses'],
    ], [22, 18, 70]);
    $pdf->espacio(12);
    $pdf->linea("Cómo se calculó", true, 11);
    $det = [['Prima básica', dineroAR($r['prima_base'])]];
    foreach ($r['recargos'] as $x) $det[] = ['+ ' . number_format((float)$x['pct'], 2, ',', '.') . '% ' . $x['concepto'], ''];
    foreach ($r['descuentos'] as $x) $det[] = ['- ' . number_format((float)$x['pct'], 2, ',', '.') . '% ' . $x['concepto'], ''];
    $pdf->tabla(['Concepto', 'Monto'], $det, [60, 20]);
    $pdf->espacio(12);
    $pdf->linea("Es una estimación. El valor final se confirma cuando un empleado aprueba la solicitud; la póliza se activa con el primer pago.", false, 9);

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="resumen_consulta_' . strtolower(str_replace(' ', '_', $tipo)) . '_' . date('Y-m-d') . '.pdf"');
    echo $pdf->salida();
    exit;
}

// Valor de referencia del vehículo (con fuente y fecha) para mostrarlo como en «Consultar vehículo»
$esVeh = in_array($tipo, ['Auto', 'Moto'], true);
$ref = $esVeh ? referenciaVehiculo($conn, $tipo, (string)$d['marca'], (string)$d['modelo'], (int)$d['anio']) : null;
$omitir = ['Valor del vehículo (según el sistema)', 'Precio de referencia del modelo', 'Valor declarado', 'Suma asegurada'];   // estos valores van en su propia tarjeta
$paginas = ['Auto' => 'poliza_auto.php', 'Moto' => 'poliza_moto.php', 'Bicicleta' => 'poliza_bicicleta.php', 'Bienes personales' => 'poliza_bienes.php'];
$urlEditar = $paginas[$tipo] . '?editar=1';
$paso2 = ($_GET['paso'] ?? '') === 'contratar';   // paso 2: datos que faltan + forma de pago
$pideChasis = in_array($tipo, ['Auto', 'Moto'], true);
$pideBici = $tipo === 'Bicicleta';   // serie, factura y observaciones se piden recién al contratar
$pideBien = $tipo === 'Bienes personales';   // serie, factura e imágenes se piden recién al contratar
$aclaracion = 'Valor de referencia para cotizar. No es una tasación oficial ni el precio que acepte la aseguradora: se confirma al aprobar la póliza.';
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Resumen de la consulta</title>
<link rel="stylesheet" href="styles.css">
<style>
    .precio { display:flex; justify-content:space-between; align-items:center; gap:12px; background:#fff; border-radius:12px; padding:14px 16px; margin-bottom:10px; border-left:5px solid #4facfe; cursor:pointer; }
    .precio.sel { border-left-color:#27ae60; box-shadow:0 0 0 2px #27ae60 inset; }
    .precio .monto { font-size:20px; font-weight:bold; color:#1e5a8e; white-space:nowrap; }
    .precio small { display:block; color:#555; }
    .precio input { margin-right:10px; width:auto; }
</style>
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="usuario_sin_poliza.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">RESUMEN</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="consultar_polizas.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container sin-zoom" style="max-width:560px !important; margin-top:40px;">

    <!-- Datos de la póliza -->
    <div class="tarjeta" style="margin-top:0;">
        <h3>Tu consulta: póliza de <?= h(mb_strtolower($tipo)) ?></h3>
        <table>
            <tr><td>Titular</td><td><?= h($cli['nombre'] . ' ' . $cli['apellido']) ?> (DNI <?= h($cli['dni']) ?>)</td></tr>
            <?php foreach ($lineas as $k => $v): if ($v === '' || $v === null || in_array($k, $omitir, true)) continue; ?>
            <tr><td><?= h($k) ?></td><td><?= h($v) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>

<?php if (!$r['ok']): ?>
    <div class="aviso-error" style="margin-top:14px;">No pudimos calcular la prima: <?= h($r['motivo']) ?>. Consultá con un asesor por el chat.</div>
    <form method="POST" action="contratar_poliza.php" class="form-action">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="<?= h($urlEditar) ?>">EDITAR DATOS</a>
        <button type="submit" name="accion" value="cancelar" class="btn-cancel">CERRAR CONSULTA</button>
    </form>
<?php else: $mensual = (float)$r['prima_final']; $anual = (float)$r['prima_anual']; $ahorro = $mensual * 12 - $anual; ?>

    <!-- Valor del vehículo o del bien -->
    <?php if ($esVeh): $dc = ($ref && $ref['ok']) ? $ref['detalle'] : []; ?>
    <div class="tarjeta">
        <h3>Valor del vehículo</h3>
        <div class="monto-grande"><?= h(dineroAR($d['valor'])) ?></div>
        <?php if ($ref && $ref['ok']): ?>
        <div class="chica">Fuente: <?= h($ref['fuente']) ?><?= $ref['fecha_dato'] ? ' · valor actualizado el ' . h(date('d/m/Y', strtotime($ref['fecha_dato']))) : '' ?> · consultado el <?= h(date('d/m/Y H:i', strtotime($ref['fecha_consulta']))) ?></div>
        <?php if (($dc['origen'] ?? '') === 'catalogo'): ?>
        <table style="margin-top:6px;">
            <tr><td>Valor 0 km del modelo</td><td><?= h(dineroAR($dc['valor_0km'])) ?></td></tr>
            <tr><td>Antigüedad</td><td><?= (int)$dc['anios'] ?> año(s)</td></tr>
            <tr><td>Valor resultante</td><td><?= h(number_format((float)$dc['factor'] * 100, 2, ',', '.')) ?>% del 0 km</td></tr>
        </table>
        <?php endif; ?>
        <?php foreach ($ref['avisos'] as $av): ?><div class="aviso-amarillo"><?= h($av) ?></div><?php endforeach; ?>
        <?php else: ?>
        <div class="chica">Fuente: valor del sistema (marca, modelo y año).</div>
        <?php endif; ?>
        <div class="aviso-amarillo"><?= h($aclaracion) ?></div>
    </div>
    <?php elseif ($tipo === 'Bicicleta'): ?>
    <div class="tarjeta">
        <h3>Valor de la bicicleta</h3>
        <div class="monto-grande"><?= h(dineroAR($d['valor'])) ?></div>
        <div class="chica">Valor declarado por vos.</div>
        <?php if (!empty($d['precio_referencia'])): ?>
        <table style="margin-top:6px;"><tr><td>Precio de referencia del modelo</td><td><?= h(dineroAR($d['precio_referencia'])) ?><?= !empty($d['fecha_precio']) ? ' <small>(actualizado el ' . h(date('d/m/Y', strtotime($d['fecha_precio']))) . ')</small>' : '' ?></td></tr></table>
        <div class="aviso-amarillo">El precio de referencia es orientativo (catálogo de bicicletas): no es una tasación. El valor se confirma al aprobar la póliza.</div>
        <?php else: ?>
        <div class="aviso-amarillo">Este modelo no tiene precio de referencia: un empleado va a revisar el valor declarado y la factura antes de aprobar.</div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="tarjeta">
        <h3>Suma asegurada</h3>
        <?php if (empty($d['id_modelo']) || empty($d['precio_referencia']) || abs((float)$d['valor'] - (float)$d['precio_referencia']) >= 0.01): ?>
        <div class="aviso-rojo" style="margin-bottom:8px;"><strong>Cotización personalizada.</strong> <?= empty($d['id_modelo']) ? 'Tu bien no figura en nuestro catálogo' : 'Modificaste el valor de referencia' ?>: la cotización queda sujeta a la aprobación de un empleado, que revisa los datos y la factura. Hasta que la apruebe no vas a poder pagar.</div>
        <?php endif; ?>
        <div class="monto-grande"><?= h(dineroAR($d['valor'])) ?></div>
        <div class="chica">Valor declarado por vos.</div>
        <?php if (!empty($d['precio_referencia'])): $difB = (float)$d['precio_referencia'] > 0 ? ((float)$d['valor'] - (float)$d['precio_referencia']) / (float)$d['precio_referencia'] * 100 : 0; ?>
        <table style="margin-top:6px;">
            <tr><td>Precio de referencia del modelo</td><td><?= h(dineroAR($d['precio_referencia'])) ?><?= !empty($d['fecha_precio']) ? ' <small>(actualizado el ' . h(date('d/m/Y', strtotime($d['fecha_precio']))) . ')</small>' : '' ?></td></tr>
            <tr><td>Tu suma frente a la referencia</td><td><?= h(($difB >= 0 ? '+' : '') . number_format($difB, 1, ',', '.')) ?>%</td></tr>
        </table>
        <div class="aviso-amarillo">El precio de referencia es orientativo (catálogo de bienes): no es una tasación.</div>
        <?php else: ?>
        <div class="aviso-amarillo">Este modelo no tiene precio de referencia: un empleado va a revisar la suma declarada y la factura antes de aprobar.</div>
        <?php endif; ?>
        <div class="aviso-amarillo">Se confirma al aprobar la póliza, con la factura o tasación adjunta.</div>
    </div>
    <?php endif; ?>

    <!-- Cuota estimada -->
    <div class="tarjeta">
        <h3>Cuota mensual estimada</h3>
        <div class="monto-grande"><?= h(dineroAR($mensual)) ?></div>
        <div class="chica">12 cuotas mensuales. Pagando todo el año: <?= h(dineroAR($anual)) ?> (<?= h(number_format((float)$r['descuento_anual'], 2, ',', '.')) ?>% de descuento<?= $ahorro > 0 ? ' · ahorrás ' . h(dineroAR($ahorro)) : '' ?>).</div>
        <details>
            <summary>¿Cómo se calculó?</summary>
            <p>Prima básica mensual <?= h(dineroAR($r['prima_base'])) ?>
                <?php foreach ($r['recargos'] as $x): ?><br>+ <?= h(number_format((float)$x['pct'], 2, ',', '.')) ?>% <?= h($x['concepto']) ?><?php endforeach; ?>
                <?php foreach ($r['descuentos'] as $x): ?><br>− <?= h(number_format((float)$x['pct'], 2, ',', '.')) ?>% <?= h($x['concepto']) ?><?php endforeach; ?>
            </p>
        </details>
        <div class="aviso-amarillo">Es una estimación: el valor final se confirma cuando un empleado aprueba la solicitud y la póliza se activa con el primer pago.</div>
    </div>

<?php if (!$paso2): ?>
    <!-- Paso 1: revisar los datos calculados; se pueden editar antes de elegir la forma de pago -->
    <p style="font-size:13px;color:#1e5a8e;text-align:center;margin-top:16px;">Revisá los datos. Si hay algo para corregir, podés <strong>editarlos</strong>; si está todo bien, continuá con la contratación.</p>
    <div class="form-action" style="flex-direction:column;gap:10px;">
        <a class="btn-submit" style="text-decoration:none;text-align:center;line-height:26px;" href="resumen_consulta.php?paso=contratar">CONTINUAR CON LA CONTRATACIÓN</a>
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="<?= h($urlEditar) ?>">EDITAR DATOS</a>
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="resumen_consulta.php?pdf=1">DESCARGAR RESUMEN (PDF)</a>
        <form method="POST" action="contratar_poliza.php" style="margin:0;">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <button type="submit" name="accion" value="cancelar" class="btn-danger" style="width:100%;">CANCELAR CONSULTA</button>
        </form>
    </div>
<?php else: ?>
    <!-- Paso 2: datos que faltan (chasis y motor) y forma de pago -->
    <form method="POST" action="contratar_poliza.php" id="form-contratar" autocomplete="off" <?= ($pideBien || $pideBici) ? 'enctype="multipart/form-data"' : '' ?>>
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <?php if ($pideChasis): ?>
        <div class="perfil-titulo">DATOS DEL VEHÍCULO</div>
        <div class="form-group" style="margin-bottom:12px;"><label>N° CHASIS (hasta 17 caracteres)</label>
            <input type="text" name="chasis" maxlength="17" data-mayus data-max="17" placeholder="Ingrese el número de chasis" required></div>
        <div class="form-group" style="margin-bottom:12px;"><label>N° MOTOR (hasta 17 caracteres)</label>
            <input type="text" name="motor" maxlength="17" data-mayus data-max="17" placeholder="Ingrese el número de motor" required></div>
        <?php endif; ?>

        <?php if ($pideBien): ?>
        <div class="perfil-titulo">DATOS DEL BIEN</div>
        <div class="form-group" style="margin-bottom:12px;"><label>N° DE SERIE (opcional, puede estar incompleto)</label>
            <input type="text" name="serie" maxlength="100" data-mayus data-max="100" placeholder="Si no lo tenés completo, ingresá lo que figure" autocomplete="off"></div>
        <div class="form-group" style="margin-bottom:12px;"><label>FACTURA DE COMPRA - TASACIÓN</label>
            <input type="file" name="factura" accept="image/*,.pdf" required></div>
        <div class="form-group" style="margin-bottom:12px;"><label>IMÁGENES (hasta 8)</label>
            <input type="file" name="imagenes[]" accept="image/*" multiple required></div>
        <?php endif; ?>

        <?php if ($pideBici): ?>
        <div class="perfil-titulo">DATOS DE LA BICICLETA</div>
        <div class="form-group" style="margin-bottom:12px;"><label>N° CUADRO - SERIE (opcional, puede estar incompleto)</label>
            <input type="text" name="serie" maxlength="100" placeholder="Si no lo tenés completo, ingresá lo que figure" autocomplete="off"></div>
        <div class="form-group" style="margin-bottom:12px;"><label>FACTURA DE COMPRA</label>
            <input type="file" name="factura" accept="image/*,.pdf" required></div>
        <div class="form-group" style="margin-bottom:12px;"><label>OBSERVACIONES (opcional)</label>
            <textarea name="observaciones" rows="3" maxlength="500" placeholder="Accesorios, mejoras, estado general u otro dato útil"
                      style="width:100%;box-sizing:border-box;border-radius:10px;border:none;padding:10px;font-family:inherit;"></textarea></div>
        <?php endif; ?>

        <div class="perfil-titulo">FORMA DE PAGO</div>
        <label class="precio sel" id="op-mensual">
            <span><input type="radio" name="frecuencia" value="Mensual" checked>Pago mensual<small>12 cuotas de <?= h(dineroAR($mensual)) ?> (se paga la del mes corriente)</small></span>
            <span class="monto"><?= h(dineroAR($mensual)) ?></span>
        </label>
        <label class="precio" id="op-anual">
            <span><input type="radio" name="frecuencia" value="Anual">Pago anual<small>Un solo pago por el año completo<?= $ahorro > 0 ? ' · ahorrás ' . h(dineroAR($ahorro)) : '' ?></small></span>
            <span class="monto"><?= h(dineroAR($anual)) ?></span>
        </label>

        <p style="font-size:13px;color:#1e5a8e;text-align:center;">
            Al contratar, tu solicitud pasa a revisión de un empleado. Cuando la apruebe te avisamos para que pagues la primera cuota
            con Mercado Pago: <strong>la póliza se activa recién cuando se registra el pago</strong>.
        </p>
        <div class="form-action" style="flex-direction:column;gap:10px;">
            <button type="submit" name="accion" value="contratar" class="btn-submit">CONTRATAR ESTA PÓLIZA</button>
            <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="resumen_consulta.php">VOLVER AL RESUMEN</a>
            <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="<?= h($urlEditar) ?>">EDITAR DATOS</a>
            <button type="submit" name="accion" value="cancelar" class="btn-danger" formnovalidate>CANCELAR CONSULTA</button>
        </div>
    </form>
<?php endif; ?>
<?php endif; ?>
</div>

<script src="subida.js"></script>
<script src="mayusculas.js"></script>
<script src="duplicados.js"></script>
<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    // Resalta la forma de pago elegida
    document.querySelectorAll('input[name="frecuencia"]').forEach(function (r) {
        r.addEventListener('change', function () {
            document.getElementById('op-mensual').classList.toggle('sel', r.value === 'Mensual' && r.checked);
            document.getElementById('op-anual').classList.toggle('sel', r.value === 'Anual' && r.checked);
        });
    });
</script>
</body>
</html>
