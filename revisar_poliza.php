<?php
// Revisión de una solicitud de póliza por un empleado: solo lectura. Desde acá se aprueba o se rechaza (con motivo),
// pero el empleado no puede modificar ningún dato de la solicitud.
include("admin_helper.php");
require_once __DIR__ . "/calcular_prima.php";
requerirRol(['Empleado']);

$numero = trim($_GET['numero'] ?? '');
$st = $conn->prepare("SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.estado, p.cobertura, p.frecuencia_pago, p.valor, p.fecha_inicio, p.fecha_aprobacion,
                             u.id_usuario AS dni, u.nombre, u.apellido, u.mail, u.fecha_alta,
                             c.celular, c.localidad, c.direccion, c.nacionalidad, c.fecha_nacimiento, c.cantidad_siniestros
                      FROM polizas p
                      JOIN clientes c ON c.id_cliente = p.id_cliente
                      JOIN usuarios u ON u.id_usuario = c.id_usuario
                      WHERE p.numero_poliza = ?");
$st->bind_param("s", $numero);
$st->execute();
$p = $st->get_result()->fetch_assoc();
if (!$p || $p['estado'] !== 'Pendiente' || $p['fecha_aprobacion']) {
    header("Location: aprobar_polizas.php");
    exit;
}

$tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];
$d = filaDetalle($conn, $tablas[$p['tipo_poliza']], (int)$p['id_poliza']);

function fechaR(?string $f): string { return $f ? date('d/m/Y', strtotime($f)) : '—'; }

// Datos del bien tal como los cargó el cliente (marca, modelo, año y todos los datos pertinentes)
$bien = [];
switch ($p['tipo_poliza']) {
    case 'Auto':
        $bien = ['Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'Año' => $d['anio'] ?? '', 'Dominio' => $d['patente'] ?? '',
                 'N° de chasis' => $d['chasis'] ?? '', 'N° de motor' => $d['motor'] ?? '', 'Combustible' => strtoupper($d['combustible'] ?? ''), 'Uso' => $d['uso'] ?? ''];
        break;
    case 'Moto':
        $bien = ['Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'Año' => $d['anio'] ?? '', 'Dominio' => $d['patente'] ?? '',
                 'N° de chasis' => $d['chasis'] ?? '', 'N° de motor' => $d['motor'] ?? '', 'Uso' => $d['uso'] ?? ''];
        break;
    case 'Bicicleta':
        $bien = ['Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'Año de fabricación' => $d['anio'] ?? '', 'Tipo' => $d['tipo'] ?? '', 'Rodado' => $d['rodado'] ?? '',
                 'Material del cuadro' => $d['material'] ?? '', 'N° de cuadro / serie' => $d['cuadro_serie'] ?? '', 'Uso' => $d['uso'] ?? '',
                 'Observaciones' => $d['observaciones'] ?? ''];
        break;
    default:
        $bien = ['Categoría' => $d['categoria_bien'] ?? '', 'Tipo de bien' => $d['tipo_bien'] ?? '', 'Marca' => $d['marca'] ?? '', 'Modelo' => $d['modelo'] ?? '', 'N° de serie' => $d['numero_serie'] ?? '',
                 'Color' => $d['color'] ?? '', 'Suma asegurada' => isset($d['valor_estimado']) ? dineroAR($d['valor_estimado']) : ''];
}

$imagenes = [];
if ($p['tipo_poliza'] === 'Bienes personales' && !empty($d['id_bien'])) {
    $q = $conn->prepare("SELECT ruta FROM poliza_bienes_imagenes WHERE id_bien = ? ORDER BY id_imagen");
    $q->bind_param("i", $d['id_bien']);
    $q->execute();
    $imagenes = array_column($q->get_result()->fetch_all(MYSQLI_ASSOC), 'ruta');
}

