<?php
include("admin_helper.php");
requerirRol(['Empleado']);

$motivos = [
    'economico'      => 'Problemas económicos',
    'insatisfaccion' => 'Insatisfacción con el servicio',
    'competencia'    => 'Cambio a otra aseguradora',
    'venta'          => 'Vendió el bien asegurado / ya no lo necesita',
    'fallecimiento'  => 'Fallecimiento del titular',
    'otro'           => 'Otro motivo',
];
$motivo = $_POST['motivo'] ?? '';
$detalle = trim($_POST['detalle'] ?? '');
$q = trim($_GET['q'] ?? $_POST['q'] ?? '');
$dni = trim($_GET['dni'] ?? $_POST['dni'] ?? '');
$mensaje = '';
$esError = false;
$cliente = null;
$vigentes = 0;
$deuda = ['cuotas' => 0, 'monto' => 0.0];

// ---------- Cliente seleccionado ----------
if ($dni !== '') {
    if (!preg_match('/^[0-9]{7,8}$/', $dni)) {
        $mensaje = "DNI inválido"; $esError = true;
    } else {
        $n = (int)$dni;
        $st = $conn->prepare("SELECT c.id_cliente, c.id_usuario, u.nombre, u.apellido, u.mail, u.estado
                              FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE u.id_usuario = ?");
        $st->bind_param("i", $n);
        $st->execute();
        $cliente = $st->get_result()->fetch_assoc();
        if (!$cliente) {
            $mensaje = "No existe un cliente con ese DNI."; $esError = true;
        } elseif ($cliente['estado'] !== 'Activo') {
            $mensaje = "Ese cliente ya no tiene la cuenta activa: no se pueden realizar acciones con ella."; $esError = true; $cliente = null;
        } else {
            // Para dar de baja a un cliente hay que autenticarlo: se le envía un código a su correo registrado
            requerirAutenticacionCliente((int)$dni, 'baja_cliente.php?dni=' . urlencode($dni) . '&q=' . urlencode($q));
            $qq = $conn->prepare("SELECT id_poliza, estado FROM polizas WHERE id_cliente = ?");
            $qq->bind_param("i", $cliente['id_cliente']);
            $qq->execute();
            foreach ($qq->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
                if (in_array($p['estado'], ['Activa', 'Pendiente'], true)) $vigentes++;
                $d = $p['estado'] === 'Activa' ? deudaPoliza($conn, (int)$p['id_poliza']) : ['cuotas' => 0, 'monto' => 0.0];
                $deuda['cuotas'] += $d['cuotas'];
                $deuda['monto']  += $d['monto'];
            }
        }
    }
}

if ($cliente && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'baja') {
    csrfCheck();
    if ($deuda['cuotas'] > 0) {
        $mensaje = "No se puede dar de baja: el cliente tiene deuda pendiente."; $esError = true;
    } elseif (!isset($motivos[$motivo])) {
        $mensaje = "Elegí el motivo de la baja (es obligatorio para el registro)."; $esError = true;
    } elseif ($motivo === 'otro' && $detalle === '') {
        $mensaje = "Escribí cuál es el motivo de la baja."; $esError = true;
    } elseif (mb_strlen($detalle) > 255) {
        $mensaje = "El detalle del motivo es demasiado largo (máximo 255 caracteres)."; $esError = true;
    } else {
        $conn->begin_transaction();
        try {
            $up = $conn->prepare("UPDATE pagos SET estado_pago = 'Anulado' WHERE estado_pago IN ('Pendiente', 'Rechazado')
                                  AND id_poliza IN (SELECT id_poliza FROM polizas WHERE id_cliente = ? AND estado IN ('Activa','Pendiente'))");
            $up->bind_param("i", $cliente['id_cliente']);
            $up->execute();
            $textoMotivo = $motivos[$motivo] . ($detalle !== '' ? " ($detalle)" : '');
            $bajaPor = (int)$_SESSION['id_usuario'];
            $up = $conn->prepare("UPDATE polizas SET estado = 'Cancelada', motivo_baja = 'baja_cliente', detalle_baja = ?, fecha_baja = CURDATE(), baja_por = ?
                                  WHERE id_cliente = ? AND estado IN ('Activa','Pendiente')");
            $textoPoliza = mb_substr($textoMotivo, 0, 255);
            $up->bind_param("sii", $textoPoliza, $bajaPor, $cliente['id_cliente']);
            $up->execute();
            // El motivo, quién hizo la baja y cuándo quedan guardados en la cuenta del cliente
            $up = $conn->prepare("UPDATE usuarios SET estado = 'Inactivo', motivo_baja = ?, detalle_baja = NULLIF(?, ''), fecha_baja = NOW(), baja_por = ? WHERE id_usuario = ?");
            $up->bind_param("ssii", $motivo, $detalle, $bajaPor, $cliente['id_usuario']);
            $up->execute();
            auditarAdmin($conn, 'BAJA_CLIENTE', "Cliente DNI $dni dado de baja ($vigentes póliza(s) cancelada(s)). Motivo: $textoMotivo");
            $conn->commit();
            $mensaje = "El cliente fue dado de baja y sus pólizas vigentes quedaron canceladas.";
            $cliente = null; $dni = '';
        } catch (Throwable $e) {
            $conn->rollback();
            $mensaje = "No se pudo procesar la baja"; $esError = true;
        }
    }
}

// ---------- Lista de clientes activos (con búsqueda por DNI, póliza o nombre) ----------
$lista = [];
$avisoCuenta = '';
$busquedaCorta = $q !== '' && mb_strlen($q) < 3 && !preg_match('/^[0-9]+$/', $q);
// Nunca se muestra el listado completo de clientes: solo los resultados de una búsqueda
if (!$cliente && $q !== '' && !$busquedaCorta) {
    $sql = "SELECT u.id_usuario AS dni, u.nombre, u.apellido, u.mail,
                   (SELECT COUNT(*) FROM polizas p WHERE p.id_cliente = c.id_cliente AND p.estado IN ('Activa','Pendiente')) AS vigentes
            FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario
            WHERE u.estado = 'Activo'";
    $tipos = ''; $vals = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql .= " AND (CAST(u.id_usuario AS CHAR) LIKE ? OR u.nombre LIKE ? OR u.apellido LIKE ? OR CONCAT(u.apellido, ' ', u.nombre) LIKE ?
                       OR EXISTS (SELECT 1 FROM polizas p WHERE p.id_cliente = c.id_cliente AND p.numero_poliza LIKE ?))";
        $tipos = 'sssss';
        array_push($vals, $like, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY u.apellido, u.nombre LIMIT 15";
    $st = $conn->prepare($sql);
    if ($tipos !== '') $st->bind_param($tipos, ...$vals);
    $st->execute();
    $lista = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    if (!$lista && preg_match('/^[0-9]{7,8}$/', $q)) {
        $n = (int)$q;
        $st = $conn->prepare("SELECT nombre, apellido, estado FROM usuarios WHERE id_usuario = ? AND rol = 'Cliente'");
        $st->bind_param("i", $n);
        $st->execute();
        if (($f = $st->get_result()->fetch_assoc()) && $f['estado'] !== 'Activo') {
            $avisoCuenta = "La cuenta de {$f['nombre']} {$f['apellido']} (DNI $q) ya no está activa.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Baja de cliente</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">BAJA DE CLIENTE</h1>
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

<?php if (!$cliente): ?>
    <form method="GET" action="baja_cliente.php" class="form-cliente">
        <div class="form-group">
            <label>BUSCAR POR DNI, N° DE PÓLIZA O NOMBRE</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456, POL-000123 o Pérez" autocomplete="off">
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

    <?php if ($q === ''): ?>
        <p style="text-align:center;font-weight:bold;">Ingresá el DNI, el número de póliza o el nombre del cliente para buscarlo.</p>
    <?php elseif ($busquedaCorta): ?>
        <p style="text-align:center;font-weight:bold;">Escribí al menos 3 letras para buscar.</p>
    <?php else: ?>
    <div class="perfil-titulo">RESULTADOS PARA «<?= h(mb_strtoupper($q)) ?>» (<?= count($lista) ?>)</div>
    <?php if (!$lista): ?><p style="text-align:center;font-weight:bold;">No hay clientes que coincidan.</p><?php endif; ?>
    <?php if (count($lista) >= 15): ?><p style="text-align:center;font-size:12px;">Se muestran los primeros 15: afiná la búsqueda para ver otros.</p><?php endif; ?>
    <?php foreach ($lista as $c): ?>
    <div class="fila-lista">
        <div class="datos">
            <strong><?= h($c['apellido'] . ', ' . $c['nombre']) ?></strong><br>
            <small>DNI <?= h($c['dni']) ?> · <?= h($c['mail']) ?> · <?= (int)$c['vigentes'] ?> póliza(s) vigente(s)</small>
        </div>
        <a class="btn-fila" href="baja_cliente.php?q=<?= h(urlencode($q)) ?>&dni=<?= h(urlencode($c['dni'])) ?>">SELECCIONAR</a>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

<?php else: ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Nombre:</strong> <?= h($cliente['nombre'] . ' ' . $cliente['apellido']) ?></p>
        <p><strong>DNI:</strong> <?= h($dni) ?></p>
        <p><strong>Mail:</strong> <?= h($cliente['mail']) ?></p>
        <p><strong>Pólizas vigentes:</strong> <?= (int)$vigentes ?></p>
        <?php if ($deuda['cuotas'] > 0): ?>
            <p style="color:#a11;font-weight:bold;">Tiene <?= (int)$deuda['cuotas'] ?> cuota(s) sin pagar por <?= h(dineroAR($deuda['monto'])) ?>. No se puede dar de baja hasta regularizar la deuda.</p>
        <?php else: ?>
            <p style="color:#1b6e2d;font-weight:bold;">Sin deudas pendientes.</p>
            <p style="color:#ff4d4d;font-size:12px;">* Al confirmar, el cliente perderá acceso al sistema y sus pólizas vigentes quedarán canceladas.</p>
        <?php endif; ?>
    </div>
    <form method="POST" action="baja_cliente.php" class="form-cliente" style="margin-top:15px;"
          onsubmit="return confirm('¿Está seguro de dar de baja a este cliente? Se cancelarán sus pólizas vigentes.');">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="dni" value="<?= h($dni) ?>">
        <input type="hidden" name="q" value="<?= h($q) ?>">
        <?php if ($deuda['cuotas'] === 0): ?>
        <div class="form-group" style="width:100%;">
            <label>MOTIVO DE LA BAJA</label>
            <select name="motivo" id="motivo" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;">
                <option value="">Seleccione un motivo...</option>
                <?php foreach ($motivos as $k => $v): ?><option value="<?= h($k) ?>" <?= $k === $motivo ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" id="grupo-detalle" style="width:100%;<?= $motivo === 'otro' ? '' : 'display:none;' ?>">
            <label>¿CUÁL ES EL MOTIVO?</label>
            <textarea name="detalle" id="detalle" rows="3" maxlength="255" placeholder="Contanos el motivo"
                      style="width:100%;box-sizing:border-box;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-family:inherit;"><?= h($detalle) ?></textarea>
        </div>
        <?php endif; ?>
        <div class="form-action">
        <button type="button" class="btn-cancel" onclick="window.location.href='baja_cliente.php?q=<?= h(urlencode($q)) ?>'">VOLVER A LA BÚSQUEDA</button>
        <?php if ($deuda['cuotas'] === 0): ?><button type="submit" name="accion" value="baja" class="btn-danger">CONFIRMAR BAJA</button><?php endif; ?>
        </div>
    </form>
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
