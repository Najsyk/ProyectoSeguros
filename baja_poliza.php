<?php
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
requerirRol(['Cliente', 'Empleado']);
$esCliente = ($_SESSION['rol'] === 'Cliente');

$motivos = [
    'venta'          => 'Venta del bien asegurado',
    'economico'      => 'Problemas económicos',
    'insatisfaccion' => 'Insatisfacción con el servicio',
    'competencia'    => 'Cambio a otra aseguradora',
    'otro'           => 'Otro motivo',
];

$idCliente = 0;
if ($esCliente) {
    $st = $conn->prepare("SELECT id_cliente FROM clientes WHERE id_usuario = ?");
    $st->bind_param("i", $_SESSION['id_usuario']);
    $st->execute();
    $idCliente = (int)($st->get_result()->fetch_assoc()['id_cliente'] ?? 0);
}

$q = trim($_GET['q'] ?? $_POST['q'] ?? '');
$numero = trim($_GET['numero'] ?? $_POST['numero'] ?? '');
$motivo = $_POST['motivo'] ?? '';
$detalle = trim($_POST['detalle'] ?? '');
$mensaje = '';
$esError = false;

// Pólizas que se pueden dar de baja: activas o pendientes, de cuentas activas. Orden claro por número.
function buscarPolizas(mysqli $conn, bool $esCliente, int $idCliente, string $q, string $numero = ''): array {
    $sql = "SELECT p.id_poliza, p.numero_poliza, p.tipo_poliza, p.cobertura, p.estado, p.fecha_vencimiento, p.fecha_solicitud_baja, u.id_usuario AS dni, u.nombre, u.apellido, u.mail" . SQL_BIEN_COLS . "
            FROM polizas p
            JOIN clientes c ON c.id_cliente = p.id_cliente
            JOIN usuarios u ON u.id_usuario = c.id_usuario" . SQL_BIEN_JOINS . "
            WHERE p.estado IN ('Activa', 'Pendiente') AND u.estado = 'Activo'";
    $tipos = ''; $vals = [];
    if ($esCliente) { $sql .= " AND p.id_cliente = ?"; $tipos .= 'i'; $vals[] = $idCliente; }
    if ($numero !== '') { $sql .= " AND p.numero_poliza = ?"; $tipos .= 's'; $vals[] = $numero; }
    elseif ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql .= " AND (p.numero_poliza LIKE ? OR CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ?)";
        $tipos .= 'sssss';
        array_push($vals, $like, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY p.numero_poliza ASC LIMIT " . ($esCliente ? 100 : 15);
    $st = $conn->prepare($sql);
    if ($tipos !== '') $st->bind_param($tipos, ...$vals);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ---------- Baja ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $sel = buscarPolizas($conn, $esCliente, $idCliente, '', $numero);
    $poliza = $sel[0] ?? null;

    if (!$poliza) {
        $mensaje = "No se encontró esa póliza, o su cuenta no está activa."; $esError = true;
    } elseif ($poliza['fecha_solicitud_baja']) {
        $mensaje = "La baja de esa póliza ya fue solicitada: mantiene su cobertura hasta el " . date('d/m/Y', strtotime($poliza['fecha_vencimiento'])) . "."; $esError = true;
    } elseif (!isset($motivos[$motivo])) {
        $mensaje = "Elegí el motivo de la baja (es obligatorio para el registro)"; $esError = true;
    } elseif ($motivo === 'otro' && $detalle === '') {
        $mensaje = "Escribí cuál es el motivo de la baja"; $esError = true;
    } elseif (mb_strlen($detalle) > 255) {
        $mensaje = "El detalle del motivo es demasiado largo (máximo 255 caracteres)"; $esError = true;
    } elseif (!$esCliente && !clienteAutenticado((int)$poliza['dni'])) {
        // Un empleado no puede dar de baja una póliza a nombre de otra persona sin autenticar al titular (código enviado a su correo)
        requerirAutenticacionCliente((int)$poliza['dni'], 'baja_poliza.php?numero=' . urlencode($numero));
    } else {
        $deuda = $poliza['estado'] === 'Activa' ? deudaPoliza($conn, (int)$poliza['id_poliza']) : ['cuotas' => 0, 'monto' => 0.0];
        if ($deuda['cuotas'] > 0) {
            $mensaje = "No se puede dar de baja: tiene deuda pendiente."; $esError = true;
        } else {
            try {
                // El procedimiento almacenado valida y cancela (y el trigger vuelve a controlar la deuda)
                $idParam = $esCliente ? $idCliente : null;
                $bajaPor = (int)$_SESSION['id_usuario'];   // queda registrado quién hizo la baja
                $c = $conn->prepare("CALL sp_cancelar_poliza(?, ?, ?, ?, ?)");
                $c->bind_param("sssii", $numero, $motivo, $detalle, $idParam, $bajaPor);
                $c->execute();
                $c->close();
                auditarAdmin($conn, 'BAJA_POLIZA', "Póliza $numero cancelada" . ($esCliente ? '' : " por un empleado (titular autenticado con código enviado a su correo)") . ". Motivo: $motivo" . ($detalle !== '' ? " ($detalle)" : ''));
                if (!$esCliente) {   // al titular le llega un aviso por mail
                    mailAvisoBaja($poliza['mail'], $poliza['nombre'], $numero, $_SESSION['nombre'] . ' ' . $_SESSION['apellido'], $motivos[$motivo] . ($detalle !== '' ? " ($detalle)" : ''),
                                  $poliza['estado'] === 'Activa' ? (string)$poliza['fecha_vencimiento'] : '');
                }
                header("Location: " . ($esCliente ? "mis_polizas.php?baja=" : "empleado.php?baja=") . urlencode($numero));
                exit;
            } catch (mysqli_sql_exception $e) {
                $mensaje = $e->getMessage(); $esError = true;
            }
        }
    }
}

// ---------- Pantalla ----------
$seleccionada = null;
$deudaSel = null;
if ($numero !== '') {
    $sel = buscarPolizas($conn, $esCliente, $idCliente, '', $numero);
    $seleccionada = $sel[0] ?? null;
    if ($seleccionada && $seleccionada['fecha_solicitud_baja']) {
        $mensaje = "La baja de esa póliza ya fue solicitada: mantiene su cobertura hasta el " . date('d/m/Y', strtotime($seleccionada['fecha_vencimiento'])) . ".";
        $esError = true;
        $seleccionada = null;
        $numero = '';
    }
    if ($seleccionada && !$esCliente) requerirAutenticacionCliente((int)$seleccionada['dni'], 'baja_poliza.php?numero=' . urlencode($seleccionada['numero_poliza']) . '&q=' . urlencode($q));
    if ($seleccionada) $deudaSel = $seleccionada['estado'] === 'Activa' ? deudaPoliza($conn, (int)$seleccionada['id_poliza']) : ['cuotas' => 0, 'monto' => 0.0];
    elseif (!$mensaje) { $mensaje = "No se encontró esa póliza, o su cuenta no está activa."; $esError = true; }
}
// El empleado solo ve resultados cuando busca (por DNI, número de póliza o nombre); nunca un listado completo
$busquedaCorta = !$esCliente && $q !== '' && mb_strlen($q) < 3;
$lista = ($seleccionada || $busquedaCorta || (!$esCliente && $q === '')) ? [] : buscarPolizas($conn, $esCliente, $idCliente, $q);

// Si buscaron un DNI exacto y no hay resultados, avisar si esa cuenta está inactiva
$avisoCuenta = '';
if (!$esCliente && !$seleccionada && !$lista && preg_match('/^[0-9]{7,8}$/', $q)) {
    $n = (int)$q;
    $st = $conn->prepare("SELECT nombre, apellido, estado FROM usuarios WHERE id_usuario = ?");
    $st->bind_param("i", $n);
    $st->execute();
    if ($f = $st->get_result()->fetch_assoc()) {
        if ($f['estado'] !== 'Activo') $avisoCuenta = "La cuenta de {$f['nombre']} {$f['apellido']} (DNI $q) no está activa: no se pueden realizar acciones con ella.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Baja de póliza</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">BAJA DE PÓLIZA</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="inicio.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:620px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>
    <?php if ($avisoCuenta): ?><div class="aviso-faltantes"><?= h($avisoCuenta) ?></div><?php endif; ?>

<?php if (!$seleccionada): ?>
    <form method="GET" action="baja_poliza.php" class="form-cliente">
        <div class="form-group">
            <label><?= $esCliente ? 'BUSCAR MI PÓLIZA' : 'BUSCAR POR N° DE PÓLIZA, DNI O NOMBRE' ?></label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="<?= $esCliente ? 'Ej: 1 o POL-000123' : 'Ej: 1, POL-000123, 35123456 o Pérez' ?>" autocomplete="off">
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

    <?php if (!$esCliente && $q === ''): ?>
        <p style="text-align:center;font-weight:bold;">Ingresá el DNI del titular, el número de póliza o el nombre para buscar.</p>
    <?php elseif ($busquedaCorta): ?>
        <p style="text-align:center;font-weight:bold;">Escribí al menos 3 caracteres para buscar.</p>
    <?php else: ?>
    <div class="perfil-titulo"><?= $q === '' ? 'PÓLIZAS ACTIVAS' : 'RESULTADOS PARA «' . h(mb_strtoupper($q)) . '»' ?> (<?= count($lista) ?>)</div>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay pólizas para mostrar.</p><?php endif; ?>
    <?php if (!$esCliente && count($lista) >= 15): ?><p style="text-align:center;font-size:12px;">Se muestran los primeros 15: afiná la búsqueda para ver otros.</p><?php endif; ?>
    <?php foreach ($lista as $p): ?>
    <div class="fila-lista">
        <div class="datos">
            <strong><?= h($p['numero_poliza']) ?></strong> · <?= h($p['tipo_poliza']) ?><?= marcaModelo($p) !== '' ? ' · ' . h(marcaModelo($p)) : '' ?><?= $p['cobertura'] ? ' · ' . h($p['cobertura']) : '' ?>
            <span class="etiqueta-estado <?= $p['estado'] === 'Activa' ? 'estado-ok' : 'estado-pendiente' ?>"><?= h(strtoupper($p['estado'])) ?></span>
            <?php if ($p['fecha_solicitud_baja']): ?><span class="etiqueta-estado estado-malo">BAJA SOLICITADA · cobertura hasta <?= h(date('d/m/Y', strtotime($p['fecha_vencimiento']))) ?></span><?php endif; ?><br>
            <?php if (!$esCliente): ?><small><?= h($p['apellido'] . ', ' . $p['nombre']) ?> · DNI <?= h($p['dni']) ?></small><?php endif; ?>
        </div>
        <?php if ($p['fecha_solicitud_baja']): ?><span class="btn-fila" style="background:#aaa;">SOLICITADA</span>
        <?php else: ?><a class="btn-fila" href="baja_poliza.php?q=<?= h(urlencode($q)) ?>&numero=<?= h(urlencode($p['numero_poliza'])) ?>">SELECCIONAR</a>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

<?php else: ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Póliza:</strong> <?= h($seleccionada['numero_poliza']) ?> · <?= h($seleccionada['tipo_poliza']) ?><?= $seleccionada['cobertura'] ? ' · ' . h($seleccionada['cobertura']) : '' ?></p>
        <?php if (!$esCliente): ?><p><strong>Titular:</strong> <?= h($seleccionada['nombre'] . ' ' . $seleccionada['apellido']) ?> (DNI <?= h($seleccionada['dni']) ?>)</p><?php endif; ?>
        <p><strong>Estado actual:</strong> <?= h($seleccionada['estado']) ?></p>
        <?php if ($seleccionada['estado'] === 'Activa'): ?>
        <p>La cobertura <strong>se mantiene hasta el <?= h(date('d/m/Y', strtotime($seleccionada['fecha_vencimiento']))) ?></strong>. Se cancelan los pagos posteriores y la póliza no se renueva.</p>
        <?php else: ?>
        <p>Todavía no tiene cobertura (está pendiente de aprobación): la baja se aplica en el acto.</p>
        <?php endif; ?>
        <?php if ($deudaSel['cuotas'] > 0): ?>
            <p style="color:#a11;font-weight:bold;">Tiene <?= (int)$deudaSel['cuotas'] ?> cuota(s) sin pagar por <?= h(dineroAR($deudaSel['monto'])) ?>. No se puede dar de baja hasta regularizar la deuda.</p>
        <?php else: ?>
            <p style="color:#1b6e2d;font-weight:bold;">Sin deudas pendientes.</p>
        <?php endif; ?>
    </div>

    <?php if ($deudaSel['cuotas'] === 0): ?>
    <form method="POST" action="baja_poliza.php" class="form-cliente" style="margin-top:15px;"
          onsubmit="return confirm('Se va a registrar la baja de la póliza. ¿Desea continuar?');">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="q" value="<?= h($q) ?>">
        <input type="hidden" name="numero" value="<?= h($seleccionada['numero_poliza']) ?>">

        <div class="form-group">
            <label>MOTIVO DE LA BAJA</label>
            <select name="motivo" id="motivo" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;">
                <option value="">Seleccione un motivo...</option>
                <?php foreach ($motivos as $k => $v): ?><option value="<?= h($k) ?>" <?= $k === $motivo ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" id="grupo-detalle" style="<?= $motivo === 'otro' ? '' : 'display:none;' ?>">
            <label>¿CUÁL ES EL MOTIVO?</label>
            <textarea name="detalle" id="detalle" rows="3" maxlength="255"
                      style="width:100%;box-sizing:border-box;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-family:inherit;"
                      placeholder="Contanos el motivo"><?= h($detalle) ?></textarea>
        </div>
        <?php if (!$esCliente): ?>
        <div class="aviso-faltantes" style="border-left-color:#27ae60;">
            <strong>Identidad del titular verificada</strong><br>
            Se comprobó con el código enviado a su correo. Se le avisa por mail al titular y queda registrado quién hizo la baja y el motivo.
        </div>
        <?php endif; ?>
        <p style="color:#ff4d4d;font-size:12px;text-align:center;">
            <?= $seleccionada['estado'] === 'Activa' ? '* La póliza mantiene su cobertura hasta el ' . h(date('d/m/Y', strtotime($seleccionada['fecha_vencimiento']))) . ' y después se da de baja sola.' : '* La póliza se cancela en el acto.' ?></p>
        <div class="form-action">
            <button type="button" class="btn-cancel" onclick="window.location.href='baja_poliza.php?q=<?= h(urlencode($q)) ?>'">VOLVER A LA LISTA</button>
            <button type="submit" class="btn-danger">DAR DE BAJA</button>
        </div>
    </form>
    <?php else: ?>
    <div class="form-action"><button type="button" class="btn-cancel" onclick="window.location.href='baja_poliza.php?q=<?= h(urlencode($q)) ?>'">VOLVER A LA LISTA</button></div>
    <?php endif; ?>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    var motivo = document.getElementById('motivo');
    if (motivo) {
        var grupo = document.getElementById('grupo-detalle');
        var detalle = document.getElementById('detalle');
        function actualizar() {
            var otro = motivo.value === 'otro';
            grupo.style.display = otro ? '' : 'none';
            detalle.required = otro;
            if (!otro) detalle.value = '';
        }
        motivo.addEventListener('change', actualizar);
        actualizar();
    }
</script>
</body>
</html>
