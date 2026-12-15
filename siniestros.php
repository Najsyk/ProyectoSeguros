<?php
include("admin_helper.php");
require_once __DIR__ . "/calcular_prima.php";
requerirRol(['Empleado']);

$q = trim($_GET['q'] ?? $_POST['q'] ?? '');
$cliente = null;
$siniestros = [];
$buscado = false;
$mensaje = '';
$esError = false;

function cantidadSiniestros(mysqli $conn, int $idCliente): int {
    $st = $conn->prepare("SELECT cantidad_siniestros FROM clientes WHERE id_cliente = ?");
    $st->bind_param("i", $idCliente);
    $st->execute();
    return (int)($st->get_result()->fetch_assoc()['cantidad_siniestros'] ?? 0);
}

function buscarCliente(mysqli $conn, string $q): ?array {
    if (preg_match('/^[0-9]{7,8}$/', $q)) {
        $st = $conn->prepare("SELECT c.id_cliente, c.id_usuario, c.cantidad_siniestros, c.localidad, u.nombre, u.apellido, u.estado
                              FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE c.dni = ? OR u.id_usuario = ? LIMIT 1");
        $n = (int)$q;
        $st->bind_param("si", $q, $n);
    } elseif (preg_match('/^POL-[0-9]{6}$/i', $q)) {
        $st = $conn->prepare("SELECT c.id_cliente, c.id_usuario, c.cantidad_siniestros, c.localidad, u.nombre, u.apellido, u.estado
                              FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                              WHERE p.numero_poliza = ? LIMIT 1");
        $up = strtoupper($q);
        $st->bind_param("s", $up);
    } else {
        return null;
    }
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

if ($q !== '') {
    $buscado = true;
    $cliente = buscarCliente($conn, $q);
    if (!$cliente) { $mensaje = "No se encontró ningún cliente con ese DNI o número de póliza."; $esError = true; }
    elseif ($cliente['estado'] !== 'Activo') {
        $mensaje = "La cuenta de {$cliente['nombre']} {$cliente['apellido']} no está activa: no se pueden gestionar siniestros ni realizar acciones con ella.";
        $esError = true; $cliente = null;
    }
}

// ---------- Acciones ----------
if ($cliente && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'resolver') {
        $idS = (int)($_POST['id_siniestro'] ?? 0);
        $nuevo = $_POST['resultado'] ?? '';
        $obs = trim($_POST['observacion'] ?? '');
        if (!in_array($nuevo, ['Aceptado', 'Rechazado'], true)) {
            $mensaje = "Resultado inválido"; $esError = true;
        } else {
            // El trigger trg_siniestros_estado suma el siniestro al historial del cliente al aceptarlo
            $antes = cantidadSiniestros($conn, (int)$cliente['id_cliente']);
            $st = $conn->prepare("UPDATE siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza
                                  SET s.estado = ?, s.observacion = NULLIF(?, '')
                                  WHERE s.id_siniestro = ? AND s.estado = 'Recibido' AND p.id_cliente = ?");
            $st->bind_param("ssii", $nuevo, $obs, $idS, $cliente['id_cliente']);
            $st->execute();
            if ($st->affected_rows > 0) {
                auditarAdmin($conn, 'SINIESTRO_' . strtoupper($nuevo), "Siniestro $idS resuelto: $nuevo");
                $mensaje = "Siniestro $nuevo.";
                if ($nuevo === 'Aceptado') {
                    // Al aceptar, el siniestro suma 1 al historial del cliente (lo hace el trigger; si no está instalado, se hace acá)
                    if (cantidadSiniestros($conn, (int)$cliente['id_cliente']) === $antes) {
                        $inc = $conn->prepare("UPDATE clientes SET cantidad_siniestros = cantidad_siniestros + 1 WHERE id_cliente = ?");
                        $inc->bind_param("i", $cliente['id_cliente']);
                        $inc->execute();
                    }
                    // Recalcula la prima de las pólizas vigentes con el nuevo historial
                    $qq = $conn->prepare("SELECT id_poliza FROM polizas WHERE id_cliente = ? AND estado IN ('Activa','Pendiente')");
                    $qq->bind_param("i", $cliente['id_cliente']);
                    $qq->execute();
                    foreach ($qq->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
                        $idp = (int)$p['id_poliza'];
                        $viejo = ultimaPrima($conn, $idp);
                        $calc = calcularPrima($conn, $idp);
                        if ($calc['ok'] && $viejo) reajustarCuotasPorPrima($conn, $idp, $viejo, 'siniestro aceptado');   // las cuotas siguientes pasan a la prima nueva
                    }
                }
                $cliente = buscarCliente($conn, $q);   // historial actualizado
            } else {
                $mensaje = "Ese siniestro ya fue resuelto."; $esError = true;
            }
        }
    }
}

$pendientes = [];
if (!$cliente && $q === '') {
    $res = $conn->query("SELECT s.id_siniestro, s.fecha_siniestro, s.descripcion, p.numero_poliza, u.id_usuario AS dni, u.nombre, u.apellido
                         FROM siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza
                         JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                         WHERE s.estado = 'Recibido' AND u.estado = 'Activo' ORDER BY s.id_siniestro");
    $pendientes = $res->fetch_all(MYSQLI_ASSOC);
}

if ($cliente) {
    $sql = "SELECT s.id_siniestro, s.fecha_siniestro, s.fecha_denuncia, s.estado, s.descripcion, s.observacion, p.numero_poliza, p.tipo_poliza
            FROM siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza WHERE p.id_cliente = ?";
    if (preg_match('/^POL-[0-9]{6}$/i', $q)) $sql .= " AND p.numero_poliza = ?";
    $sql .= " ORDER BY s.id_siniestro DESC";
    $st = $conn->prepare($sql);
    if (preg_match('/^POL-[0-9]{6}$/i', $q)) { $np = strtoupper($q); $st->bind_param("is", $cliente['id_cliente'], $np); }
    else $st->bind_param("i", $cliente['id_cliente']);
    $st->execute();
    $siniestros = $st->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Siniestros</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">SINIESTROS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:640px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>

    <form method="GET" action="siniestros.php" class="form-cliente">
        <div class="form-group">
            <label>DNI DEL CLIENTE O N° DE PÓLIZA</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456 o POL-000123" required>
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

<?php if (!$cliente && $q === ''): ?>
    <div class="perfil-titulo">SINIESTROS SIN RESOLVER (<?= count($pendientes) ?>)</div>
    <?php if (!$pendientes): ?><p style="text-align:center;font-weight:bold;">No hay siniestros pendientes.</p><?php endif; ?>
    <?php foreach ($pendientes as $s): ?>
    <div class="fila-lista" style="border-left-color:#f39c12;">
        <div class="datos">
            <strong><?= h($s['numero_poliza']) ?></strong> · <?= h($s['apellido'] . ', ' . $s['nombre']) ?> · DNI <?= h($s['dni']) ?><br>
            <small>Ocurrió el <?= h(date('d/m/Y', strtotime($s['fecha_siniestro']))) ?> — <?= h(mb_strimwidth($s['descripcion'], 0, 90, '…')) ?></small>
        </div>
        <a class="btn-fila" href="siniestros.php?q=<?= h(urlencode($s['dni'])) ?>">ABRIR</a>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($cliente): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Cliente:</strong> <?= h($cliente['nombre'] . ' ' . $cliente['apellido']) ?> (DNI <?= h($cliente['id_usuario']) ?>)</p>
        <p><strong>Localidad:</strong> <?= h($cliente['localidad'] ?: '—') ?></p>
    </div>

    <div class="perfil-titulo">SINIESTROS COMUNICADOS</div>
    <?php if (!$siniestros): ?>
        <p style="text-align:center;font-weight:bold;">Sin siniestros.</p>
    <?php endif; ?>
    <?php foreach ($siniestros as $s): ?>
    <div class="info-box" style="display:block;border-left-color:<?= $s['estado'] === 'Recibido' ? '#f39c12' : ($s['estado'] === 'Aceptado' ? '#27ae60' : '#ff4d4d') ?>;margin-bottom:12px;">
        <p><strong><?= h($s['numero_poliza']) ?></strong> · <?= h($s['tipo_poliza']) ?> · <strong><?= h($s['estado']) ?></strong></p>
        <p>Ocurrió el <?= h(date('d/m/Y', strtotime($s['fecha_siniestro']))) ?> · comunicado el <?= h(date('d/m/Y H:i', strtotime($s['fecha_denuncia']))) ?></p>
        <p><?= h($s['descripcion']) ?></p>
        <?php if ($s['observacion']): ?><p><strong>Observación:</strong> <?= h($s['observacion']) ?></p><?php endif; ?>
        <?php if ($s['estado'] === 'Recibido'): ?>
        <form method="POST" action="siniestros.php" style="margin-top:8px;">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="q" value="<?= h($q) ?>">
            <input type="hidden" name="accion" value="resolver">
            <input type="hidden" name="id_siniestro" value="<?= (int)$s['id_siniestro'] ?>">
            <input type="text" name="observacion" maxlength="255" placeholder="Observación (opcional)" style="margin:0 0 8px;">
            <div class="form-action" style="margin-top:0;">
                <button type="submit" name="resultado" value="Rechazado" class="btn-danger">RECHAZAR</button>
                <button type="submit" name="resultado" value="Aceptado" class="btn-submit">ACEPTAR</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Siniestros aceptados:</strong> <?= (int)$cliente['cantidad_siniestros'] ?></p>
    </div>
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
