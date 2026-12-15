<?php
session_start();
include("conexion.php");
require_once __DIR__ . "/calcular_prima.php";
require_once __DIR__ . "/sesion_helper.php";

// Permite el paso solo a los roles indicados.
// Sin sesión -> login. Con sesión pero rol no permitido -> a su propio inicio.
// Con $json=true responde 401/403 en JSON en vez de redirigir.
// El estado de la cuenta y su rol se verifican en la base en cada pedido (ver sesion_helper.php).
function requerirRol(array $roles, bool $json = false): void {
    global $conn;
    // El estado y el rol se verifican en la base en cada pedido: una cuenta dada de baja pierde el acceso en el acto
    $sinSesion = !validarSesionActual($conn);
    if (!$sinSesion && in_array($_SESSION['rol'] ?? '', $roles, true)) return;

    if ($json) {
        http_response_code($sinSesion ? 401 : 403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'mensaje' => 'Sin permiso']);
    } else {
        header("Location: " . ($sinSesion ? "index.html" : "inicio.php"));
    }
    exit;
}

function requerirAdmin(): void {
    requerirRol(['Administrador']);
}

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrfCheck(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        die("Solicitud inválida");
    }
}

function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function auditarAdmin(mysqli $conn, string $accion, string $detalle): void {
    $stmt = $conn->prepare("INSERT INTO auditoria (id_usuario, accion, fecha_hora, detalle) VALUES (?, ?, NOW(), ?)");
    $stmt->bind_param("iss", $_SESSION['id_usuario'], $accion, $detalle);
    $stmt->execute();
}

// Deuda de una póliza: cuotas rechazadas o pendientes ya vencidas
function deudaPoliza(mysqli $conn, int $idPoliza): array {
    $stmt = $conn->prepare("SELECT COUNT(*) AS cuotas, COALESCE(SUM(monto), 0) AS monto FROM pagos
                            WHERE id_poliza = ? AND (estado_pago = 'Rechazado' OR (estado_pago = 'Pendiente' AND fecha_pago < CURDATE()))");
    $stmt->bind_param("i", $idPoliza);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    return ['cuotas' => (int)$r['cuotas'], 'monto' => (float)$r['monto']];
}

function dineroAR($n): string {
    return '$ ' . number_format((float)$n, 2, ',', '.');
}

// Filtros de período de los informes. Devuelve [desde, hasta, etiqueta] (desde y hasta pueden ser null = sin límite).
// periodo: dia (fecha), mes (mes = AAAA-MM), anio (anio) o rango (desde, hasta)
function rangoPeriodo(array $g): array {
    $esFecha = fn($f) => is_string($f) && ($d = DateTime::createFromFormat('Y-m-d', $f)) && $d->format('Y-m-d') === $f;
    switch ($g['periodo'] ?? 'todos') {
        case 'dia':
            $f = $g['fecha'] ?? '';
            if ($esFecha($f)) return [$f, $f, 'día ' . date('d/m/Y', strtotime($f))];
            break;
        case 'mes':
            $m = $g['mes'] ?? '';
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) return [$m . '-01', date('Y-m-t', strtotime($m . '-01')), 'mes ' . substr($m, 5) . '/' . substr($m, 0, 4)];
            break;
        case 'anio':
            $a = $g['anio'] ?? '';
            if (preg_match('/^\d{4}$/', (string)$a)) return ["$a-01-01", "$a-12-31", "año $a"];
            break;
        case 'rango':
            $d1 = $g['desde'] ?? ''; $d2 = $g['hasta'] ?? '';
            if ($esFecha($d1) && $esFecha($d2) && $d1 <= $d2) return [$d1, $d2, 'del ' . date('d/m/Y', strtotime($d1)) . ' al ' . date('d/m/Y', strtotime($d2))];
            break;
    }
    return [null, null, 'todos los períodos'];
}

