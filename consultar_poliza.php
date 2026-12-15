<?php
include("admin_helper.php");
requerirRol(['Empleado']);

const TABLAS_BIEN = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];

$q = trim($_GET['q'] ?? '');
$numero = trim($_GET['numero'] ?? '');

function polizasLista(mysqli $conn, string $q): array {
    $sql = "SELECT p.numero_poliza, p.tipo_poliza, p.estado, p.valor, u.id_usuario AS dni, u.nombre, u.apellido" . SQL_BIEN_COLS . "
            FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario" . SQL_BIEN_JOINS;
    $tipos = ''; $vals = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql .= " WHERE (p.numero_poliza LIKE ? OR CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ?)";
        $tipos = 'sssss';
        array_push($vals, $like, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY p.numero_poliza ASC LIMIT 15";
    $st = $conn->prepare($sql);
    if ($tipos !== '') $st->bind_param($tipos, ...$vals);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

$poliza = null;
if ($numero !== '') {
    $st = $conn->prepare("SELECT p.*, u.id_usuario AS dni, u.nombre, u.apellido, u.mail, u.estado AS estado_cuenta, c.celular, c.localidad, c.id_cliente
                          FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                          WHERE p.numero_poliza = ?");
    $st->bind_param("s", $numero);
    $st->execute();
    $poliza = $st->get_result()->fetch_assoc();
}

$bien = $cot = [];
$siniestros = [];
if ($poliza) {
    $bien = filaDetalle($conn, TABLAS_BIEN[$poliza['tipo_poliza']], (int)$poliza['id_poliza']);
    $st = $conn->prepare("SELECT prima_base, prima_final, prima_anual, descuento_anual, valor_bien, tasa_mensual, detalle, fecha FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
    $st->bind_param("i", $poliza['id_poliza']);
    $st->execute();
    $cot = $st->get_result()->fetch_assoc() ?: [];
    $st = $conn->prepare("SELECT fecha_siniestro, estado, descripcion FROM siniestros WHERE id_poliza = ? ORDER BY id_siniestro DESC");
    $st->bind_param("i", $poliza['id_poliza']);
    $st->execute();
    $siniestros = $st->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
    // Nunca se lista todo: solo se muestran resultados cuando el empleado busca (DNI, número de póliza o nombre)
    $busquedaCorta = $q !== '' && mb_strlen($q) < 3 && !preg_match('/^[0-9]+$/', $q);
    $lista = ($q === '' || $busquedaCorta) ? [] : polizasLista($conn, $q);
}

function f($d): string { return $d ? date('d/m/Y', strtotime($d)) : '—'; }
$claseEstado = ['Activa' => 'estado-ok', 'Pendiente' => 'estado-pendiente', 'Cancelada' => 'estado-malo'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Consultar póliza de cliente</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);font-size:18px;">CONSULTAR PÓLIZA DE CLIENTE</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:640px !important; margin-top:40px;">
<?php if (!$poliza): ?>
    <?php if ($numero !== ''): ?><div class="aviso-error">No se encontró esa póliza.</div><?php endif; ?>
    <form method="GET" action="consultar_poliza.php" class="form-cliente">
        <div class="form-group">
            <label>BUSCAR POR N° DE PÓLIZA, DNI O NOMBRE</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 1, POL-000123, 35123456 o Pérez" autocomplete="off">
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

    <?php if ($q === ''): ?>
        <p style="text-align:center;font-weight:bold;">Ingresá el DNI del cliente, el número de póliza o el nombre para buscar.</p>
    <?php elseif ($busquedaCorta): ?>
        <p style="text-align:center;font-weight:bold;">Escribí al menos 3 caracteres para buscar.</p>
    <?php else: ?>
    <div class="perfil-titulo">RESULTADOS PARA «<?= h(mb_strtoupper($q)) ?>» (<?= count($lista) ?>)</div>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay pólizas que coincidan.</p><?php endif; ?>
    <?php if (count($lista) >= 15): ?><p style="text-align:center;font-size:12px;">Se muestran las primeras 15: afiná la búsqueda para ver otras.</p><?php endif; ?>
    <?php foreach ($lista as $p): ?>
    <div class="fila-lista">
        <div class="datos">
            <strong><?= h($p['numero_poliza']) ?></strong> · <?= h($p['tipo_poliza']) ?><?= marcaModelo($p) !== '' ? ' · ' . h(marcaModelo($p)) : '' ?>
            <span class="etiqueta-estado <?= $claseEstado[$p['estado']] ?? '' ?>"><?= h(strtoupper($p['estado'])) ?></span><br>
            <small><?= h($p['apellido'] . ', ' . $p['nombre']) ?> · DNI <?= h($p['dni']) ?><?= $p['valor'] !== null ? ' · valor ' . h(dineroAR($p['valor'])) : '' ?></small>
        </div>
        <a class="btn-fila" href="consultar_poliza.php?q=<?= h(urlencode($q)) ?>&numero=<?= h(urlencode($p['numero_poliza'])) ?>">VER</a>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

<?php else: ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong><?= h($poliza['numero_poliza']) ?></strong> · <?= h($poliza['tipo_poliza']) ?>
           <span class="etiqueta-estado <?= $claseEstado[$poliza['estado']] ?? '' ?>"><?= h(strtoupper($poliza['estado'])) ?></span></p>
        <p><strong>Titular:</strong> <?= h($poliza['nombre'] . ' ' . $poliza['apellido']) ?> (DNI <?= h($poliza['dni']) ?>)<?= $poliza['estado_cuenta'] !== 'Activo' ? ' — <strong style="color:#a11;">cuenta inactiva</strong>' : '' ?></p>
        <p><strong>Contacto:</strong> <?= h($poliza['mail']) ?> · <?= h($poliza['celular'] ?: 'sin celular') ?> · <?= h($poliza['localidad'] ?: 'sin localidad') ?></p>
    </div>

    <div class="perfil-titulo">DATOS DE LA PÓLIZA</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Vigencia:</strong> <?= $poliza['estado'] === 'Pendiente' ? 'comienza al aprobarse' : h(f($poliza['fecha_inicio']) . ' al ' . f($poliza['fecha_vencimiento'])) ?></p>
        <?php if ($poliza['cobertura']): ?><p><strong>Cobertura:</strong> <?= h($poliza['cobertura']) ?></p><?php endif; ?>
        <p><strong>Forma de pago:</strong> <?= h($poliza['frecuencia_pago']) ?></p>
        <p><strong><?= $poliza['tipo_poliza'] === 'Bienes personales' ? 'Suma asegurada' : 'Valor del bien' ?>:</strong> <?= $poliza['valor'] !== null ? h(dineroAR($poliza['valor'])) : '— (sin cargar)' ?></p>
        <?php foreach ($bien as $k => $v): if (in_array($k, ['id_auto','id_moto','id_bici','id_bien','id_poliza','factura_archivo','id_tipo_bien','id_modelo','fecha_precio_referencia'], true) || $v === null || $v === '') continue; ?>
        <p><strong><?= h(ucfirst(str_replace('_', ' ', $k))) ?>:</strong> <?= in_array($k, ['valor_aproximado', 'valor_estimado'], true) ? h(dineroAR($v)) : h($v) ?></p>
        <?php endforeach; ?>
        <?php if ($poliza['estado'] === 'Activa' && $poliza['fecha_solicitud_baja']): ?>
        <p style="color:#a11;"><strong>Baja solicitada</strong> el <?= h(f($poliza['fecha_solicitud_baja'])) ?> · motivo <?= h($poliza['motivo_baja'] ?: '—') ?><?= $poliza['detalle_baja'] ? ' (' . h($poliza['detalle_baja']) . ')' : '' ?>. Mantiene la cobertura hasta el <?= h(f($poliza['fecha_vencimiento'])) ?>.</p>
        <?php endif; ?>
        <?php if ($poliza['estado'] === 'Cancelada'): ?>
        <p style="color:#a11;"><strong>Baja:</strong> <?= h(f($poliza['fecha_baja'])) ?> · motivo <?= h($poliza['motivo_baja'] ?: '—') ?><?= $poliza['detalle_baja'] ? ' (' . h($poliza['detalle_baja']) . ')' : '' ?></p>
        <?php endif; ?>
    </div>

    <div class="perfil-titulo">PRIMA</div>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
    <?php if ($cot): $det = json_decode($cot['detalle'] ?? '', true) ?: ['recargos' => [], 'descuentos' => []]; ?>
        <p><strong>Prima mensual:</strong> <?= h(dineroAR($cot['prima_final'])) ?></p>
        <?php if ($cot['prima_anual'] !== null): ?><p><strong>Pago anual:</strong> <?= h(dineroAR($cot['prima_anual'])) ?> (<?= h(number_format((float)$cot['descuento_anual'], 2, ',', '.')) ?>% de descuento)</p><?php endif; ?>
        
    <?php else: ?>
        <p style="color:#a11;font-weight:bold;">Sin prima calculada.</p>
    <?php endif; ?>
    </div>

    <div class="perfil-titulo">SINIESTROS</div>
    <?php if (!$siniestros): ?><p style="text-align:center;font-weight:bold;">Sin siniestros.</p><?php endif; ?>
    <?php foreach ($siniestros as $s): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;margin-bottom:8px;"><p><strong><?= h(f($s['fecha_siniestro'])) ?></strong> · <?= h($s['estado']) ?></p><p><?= h($s['descripcion']) ?></p></div>
    <?php endforeach; ?>

    <div class="perfil-titulo">INFORME DE LA PÓLIZA</div>
    <div class="form-action">
        <a class="btn-submit" style="text-decoration:none;text-align:center;" href="informe.php?tipo=poliza&numero=<?= h(urlencode($poliza['numero_poliza'])) ?>&formato=pdf">DESCARGAR PDF</a>
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="informe.php?tipo=poliza&numero=<?= h(urlencode($poliza['numero_poliza'])) ?>&formato=csv">DESCARGAR EXCEL</a>
    </div>
    <div class="form-action"><button type="button" class="btn-cancel" onclick="window.location.href='consultar_poliza.php?q=<?= h(urlencode($q)) ?>'">VOLVER A LA LISTA</button></div>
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