// Valor del vehículo según el sistema (marca + modelo + año) y última prima calculada
$valorSistema = in_array($p['tipo_poliza'], ['Auto', 'Moto'], true)
    ? valorVehiculo($conn, $p['tipo_poliza'], (string)($d['marca'] ?? ''), (string)($d['modelo'] ?? ''), (int)($d['anio'] ?? 0)) : null;

$q = $conn->prepare("SELECT prima_base, porcentaje_ajuste, prima_final, prima_anual, descuento_anual, detalle FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
$q->bind_param("i", $p['id_poliza']);
$q->execute();
$cot = $q->get_result()->fetch_assoc();
$det = $cot ? (json_decode($cot['detalle'] ?? '', true) ?: ['recargos' => [], 'descuentos' => []]) : null;

// Valor de referencia: el consultado al cotizar (con fuente y fecha), el usado en la solicitud y el vigente hoy
$val = null; $refHoy = null; $diferencia = false;
if (in_array($p['tipo_poliza'], ['Auto', 'Moto'], true)) {
    try {
        $q = $conn->prepare("SELECT fuente, valor_referencia, valor_usado, fecha_consulta FROM valuaciones_vehiculo WHERE id_poliza = ? ORDER BY id_valuacion DESC LIMIT 1");
        $q->bind_param("i", $p['id_poliza']);
        $q->execute();
        $val = $q->get_result()->fetch_assoc();
    } catch (Throwable $e) { $val = null; }
    $refHoy = referenciaVehiculo($conn, $p['tipo_poliza'], (string)($d['marca'] ?? ''), (string)($d['modelo'] ?? ''), (int)($d['anio'] ?? 0));
    $diferencia = $refHoy['ok'] && $p['valor'] !== null && abs((float)$refHoy['valor'] - (float)$p['valor']) >= 0.01;
}

function rutaSegura(?string $r): string {
    return ($r && preg_match('#^uploads/[a-z]+/[a-f0-9]+\.[a-z]+$#', $r)) ? $r : '';
}
$factura = rutaSegura($d['factura_archivo'] ?? '');

// Cotización personalizada (bienes personales): el bien no figura en el catálogo o el cliente modificó el valor de referencia
$personalizada = $p['tipo_poliza'] === 'Bienes personales'
    && (empty($d['id_modelo']) || !isset($d['precio_referencia']) || abs((float)($d['valor_estimado'] ?? 0) - (float)$d['precio_referencia']) >= 0.01);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Revisar solicitud <?= h($p['numero_poliza']) ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="aprobar_polizas.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">REVISAR SOLICITUD</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:700px !important; margin-top:40px;">

    <?php if ($personalizada): ?>
    <div class="aviso-faltantes">
        <strong>COTIZACIÓN PERSONALIZADA</strong><br>
        <?= empty($d['id_modelo']) ? 'El bien no figura en el catálogo del sistema: el cliente cargó marca, modelo y valor a mano.' : 'El cliente modificó el valor de referencia del modelo.' ?>
        Revisá la marca, el modelo, el valor declarado y la factura (y las imágenes) antes de aprobar.
    </div>
    <?php endif; ?>
    <div class="perfil-titulo" style="margin-top:0;">PÓLIZA</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Número:</strong> <?= h($p['numero_poliza']) ?></p>
        <p><strong>Tipo:</strong> <?= h($p['tipo_poliza']) ?></p>
        <?php if ($p['cobertura']): ?><p><strong>Cobertura:</strong> <?= h($p['cobertura']) ?></p><?php endif; ?>
        <p><strong>Forma de pago:</strong> <?= h($p['frecuencia_pago']) ?></p>
        <p><strong>Solicitada el:</strong> <?= h(fechaR($p['fecha_inicio'])) ?></p>
    </div>

    <div class="perfil-titulo">DATOS DEL BIEN</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <?php foreach ($bien as $k => $v): if ($v === '' || $v === null) continue; ?>
        <p><strong><?= h($k) ?>:</strong> <?= h($v) ?></p>
        <?php endforeach; ?>
        <?php if ($valorSistema !== null): ?><p><strong>Valor del vehículo (según el sistema):</strong> <?= h(dineroAR($valorSistema)) ?></p><?php endif; ?>
        <?php if ($p['valor'] !== null && $valorSistema === null && $p['tipo_poliza'] !== 'Bienes personales' && $p['tipo_poliza'] !== 'Bicicleta'): ?>
        <p><strong>Valor asegurado:</strong> <?= h(dineroAR($p['valor'])) ?></p>
        <?php endif; ?>
        <?php if ($factura): ?><p><strong>Factura:</strong> <a href="<?= h($factura) ?>" target="_blank" rel="noopener">Ver archivo adjunto</a></p><?php endif; ?>
        <?php if ($imagenes): ?>
        <p><strong>Imágenes:</strong></p>
        <p style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php foreach ($imagenes as $r): $r = rutaSegura($r); if (!$r) continue; ?>
            <a href="<?= h($r) ?>" target="_blank" rel="noopener"><img src="<?= h($r) ?>" alt="Imagen del bien" style="width:90px;height:90px;object-fit:cover;border-radius:8px;"></a>
            <?php endforeach; ?>
        </p>
        <?php endif; ?>
    </div>

    <?php if ($refHoy !== null): ?>
    <div class="perfil-titulo">VALOR DEL VEHÍCULO</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Valor usado en la solicitud:</strong> <?= h(dineroAR($p['valor'])) ?></p>
        <?php if ($val): ?>
        <p><strong>Valor de referencia al cotizar:</strong> <?= $val['valor_referencia'] !== null ? h(dineroAR($val['valor_referencia'])) : 'sin valor de referencia' ?>
            <br><small>Fuente: <?= h($val['fuente']) ?> · consultado el <?= h(date('d/m/Y H:i', strtotime($val['fecha_consulta']))) ?></small></p>
        <?php endif; ?>
        <?php if ($refHoy['ok']): ?>
        <p><strong>Valor de referencia vigente hoy:</strong> <?= h(dineroAR($refHoy['valor'])) ?>
            <br><small>Fuente: <?= h($refHoy['fuente']) ?><?= $refHoy['fecha_dato'] ? ' · valor actualizado el ' . h(date('d/m/Y', strtotime($refHoy['fecha_dato']))) : '' ?></small></p>
        <?php else: ?>
        <p style="color:#a11;"><strong>Sin valor de referencia vigente:</strong> <?= h($refHoy['motivo']) ?></p>
        <?php endif; ?>
        <?php foreach ($refHoy['avisos'] as $av): ?><p style="color:#a15c00;font-size:12px;"><?= h($av) ?></p><?php endforeach; ?>
        <p style="font-size:12px;">Es un valor de referencia, no una tasación oficial. Al aprobar, confirmás el valor usado.</p>
    </div>
    <?php endif; ?>

    <?php if ($p['tipo_poliza'] === 'Bicicleta'):
        $refBici = isset($d['precio_referencia']) && $d['precio_referencia'] !== null ? (float)$d['precio_referencia'] : null;
        $declarado = isset($d['valor_aproximado']) ? (float)$d['valor_aproximado'] : (float)$p['valor'];
    ?>
    <div class="perfil-titulo">VALOR DE LA BICICLETA</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Valor declarado por el cliente:</strong> <?= h(dineroAR($declarado)) ?></p>
        <?php if ($refBici !== null): ?>
        <p><strong>Precio de referencia del modelo (al solicitar):</strong> <?= h(dineroAR($refBici)) ?>
            <br><small>Catálogo de bicicletas · actualizado el <?= h(date('d/m/Y', strtotime($d['fecha_precio_referencia']))) ?></small></p>
        <?php $dif = $refBici > 0 ? ($declarado - $refBici) / $refBici * 100 : 0; ?>
        <p>Diferencia del valor declarado frente a la referencia: <strong><?= h(($dif >= 0 ? '+' : '') . number_format($dif, 1, ',', '.')) ?>%</strong></p>
        <?php else: ?>
        <p style="color:#a15c00;"><strong>Sin precio de referencia:</strong> el modelo no figura en el catálogo. Revisá el valor declarado (y la factura) antes de aprobar.</p>
        <?php endif; ?>
        <p style="font-size:12px;">El precio de referencia es orientativo (no es una tasación). Al aprobar, confirmás el valor declarado como valor asegurado.</p>
    </div>
    <?php endif; ?>

    <?php if ($p['tipo_poliza'] === 'Bienes personales'):
        $refBien = isset($d['precio_referencia']) && $d['precio_referencia'] !== null ? (float)$d['precio_referencia'] : null;
        $declBien = isset($d['valor_estimado']) ? (float)$d['valor_estimado'] : (float)$p['valor'];
    ?>
    <div class="perfil-titulo">VALOR DEL BIEN</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Suma asegurada declarada por el cliente:</strong> <?= h(dineroAR($declBien)) ?></p>
        <?php if ($refBien !== null): ?>
        <p><strong>Precio de referencia del modelo:</strong> <?= h(dineroAR($refBien)) ?>
            <?php if (!empty($d['fecha_precio_referencia'])): ?><br><small>Catálogo de bienes · actualizado el <?= h(date('d/m/Y', strtotime($d['fecha_precio_referencia']))) ?></small><?php endif; ?></p>
        <?php $difB = $refBien > 0 ? ($declBien - $refBien) / $refBien * 100 : 0; ?>
        <p>Diferencia de la suma declarada frente a la referencia: <strong><?= h(($difB >= 0 ? '+' : '') . number_format($difB, 1, ',', '.')) ?>%</strong></p>
        <?php else: ?>
        <p style="color:#a15c00;"><strong>Sin precio de referencia:</strong> la marca o el modelo no figuran en el catálogo. Revisá la suma declarada y la factura antes de aprobar.</p>
        <?php endif; ?>
        <p style="font-size:12px;">El precio de referencia es orientativo (no es una tasación). Al aprobar, confirmás la suma declarada como suma asegurada.</p>
    </div>
    <?php endif; ?>

    <div class="perfil-titulo">TITULAR</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Nombre:</strong> <?= h($p['nombre'] . ' ' . $p['apellido']) ?></p>
        <p><strong>DNI:</strong> <?= h($p['dni']) ?></p>
        <p><strong>Correo:</strong> <?= h($p['mail']) ?></p>
        <p><strong>Celular:</strong> <?= h($p['celular'] ?: '—') ?></p>
        <p><strong>Localidad:</strong> <?= h($p['localidad'] ?: '—') ?><?= $p['direccion'] ? ' · ' . h($p['direccion']) : '' ?></p>
        <p><strong>Fecha de nacimiento:</strong> <?= h(fechaR($p['fecha_nacimiento'])) ?> · <strong>Nacionalidad:</strong> <?= h($p['nacionalidad'] ?: '—') ?></p>
        <p><strong>Siniestros aceptados:</strong> <?= (int)$p['cantidad_siniestros'] ?> · <strong>Cliente desde:</strong> <?= h(fechaR($p['fecha_alta'])) ?></p>
    </div>

    <div class="perfil-titulo">PRIMA</div>
    <?php if ($cot): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Prima mensual:</strong> <?= h(dineroAR($cot['prima_final'])) ?></p>
        <?php if ($cot['prima_anual'] !== null): ?>
        <p><strong>Prima anual (pagando el año completo):</strong> <?= h(dineroAR($cot['prima_anual'])) ?> <small>(<?= h(number_format((float)$cot['descuento_anual'], 2, ',', '.')) ?>% de descuento)</small></p>
        <?php endif; ?>
        <p style="font-size:13px;">Prima básica <?= h(dineroAR($cot['prima_base'])) ?>
            <?php foreach ($det['recargos'] as $r): ?><br>+ <?= h(number_format((float)$r['pct'], 2, ',', '.')) ?>% <?= h($r['concepto']) ?><?php endforeach; ?>
            <?php foreach ($det['descuentos'] as $r): ?><br>− <?= h(number_format((float)$r['pct'], 2, ',', '.')) ?>% <?= h($r['concepto']) ?><?php endforeach; ?>
        </p>
    </div>
    <?php else: ?>
    <p style="color:#a11;font-weight:bold;">Sin monto calculado: no se puede aprobar hasta tener la prima básica cargada y la localidad del cliente.</p>
    <?php endif; ?>

    <div class="perfil-titulo">DECISIÓN</div>
    <p style="font-size:13px;color:#1e5a8e;">Los datos de la solicitud no se pueden modificar. Si rechazás la póliza, el motivo que escribas le llega al cliente como alerta.</p>
    <form method="POST" action="aprobar_polizas.php" class="form-cliente" id="form-decision">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="id_poliza" value="<?= (int)$p['id_poliza'] ?>">
        <?php if ($personalizada): ?>
        <div class="aviso-faltantes" style="border-left-color:#f39c12;">
            <label style="display:flex;gap:8px;align-items:center;font-weight:bold;">
                <input type="checkbox" name="confirmo_personalizada" value="1" style="width:auto;margin:0;"> Revisé la marca, el modelo, el valor declarado y la factura, y apruebo esta cotización personalizada
            </label>
        </div>
        <?php endif; ?>
        <?php if ($diferencia): ?>
        <div class="aviso-faltantes" style="border-left-color:#f39c12;">
            El valor de referencia cambió desde que se hizo la solicitud (<?= h(dineroAR($p['valor'])) ?> → <?= h(dineroAR($refHoy['valor'])) ?>).
            <label style="display:flex;gap:8px;align-items:center;margin-top:6px;font-weight:bold;">
                <input type="checkbox" name="actualizar_valor" value="1" style="width:auto;margin:0;"> Actualizar al valor de referencia vigente y recalcular la prima
            </label>
        </div>
        <?php endif; ?>
        <div class="form-group">
            <label>MOTIVO DEL RECHAZO (obligatorio solo si rechazás)</label>
            <textarea name="motivo_rechazo" id="motivo" rows="3" maxlength="255" placeholder="Explicale al cliente por qué se rechaza la solicitud" style="width:100%;box-sizing:border-box;border-radius:10px;border:none;padding:10px;font-family:inherit;"></textarea>
        </div>
        <div class="form-action">
            <button type="submit" name="accion" value="rechazar" class="btn-danger" id="btn-rechazar">RECHAZAR</button>
            <button type="submit" name="accion" value="aprobar" class="btn-submit" <?= $cot ? '' : 'disabled' ?>>APROBAR</button>
        </div>
    </form>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    // Cotización personalizada: para aprobar hay que tildar la confirmación (el servidor lo vuelve a controlar)
    var chk = document.querySelector('input[name="confirmo_personalizada"]');
    if (chk) document.querySelector('button[value="aprobar"]').addEventListener('click', function (e) {
        if (!chk.checked) { e.preventDefault(); alert('Es una cotización personalizada: confirmá que revisaste los datos y la factura para aprobarla.'); }
    });

    // Para rechazar hay que explicar el motivo (el servidor lo vuelve a controlar)
    document.getElementById('btn-rechazar').addEventListener('click', function (e) {
        var m = document.getElementById('motivo');
        if (m.value.trim().length < 5) { e.preventDefault(); alert('Escribí el motivo del rechazo (mínimo 5 caracteres).'); m.focus(); }
    });
</script>
</body>
</html>