// Controles del filtro por período (día, mes, año o rango). Se usa dentro de un <form> que envía por GET.
function filtroPeriodo(array $g): void {
    $p = $g['periodo'] ?? 'todos';
    $op = ['todos' => 'Todos los períodos', 'dia' => 'Un día', 'mes' => 'Un mes', 'anio' => 'Un año', 'rango' => 'Rango de fechas'];
    ?>
    <div class="filtro-periodo">
        <div class="form-group">
            <label>PERÍODO</label>
            <select name="periodo" class="sel-periodo" style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;">
                <?php foreach ($op as $k => $v): ?><option value="<?= $k ?>" <?= $p === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" data-p="dia"><label>DÍA</label><input type="date" name="fecha" value="<?= h($g['fecha'] ?? '') ?>"></div>
        <div class="form-group" data-p="mes"><label>MES</label><input type="month" name="mes" value="<?= h($g['mes'] ?? '') ?>"></div>
        <div class="form-group" data-p="anio"><label>AÑO</label><input type="number" name="anio" min="2000" max="2100" step="1" value="<?= h($g['anio'] ?? date('Y')) ?>"></div>
        <div class="form-group" data-p="rango"><label>DESDE</label><input type="date" name="desde" value="<?= h($g['desde'] ?? '') ?>"></div>
        <div class="form-group" data-p="rango"><label>HASTA</label><input type="date" name="hasta" value="<?= h($g['hasta'] ?? '') ?>"></div>
    </div>
    <script>
    (function () {
        var cont = document.currentScript.previousElementSibling;
        var sel = cont.querySelector('.sel-periodo');
        function mostrar() {
            cont.querySelectorAll('[data-p]').forEach(function (d) { d.style.display = d.dataset.p === sel.value ? '' : 'none'; });
        }
        sel.addEventListener('change', mostrar);
        mostrar();
    })();
    </script>
    <?php
}

// Baja automática de pólizas vencidas al navegar con sesión iniciada
if (!empty($_SESSION['id_usuario'])) vencerPolizas($conn);

// Rangos de la pantalla "Pólizas por vencer": próximos días (futuro) o ya vencidas (últimos 6 meses, último año, histórico)
const RANGOS_VENCIMIENTO = [
    'prox15' => 'Próximos 15 días', 'prox30' => 'Próximos 30 días', 'prox60' => 'Próximos 60 días', 'prox90' => 'Próximos 90 días',
    'ult6m' => 'Últimos 6 meses (ya vencidas)', 'ult1a' => 'Último año (ya vencidas)', 'historico' => 'Histórico (todas las que tuvieron vigencia)',
];

function consultaVencimientos(mysqli $conn, string $rango): array {
    if (!isset(RANGOS_VENCIMIENTO[$rango])) $rango = 'prox30';
    $hoy = date('Y-m-d');
    $futuro = str_starts_with($rango, 'prox');
    $desde = $hasta = null;
    if ($futuro) { $desde = $hoy; $hasta = date('Y-m-d', strtotime($hoy . ' +' . (int)substr($rango, 4) . ' days')); }
    elseif ($rango === 'ult6m') { $desde = date('Y-m-d', strtotime($hoy . ' -6 months')); $hasta = date('Y-m-d', strtotime($hoy . ' -1 day')); }
    elseif ($rango === 'ult1a') { $desde = date('Y-m-d', strtotime($hoy . ' -1 year')); $hasta = date('Y-m-d', strtotime($hoy . ' -1 day')); }

    // Solo pólizas que llegaron a estar vigentes (tuvieron un pago registrado)
    $sql = "SELECT p.numero_poliza, p.tipo_poliza, p.estado, p.fecha_vencimiento, p.fecha_solicitud_baja,
                   DATEDIFF(p.fecha_vencimiento, CURDATE()) AS faltan,
                   u.id_usuario AS dni, u.nombre, u.apellido, u.mail, u.estado AS estado_cuenta, c.celular
            FROM polizas p
            JOIN clientes c ON c.id_cliente = p.id_cliente
            JOIN usuarios u ON u.id_usuario = c.id_usuario
            WHERE p.fecha_vencimiento IS NOT NULL
              AND EXISTS (SELECT 1 FROM pagos g WHERE g.id_poliza = p.id_poliza AND g.estado_pago = 'Confirmado')";
    $tipos = ''; $vals = [];
    if ($futuro) $sql .= " AND p.estado = 'Activa' AND u.estado = 'Activo'";
    if ($desde) { $sql .= " AND p.fecha_vencimiento >= ?"; $tipos .= 's'; $vals[] = $desde; }
    if ($hasta) { $sql .= " AND p.fecha_vencimiento <= ?"; $tipos .= 's'; $vals[] = $hasta; }
    $sql .= " ORDER BY p.fecha_vencimiento " . ($futuro ? 'ASC' : 'DESC') . ", p.numero_poliza ASC";
    $st = $conn->prepare($sql);
    if ($tipos !== '') $st->bind_param($tipos, ...$vals);
    $st->execute();
    return ['filas' => $st->get_result()->fetch_all(MYSQLI_ASSOC), 'rango' => $rango, 'etiqueta' => RANGOS_VENCIMIENTO[$rango], 'futuro' => $futuro];
}

// ---------------------------------------------------------------------------
// Autenticación del cliente por el empleado
// Para modificar la cuenta o las pólizas de un cliente, el empleado tiene que comprobar que quien está del otro lado es el titular:
// el sistema le manda un código de 6 dígitos al correo registrado del cliente y el empleado lo ingresa (autenticar_cliente.php).
// La comprobación vale AUTH_CLIENTE_MINUTOS para ese cliente en esa sesión.
// ---------------------------------------------------------------------------
const AUTH_CLIENTE_MINUTOS = 15;

function clienteAutenticado(int $dni): bool {
    return ($_SESSION['auth_cliente'][$dni] ?? 0) > time();
}

// Si el usuario es un empleado y todavía no autenticó a ese cliente, lo lleva a autenticar_cliente.php y vuelve a esta misma pantalla.
function requerirAutenticacionCliente(int $dni, ?string $volver = null): void {
    if (($_SESSION['rol'] ?? '') !== 'Empleado' || clienteAutenticado($dni)) return;
    $volver = $volver ?? basename($_SERVER['SCRIPT_NAME']) . (($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SERVER['QUERY_STRING'])) ? '?' . $_SERVER['QUERY_STRING'] : '');
    header("Location: autenticar_cliente.php?dni=" . $dni . "&volver=" . urlencode($volver));
    exit;
}

// Versión para los endpoints que devuelven JSON o scripts que reciben un POST: corta con un error en vez de redirigir
function exigirAutenticacionCliente(int $dni): void {
    if (($_SESSION['rol'] ?? '') !== 'Empleado' || clienteAutenticado($dni)) return;
    http_response_code(403);
    echo h("Falta autenticar al cliente (código enviado a su correo). Volvé a la pantalla anterior y autenticalo.");
    exit;
}

// Datos que el cliente cargó en la consulta de póliza, para precargar el formulario cuando toca «Editar datos» en el resumen (?editar=1).
function prefillConsulta(string $tipo): ?array {
    if (empty($_GET['editar']) || ($_SESSION['rol'] ?? '') !== 'Cliente') return null;
    $c = $_SESSION['consulta'] ?? null;
    return ($c && $c['tipo'] === $tipo && !empty($c['post'])) ? $c['post'] : null;
}

// Marca y modelo del bien asegurado de una póliza (autos, motos, bicicletas y bienes personales), para mostrarlos en las búsquedas del empleado.
// Uso: SELECT p.*, ... SQL_BIEN_COLS FROM polizas p ... SQL_BIEN_JOINS   y   marcaModelo($fila)  ->  "BAJAJ - NS160"
const SQL_BIEN_JOINS = " LEFT JOIN poliza_auto bx_a ON bx_a.id_poliza = p.id_poliza LEFT JOIN poliza_moto bx_m ON bx_m.id_poliza = p.id_poliza
                         LEFT JOIN poliza_bici bx_b ON bx_b.id_poliza = p.id_poliza LEFT JOIN poliza_bienespersonales bx_p ON bx_p.id_poliza = p.id_poliza ";
const SQL_BIEN_COLS = ", COALESCE(bx_a.marca, bx_m.marca, bx_b.marca, bx_p.marca) AS marca_bien, COALESCE(bx_a.modelo, bx_m.modelo, bx_b.modelo, bx_p.modelo) AS modelo_bien ";

function marcaModelo(array $fila): string {
    $m = trim((string)($fila['marca_bien'] ?? '')); $mo = trim((string)($fila['modelo_bien'] ?? ''));
    return mb_strtoupper(trim($m . ($m !== '' && $mo !== '' ? ' - ' : '') . $mo), 'UTF-8');   // siempre en mayúsculas
}
// Datos de una cotización del empleado que llegan por URL para precargar el alta de póliza (solo claves permitidas)
function prefillDesdeGet(array $claves): ?array {
    if (($_SESSION['rol'] ?? '') !== 'Empleado') return null;
    $o = [];
    foreach ($claves as $k) if (isset($_GET[$k]) && is_string($_GET[$k]) && $_GET[$k] !== '') $o[$k] = mb_substr(trim($_GET[$k]), 0, 150);
    return $o ?: null;
}
?>

