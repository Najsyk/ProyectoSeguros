<?php
// Catálogo de marcas y modelos (administrador): autos, motos, bicicletas y bienes personales en UNA sola pantalla.
// Permite: buscar un modelo (menús en cascada) y modificar su valor, agregar solo una marca, y agregar un modelo a una marca ya existente.
// En bienes personales también se pueden agregar tipos de bien y categorías. No se muestra ningún listado general.
include("admin_helper.php");
requerirRol(['Administrador']);

const TIPOS_CATALOGO = ['Auto' => 'Autos', 'Moto' => 'Motos', 'Bicicleta' => 'Bicicletas', 'Bienes personales' => 'Bienes personales'];
const TIPOS_BICI_ADMIN = ['montaña', 'urbana', 'ruta', 'gravel', 'plegable', 'bmx', 'electrica', 'infantil', 'paseo', 'hibrida', 'pista', 'triatlon'];

$esPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$src = $esPost ? $_POST : $_GET;
$tipo = $src['tipo'] ?? 'Auto';
if (!isset(TIPOS_CATALOGO[$tipo])) $tipo = 'Auto';
$esBici = $tipo === 'Bicicleta';
$esBien = $tipo === 'Bienes personales';
$esVeh  = !$esBici && !$esBien;

// Selección actual (cada nivel se valida contra el anterior más abajo)
$sel = ['categoria' => (int)($src['categoria'] ?? 0), 'tipo_bien' => (int)($src['tipo_bien'] ?? 0),
        'marca' => trim((string)($src['marca'] ?? '')), 'sel_modelo' => trim((string)($src['sel_modelo'] ?? ''))];

function irA(string $tipo, array $sel, string $msg, bool $error = false, bool $abrir = false): void {
    $_SESSION['flash_cat'] = [$msg, $error];
    $q = ['tipo' => $tipo] + array_filter($sel, fn($v) => $v !== '' && $v !== 0 && $v !== null);
    if ($abrir) $q['abrir'] = 1;
    header('Location: modificar_valores.php?' . http_build_query($q));
    exit;
}

function valorValido($v): float {
    if (!is_numeric($v) || (float)$v <= 0 || (float)$v > 9999999999) throw new RuntimeException("El valor tiene que ser un número mayor a 0.");
    return (float)$v;
}

function nombreMarcaValido(string $m): string {
    $m = mayus($m);
    if (mb_strlen($m) < 2 || mb_strlen($m) > 60 || !preg_match('/^[\p{L}\p{N} .&\'\-]+$/u', $m)) {
        throw new RuntimeException("Escribí el nombre de la marca (2 a 60 caracteres, solo letras, números, espacios y guiones).");
    }
    return $m;
}

// Marcas de un tipo de bien: las que tienen modelos más las que se cargaron solas (tabla marcas_bien)
function marcasBienAdmin(mysqli $conn, int $idTipo): array {
    try {
        $st = $conn->prepare("SELECT marca FROM modelos_bien WHERE id_tipo = ? UNION SELECT marca FROM marcas_bien WHERE id_tipo = ? ORDER BY marca");
        $st->bind_param("ii", $idTipo, $idTipo);
    } catch (Throwable $e) {   // sin la tabla marcas_bien (migración pendiente)
        $st = $conn->prepare("SELECT DISTINCT marca FROM modelos_bien WHERE id_tipo = ? ORDER BY marca");
        $st->bind_param("i", $idTipo);
    }
    $st->execute();
    return array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'marca');
}

function todasMarcasBien(mysqli $conn): array {
    try { $r = $conn->query("SELECT marca FROM modelos_bien UNION SELECT marca FROM marcas_bien ORDER BY marca"); }
    catch (Throwable $e) { $r = $conn->query("SELECT DISTINCT marca FROM modelos_bien ORDER BY marca"); }
    return array_column($r->fetch_all(MYSQLI_ASSOC), 'marca');
}

// ---------------------------------------------------------------------------
// Acciones
// ---------------------------------------------------------------------------
if ($esPost) {
    csrfCheck();
    $accion = $_POST['accion'] ?? '';
    $esAgregar = in_array($accion, ['agregar_marca', 'agregar_modelo', 'agregar_tipo', 'agregar_categoria'], true);
    try {
        if ($accion === 'guardar') {                                   // modificar el nombre y/o el valor de un modelo ya cargado
            $val = valorValido($_POST['valor'] ?? '');
            $idM = (int)($_POST['id_modelo'] ?? 0);
            $nombreIn = trim((string)($_POST['nombre_modelo'] ?? ''));
            $maxNom = $esBien ? 150 : 100;
            if ($nombreIn === '' || mb_strlen($nombreIn) > $maxNom) throw new RuntimeException("Escribí el nombre del modelo (hasta $maxNom caracteres).");

            // Datos actuales del modelo
            if ($esVeh) { $st = $conn->prepare("SELECT marca, modelo FROM modelos_vehiculo WHERE id_modelo = ? AND tipo = ?"); $st->bind_param("is", $idM, $tipo); }
            else { $tabla = $esBien ? 'modelos_bien' : 'modelos_bicicleta'; $st = $conn->prepare("SELECT modelo FROM $tabla WHERE id_modelo = ?"); $st->bind_param("i", $idM); }
            $st->execute();
            $actual = $st->get_result()->fetch_assoc();
            if (!$actual) throw new RuntimeException("No se encontró el modelo.");
            // Si el nombre no se tocó se deja tal cual; si se cambió, se guarda en mayúsculas como el resto de los modelos nuevos
            $nuevoNombre = ($nombreIn === $actual['modelo']) ? $actual['modelo'] : mayus($nombreIn);
            $cambioNombre = $nuevoNombre !== $actual['modelo'];

            $fuente = "'Carga manual (administración)'";
            if ($esBien)      $sql = "UPDATE modelos_bien SET fecha_actualizacion = IF(precio_referencia <> ?, NOW(), fecha_actualizacion), fuente = IF(precio_referencia <> ?, $fuente, fuente), precio_referencia = ? WHERE id_modelo = ?";
            elseif ($esBici)  $sql = "UPDATE modelos_bicicleta SET fecha_actualizacion = IF(precio_referencia <> ?, NOW(), fecha_actualizacion), fuente = IF(precio_referencia <> ?, $fuente, fuente), precio_referencia = ? WHERE id_modelo = ?";
            else              $sql = "UPDATE modelos_vehiculo SET fecha_actualizacion = IF(valor_0km <> ?, NOW(), fecha_actualizacion), fuente = IF(valor_0km <> ?, $fuente, fuente), valor_0km = ? WHERE id_modelo = ? AND tipo = ?";

            $conn->begin_transaction();
            try {
                if ($cambioNombre) {
                    if ($esVeh) {
                        $un = $conn->prepare("UPDATE modelos_vehiculo SET modelo = ? WHERE id_modelo = ? AND tipo = ?");
                        $un->bind_param("sis", $nuevoNombre, $idM, $tipo);
                        $un->execute();
                        // Las pólizas de autos y motos buscan el valor por marca + modelo: se actualiza el nombre en ellas para que sigan valuándose
                        $tp = $tipo === 'Auto' ? 'poliza_auto' : 'poliza_moto';
                        $up2 = $conn->prepare("UPDATE $tp SET modelo = ? WHERE marca = ? AND modelo = ?");
                        $up2->bind_param("sss", $nuevoNombre, $actual['marca'], $actual['modelo']);
                        $up2->execute();
                    } else {
                        $un = $conn->prepare("UPDATE " . ($esBien ? 'modelos_bien' : 'modelos_bicicleta') . " SET modelo = ? WHERE id_modelo = ?");
                        $un->bind_param("si", $nuevoNombre, $idM);
                        $un->execute();
                    }
                }
                $up = $conn->prepare($sql);
                if ($esVeh) $up->bind_param("dddis", $val, $val, $val, $idM, $tipo); else $up->bind_param("dddi", $val, $val, $val, $idM);
                $up->execute();
                $cambioValor = $up->affected_rows > 0;
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                throw $e;
            }
            auditarAdmin($conn, 'CATALOGO_VALORES', "Modelo id $idM ($tipo) actualizado" . ($cambioNombre ? ": nombre '{$actual['modelo']}' -> '$nuevoNombre'" : '') . ($cambioValor ? '; valor modificado' : ''));
            if ($esVeh && $cambioNombre) $sel['sel_modelo'] = $nuevoNombre;   // en autos y motos el modelo se identifica por su nombre
            $msg = ($cambioNombre && $cambioValor) ? "Nombre y valor guardados." : ($cambioNombre ? "Nombre del modelo guardado." : ($cambioValor ? "Valor guardado." : "No hubo cambios."));
            irA($tipo, $sel, $msg);

        } elseif ($accion === 'estado' && ($esBici || $esBien)) {      // activar / desactivar un modelo
            $idM = (int)($_POST['id_modelo'] ?? 0);
            $tabla = $esBien ? 'modelos_bien' : 'modelos_bicicleta';
            $up = $conn->prepare("UPDATE $tabla SET estado = IF(estado = 'Activo', 'Inactivo', 'Activo') WHERE id_modelo = ?");
            $up->bind_param("i", $idM);
            $up->execute();
            auditarAdmin($conn, 'CATALOGO_ESTADO', "Modelo id $idM ($tipo): se cambió el estado (activo/inactivo)");
            irA($tipo, $sel, "Estado actualizado. Un modelo inactivo deja de ofrecerse en el alta, pero las pólizas existentes lo conservan.");

        } elseif ($accion === 'agregar_marca') {                       // solo una marca (sin modelos)
            $nombre = nombreMarcaValido($_POST['n_marca'] ?? '');
            if ($esBien) {
                $t = (int)($_POST['n_tipo_bien'] ?? 0);
                $st = $conn->prepare("SELECT id_categoria FROM tipos_bien WHERE id_tipo = ?");
                $st->bind_param("i", $t); $st->execute();
                $fila = $st->get_result()->fetch_assoc();
                if (!$fila) throw new RuntimeException("Elegí el tipo de bien al que pertenece la marca.");
                if (in_array(mb_strtoupper($nombre), array_map('mb_strtoupper', marcasBienAdmin($conn, $t)), true)) throw new RuntimeException("Esa marca ya existe para ese tipo de bien.");
                $ins = $conn->prepare("INSERT INTO marcas_bien (id_tipo, marca) VALUES (?, ?)");
                $ins->bind_param("is", $t, $nombre); $ins->execute();
                $sel = ['categoria' => (int)$fila['id_categoria'], 'tipo_bien' => $t, 'marca' => $nombre, 'sel_modelo' => ''];
            } else {
                $st = $conn->prepare("SELECT 1 FROM marcas WHERE tipo = ? AND nombre = ?");
                $st->bind_param("ss", $tipo, $nombre); $st->execute();
                if ($st->get_result()->fetch_row()) throw new RuntimeException("Esa marca ya existe.");
                $ins = $conn->prepare("INSERT INTO marcas (tipo, nombre) VALUES (?, ?)");
                $ins->bind_param("ss", $tipo, $nombre); $ins->execute();
                $sel = ['categoria' => 0, 'tipo_bien' => 0, 'marca' => $nombre, 'sel_modelo' => ''];
            }
            auditarAdmin($conn, 'CATALOGO_MARCA', "Marca agregada ($tipo): $nombre");
            irA($tipo, $sel, "Marca agregada: $nombre. Ahora podés agregarle modelos.");

        } elseif ($accion === 'agregar_modelo') {                      // un modelo para una marca ya existente
            $modelo = mayus($_POST['n_modelo'] ?? '');
            if ($modelo === '' || mb_strlen($modelo) > 150) throw new RuntimeException("Escribí el nombre del modelo (hasta 150 caracteres).");
            $val = valorValido($_POST['n_valor'] ?? '');
            $marcaIn = trim($_POST['n_marca'] ?? '');
            if ($esBien) {
                $t = (int)($_POST['n_tipo_bien'] ?? 0);
                $st = $conn->prepare("SELECT id_categoria FROM tipos_bien WHERE id_tipo = ?");
                $st->bind_param("i", $t); $st->execute();
                $fila = $st->get_result()->fetch_assoc();
                if (!$fila) throw new RuntimeException("Elegí el tipo de bien.");
                $canon = null;
                foreach (marcasBienAdmin($conn, $t) as $m) if (mb_strtoupper($m) === mb_strtoupper($marcaIn)) $canon = $m;
                if ($canon === null) throw new RuntimeException("Elegí una marca que ya exista para ese tipo de bien. Para una marca nueva usá «Agregar marca».");
                $ins = $conn->prepare("INSERT INTO modelos_bien (id_tipo, marca, modelo, precio_referencia, fuente) VALUES (?, ?, ?, ?, 'Carga manual (administración)')");
                $ins->bind_param("issd", $t, $canon, $modelo, $val); $ins->execute();
                $sel = ['categoria' => (int)$fila['id_categoria'], 'tipo_bien' => $t, 'marca' => $canon, 'sel_modelo' => (string)$conn->insert_id];
            } else {
                $st = $conn->prepare("SELECT nombre FROM marcas WHERE tipo = ? AND nombre = ?");
                $st->bind_param("ss", $tipo, $marcaIn); $st->execute();
                $fila = $st->get_result()->fetch_assoc();
                if (!$fila) throw new RuntimeException("Elegí una marca de la lista. Para una marca nueva usá «Agregar marca».");
                $canon = $fila['nombre'];
                if ($esBici) {
                    $tb = $_POST['n_tipo_bici'] ?? 'urbana'; $rod = $_POST['n_rodado'] ?? '26'; $mat = $_POST['n_material'] ?? 'aluminio'; $an = (int)($_POST['n_anio'] ?? date('Y'));
                    if (!in_array($tb, TIPOS_BICI_ADMIN, true)) throw new RuntimeException("Tipo de bicicleta inválido.");
                    if (!is_numeric($rod) || $rod < 10 || $rod > 40) throw new RuntimeException("Rodado inválido (entre 10 y 40).");
                    if (!in_array($mat, ['acero', 'aluminio', 'carbono', 'otro'], true)) throw new RuntimeException("Material inválido.");
                    if ($an < 1980 || $an > (int)date('Y') + 1) throw new RuntimeException("Año del modelo inválido.");
                    $rod = (float)$rod;
                    $ins = $conn->prepare("INSERT INTO modelos_bicicleta (id_marca, modelo, tipo, rodado, material, anio_modelo, precio_referencia, fuente)
                                           SELECT id_marca, ?, ?, ?, ?, ?, ?, 'Carga manual (administración)' FROM marcas WHERE tipo = 'Bicicleta' AND nombre = ?");
                    $ins->bind_param("ssdsids", $modelo, $tb, $rod, $mat, $an, $val, $canon); $ins->execute();
                    $sel = ['categoria' => 0, 'tipo_bien' => 0, 'marca' => $canon, 'sel_modelo' => (string)$conn->insert_id];
                } else {
                    $ins = $conn->prepare("INSERT INTO modelos_vehiculo (tipo, marca, modelo, valor_0km, fuente) VALUES (?, ?, ?, ?, 'Carga manual (administración)')");
                    $ins->bind_param("sssd", $tipo, $canon, $modelo, $val); $ins->execute();
                    $sel = ['categoria' => 0, 'tipo_bien' => 0, 'marca' => $canon, 'sel_modelo' => $modelo];
                }
            }
            auditarAdmin($conn, 'CATALOGO_MODELO', "Modelo agregado ($tipo): $canon $modelo");
            irA($tipo, $sel, "Modelo agregado: $canon $modelo.");

        } elseif ($accion === 'agregar_tipo' && $esBien) {
            $cat = (int)($_POST['n_categoria'] ?? 0);
            $nombre = trim($_POST['n_nombre'] ?? '');
            if ($cat <= 0 || mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100) throw new RuntimeException("Elegí la categoría y escribí el nombre del tipo (2 a 100 caracteres).");
            $ins = $conn->prepare("INSERT INTO tipos_bien (id_categoria, nombre, orden) SELECT ?, ?, COALESCE(MAX(orden), 0) + 1 FROM tipos_bien WHERE id_categoria = ?");
            $ins->bind_param("isi", $cat, $nombre, $cat); $ins->execute();
            auditarAdmin($conn, 'CATALOGO_BIENES', "Tipo de bien agregado: $nombre");
            irA($tipo, ['categoria' => $cat, 'tipo_bien' => (int)$conn->insert_id, 'marca' => '', 'sel_modelo' => ''], "Tipo de bien agregado: $nombre.");

        } elseif ($accion === 'agregar_categoria' && $esBien) {
            $nombre = trim($_POST['n_nombre'] ?? '');
            if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 80) throw new RuntimeException("Escribí el nombre de la categoría (2 a 80 caracteres).");
            $ins = $conn->prepare("INSERT INTO categorias_bien (nombre, orden) SELECT ?, COALESCE(MAX(orden), 0) + 1 FROM categorias_bien");
            $ins->bind_param("s", $nombre); $ins->execute();
            auditarAdmin($conn, 'CATALOGO_BIENES', "Categoría de bien agregada: $nombre");
            irA($tipo, ['categoria' => (int)$conn->insert_id, 'tipo_bien' => 0, 'marca' => '', 'sel_modelo' => ''], "Categoría agregada: $nombre. Agregale al menos un tipo de bien.");
        }
    } catch (mysqli_sql_exception $e) {
        $m = (int)$e->getCode() === 1062 ? "Ya existe ese registro." : ((int)$e->getCode() === 1146 ? "Falta aplicar la migración de la base de datos (tabla marcas_bien)." : "No se pudo guardar.");
        irA($tipo, $sel, $m, true, $esAgregar);
    } catch (RuntimeException $e) {
        irA($tipo, $sel, $e->getMessage(), true, $esAgregar);
    }
    irA($tipo, $sel, "Acción no válida.", true);
}

$flash = $_SESSION['flash_cat'] ?? null;
unset($_SESSION['flash_cat']);
$abrirAgregar = isset($_GET['abrir']);

// ---------------------------------------------------------------------------
// Datos de la pantalla
// ---------------------------------------------------------------------------
$categorias = $tipos = $marcas = $modelos = [];
$enc = null;   // modelo encontrado: id, nombre, valor, fecha, fuente, estado, detalle

if ($esBien) {
    $categorias = $conn->query("SELECT id_categoria, nombre FROM categorias_bien ORDER BY orden, nombre")->fetch_all(MYSQLI_ASSOC);
    if ($sel['categoria'] > 0) {
        $st = $conn->prepare("SELECT id_tipo, nombre FROM tipos_bien WHERE id_categoria = ? ORDER BY orden, nombre");
        $st->bind_param("i", $sel['categoria']); $st->execute();
        $tipos = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (!in_array($sel['tipo_bien'], array_map('intval', array_column($tipos, 'id_tipo')), true)) { $sel['tipo_bien'] = 0; $sel['marca'] = ''; $sel['sel_modelo'] = ''; }
    if ($sel['tipo_bien'] > 0) $marcas = marcasBienAdmin($conn, $sel['tipo_bien']);
    if (!in_array($sel['marca'], $marcas, true)) { $sel['marca'] = ''; $sel['sel_modelo'] = ''; }
    if ($sel['marca'] !== '') {
        $modelos = modelosBien($conn, $sel['tipo_bien'], $sel['marca'], false);
        foreach ($modelos as $m) if ((string)$m['id_modelo'] === $sel['sel_modelo']) {
            $enc = ['id' => (int)$m['id_modelo'], 'nombre' => $m['marca'] . ' ' . $m['modelo'], 'modelo' => $m['modelo'], 'valor' => $m['precio_referencia'], 'fecha' => $m['fecha_actualizacion'],
                    'fuente' => $m['fuente'], 'estado' => $m['estado'], 'detalle' => ''];
        }
    }
} else {
    $st = $conn->prepare("SELECT nombre FROM marcas WHERE tipo = ? AND nombre <> 'Otra' ORDER BY nombre");
    $st->bind_param("s", $tipo); $st->execute();
    $marcas = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'nombre');
    if (!in_array($sel['marca'], $marcas, true)) { $sel['marca'] = ''; $sel['sel_modelo'] = ''; }
    if ($sel['marca'] !== '') {
        if ($esBici) {
            $modelos = modelosBicicleta($conn, $sel['marca'], false);
            foreach ($modelos as $m) if ((string)$m['id_modelo'] === $sel['sel_modelo']) {
                $enc = ['id' => (int)$m['id_modelo'], 'nombre' => $sel['marca'] . ' ' . $m['modelo'], 'modelo' => $m['modelo'], 'valor' => $m['precio_referencia'], 'fecha' => $m['fecha_actualizacion'], 'fuente' => $m['fuente'],
                        'estado' => $m['estado'], 'detalle' => ucfirst($m['tipo']) . ' · rodado ' . (float)$m['rodado'] . ' · ' . $m['material'] . ' · modelo ' . (int)$m['anio_modelo']];
            }
        } else {
            $modelos = listaModelos($conn, $tipo, $sel['marca']);
            if ($sel['sel_modelo'] !== '') {
                $st = $conn->prepare("SELECT id_modelo, marca, modelo, valor_0km, fecha_actualizacion, fuente FROM modelos_vehiculo WHERE tipo = ? AND marca = ? AND modelo = ?");
                $st->bind_param("sss", $tipo, $sel['marca'], $sel['sel_modelo']); $st->execute();
                if ($m = $st->get_result()->fetch_assoc()) {
                    $enc = ['id' => (int)$m['id_modelo'], 'nombre' => $m['marca'] . ' ' . $m['modelo'], 'modelo' => $m['modelo'], 'valor' => $m['valor_0km'], 'fecha' => $m['fecha_actualizacion'], 'fuente' => $m['fuente'], 'estado' => null, 'detalle' => 'Valor 0 km'];
                }
            }
        }
    }
}
if (!$enc) $sel['sel_modelo'] = '';

$todosTipos = $esBien ? $conn->query("SELECT t.id_tipo, t.nombre, c.nombre AS categoria FROM tipos_bien t JOIN categorias_bien c ON c.id_categoria = t.id_categoria ORDER BY c.orden, t.orden")->fetch_all(MYSQLI_ASSOC) : [];
$todasMarcas = $esBien ? todasMarcasBien($conn) : $marcas;
// Bienes personales: marcas de cada tipo de bien, para que «Agregar modelo» ofrezca solo las del tipo elegido
$marcasPorTipo = [];
if ($esBien) foreach ($todosTipos as $t) $marcasPorTipo[(string)$t['id_tipo']] = marcasBienAdmin($conn, (int)$t['id_tipo']);
$listaMarcasModelo = $esBien ? ($sel['tipo_bien'] ? ($marcasPorTipo[(string)$sel['tipo_bien']] ?? []) : []) : $todasMarcas;
$estiloSel = 'width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;';

function camposComunes(string $accion, string $tipo, array $sel): void {
    echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="tipo" value="' . h($tipo) . '"><input type="hidden" name="accion" value="' . h($accion) . '">';
    foreach ($sel as $k => $v) echo '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
}

function selectTipoBien(array $todosTipos, string $nombre, int $actual, string $estilo): void { ?>
    <select name="<?= h($nombre) ?>" required style="<?= $estilo ?>">
        <option value="" disabled <?= $actual ? '' : 'selected' ?>>Seleccionar</option>
        <?php $ult = ''; foreach ($todosTipos as $t): if ($t['categoria'] !== $ult): if ($ult !== '') echo '</optgroup>'; echo '<optgroup label="' . h($t['categoria']) . '">'; $ult = $t['categoria']; endif; ?>
        <option value="<?= (int)$t['id_tipo'] ?>" <?= (int)$t['id_tipo'] === $actual ? 'selected' : '' ?>><?= h($t['nombre']) ?></option>
        <?php endforeach; if ($ult !== '') echo '</optgroup>'; ?>
    </select>
<?php }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Marcas y modelos</title>
<link rel="stylesheet" href="styles.css">
<style>
    .tabs { display:flex; gap:10px; justify-content:center; margin-bottom:14px; flex-wrap:wrap; }
    .tabs a { padding:8px 18px; border-radius:14px; background:#4facfe; color:#fff; text-decoration:none; font-weight:bold; }
    .tabs a.activa { background:#1e5a8e; }
    .tarjeta-valor { background:#fff; color:#333; border-radius:14px; padding:14px 16px; margin-top:14px; }
    .tarjeta-valor h3 { margin:0 0 4px; color:#1e5a8e; }
    .tarjeta-valor input[type=number] { width:100%; box-sizing:border-box; margin:8px 0; padding:10px; text-align:right; }
    details.alta { background:rgba(255,255,255,.35); border-radius:12px; padding:10px 14px; margin-top:12px; }
    details.alta > summary { cursor:pointer; font-weight:bold; color:#1e5a8e; }
    details.alta .form-cliente { margin-top:12px; }
    details.alta label.mini { font-size:12px; font-weight:bold; display:block; margin-top:6px; }
</style>
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);font-size:18px;">MARCAS Y MODELOS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container sin-zoom" style="max-width:700px !important; margin-top:30px;">
    <div class="tabs">
        <?php foreach (TIPOS_CATALOGO as $k => $nombre): ?><a href="?tipo=<?= h(urlencode($k)) ?>" class="<?= $k === $tipo ? 'activa' : '' ?>"><?= h($nombre) ?></a><?php endforeach; ?>
    </div>
    <?php if ($flash): ?><div class="<?= $flash[1] ? 'aviso-error' : 'aviso-ok' ?>"><?= h($flash[0]) ?></div><?php endif; ?>

    <!-- 1) Buscar un modelo y modificar su valor -->
    <div class="perfil-titulo" style="margin-top:6px;">BUSCAR UN MODELO Y MODIFICAR SU VALOR</div>
    <form method="GET" action="modificar_valores.php" id="form-buscar" class="form-cliente">
        <input type="hidden" name="tipo" value="<?= h($tipo) ?>">
        <?php if ($esBien): ?>
        <div class="form-group"><label>CATEGORÍA</label>
            <select name="categoria" data-reset="tipo_bien,marca,sel_modelo" style="<?= $estiloSel ?>">
                <option value="" disabled <?= $sel['categoria'] ? '' : 'selected' ?>>Seleccionar</option>
                <?php foreach ($categorias as $c): ?><option value="<?= (int)$c['id_categoria'] ?>" <?= (int)$c['id_categoria'] === $sel['categoria'] ? 'selected' : '' ?>><?= h($c['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label>TIPO DE BIEN</label>
            <select name="tipo_bien" data-reset="marca,sel_modelo" style="<?= $estiloSel ?>">
                <option value="" disabled <?= $sel['tipo_bien'] ? '' : 'selected' ?>><?= $sel['categoria'] ? 'Seleccionar' : 'Seleccione primero la categoría' ?></option>
                <?php foreach ($tipos as $t): ?><option value="<?= (int)$t['id_tipo'] ?>" <?= (int)$t['id_tipo'] === $sel['tipo_bien'] ? 'selected' : '' ?>><?= h($t['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <?php endif; ?>
        <div class="form-group"><label>MARCA</label>
            <select name="marca" data-reset="sel_modelo" style="<?= $estiloSel ?>">
                <option value="" disabled <?= $sel['marca'] !== '' ? '' : 'selected' ?>><?= ($esBien && !$sel['tipo_bien']) ? 'Seleccione primero el tipo de bien' : ($marcas ? 'Seleccionar' : 'No hay marcas cargadas') ?></option>
                <?php foreach ($marcas as $m): ?><option value="<?= h($m) ?>" <?= $m === $sel['marca'] ? 'selected' : '' ?>><?= h($m) ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label>MODELO</label>
            <select name="sel_modelo" style="<?= $estiloSel ?>">
                <option value="" disabled <?= $enc ? '' : 'selected' ?>><?= $sel['marca'] === '' ? 'Seleccione primero la marca' : ($modelos ? 'Seleccionar' : 'Esta marca no tiene modelos cargados') ?></option>
                <?php foreach ($modelos as $mo):
                    if ($esVeh) { $v = $mo; $t = $mo; }
                    elseif ($esBici) { $v = (string)$mo['id_modelo']; $t = $mo['modelo'] . ' · R' . (float)$mo['rodado'] . ' · ' . $mo['tipo'] . ($mo['estado'] === 'Inactivo' ? ' (inactivo)' : ''); }
                    else { $v = (string)$mo['id_modelo']; $t = $mo['modelo'] . ' · ' . dineroAR($mo['precio_referencia']) . ($mo['estado'] === 'Inactivo' ? ' (inactivo)' : ''); } ?>
                <option value="<?= h($v) ?>" <?= (string)$v === $sel['sel_modelo'] ? 'selected' : '' ?>><?= h($t) ?></option>
                <?php endforeach; ?>
            </select></div>
    </form>

    <?php if ($enc): ?>
    <div class="tarjeta-valor">
        <h3><?= h($enc['nombre']) ?><?= $enc['estado'] === 'Inactivo' ? ' (inactivo)' : '' ?></h3>
        <div style="font-size:12px;color:#555;">
            <?php if ($enc['detalle'] !== ''): ?><?= h($enc['detalle']) ?><br><?php endif; ?>
            Valor actual: <strong><?= h(dineroAR($enc['valor'])) ?></strong><br>
            <?= h($enc['fuente']) ?> · actualizado el <?= h(date('d/m/Y', strtotime($enc['fecha']))) ?></div>
        <form method="POST" action="modificar_valores.php">
            <?php camposComunes('guardar', $tipo, $sel); ?>
            <input type="hidden" name="id_modelo" value="<?= (int)$enc['id'] ?>">
            <label style="font-size:12px;font-weight:bold;">NOMBRE DEL MODELO</label>
            <input type="text" name="nombre_modelo" maxlength="<?= $esBien ? 150 : 100 ?>" value="<?= h($enc['modelo']) ?>" required
                   style="width:100%;box-sizing:border-box;margin:8px 0;padding:10px;border:1px solid #ccc;border-radius:10px;text-align:left;">
            <div style="font-size:11px;color:#555;margin-bottom:6px;">Si cambiás el nombre, se guarda en mayúsculas.<?= $esVeh ? ' También se actualiza en las pólizas que ya tienen este modelo.' : '' ?></div>
            <label style="font-size:12px;font-weight:bold;">VALOR (PESOS)</label>
            <input type="number" name="valor" min="1" step="0.01" value="<?= h(number_format((float)$enc['valor'], 2, '.', '')) ?>" required>
            <button type="submit" class="btn-submit">GUARDAR CAMBIOS</button>
        </form>
        <?php if ($enc['estado'] !== null): ?>
        <form method="POST" action="modificar_valores.php" style="margin-top:8px;">
            <?php camposComunes('estado', $tipo, $sel); ?>
            <input type="hidden" name="id_modelo" value="<?= (int)$enc['id'] ?>">
            <button type="submit" class="<?= $enc['estado'] === 'Activo' ? 'btn-danger' : 'btn-cancel' ?>"><?= $enc['estado'] === 'Activo' ? 'DESACTIVAR MODELO' : 'ACTIVAR MODELO' ?></button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- 2) Agregar solo una marca -->
    <details class="alta" <?= $abrirAgregar ? 'open' : '' ?>>
        <summary>AGREGAR MARCA (sin modelos)</summary>
        <form method="POST" action="modificar_valores.php" class="form-cliente" autocomplete="off">
            <?php camposComunes('agregar_marca', $tipo, $sel); ?>
            <?php if ($esBien): ?><div class="form-group"><label>TIPO DE BIEN</label><?php selectTipoBien($todosTipos, 'n_tipo_bien', $sel['tipo_bien'], $estiloSel); ?></div><?php endif; ?>
            <div class="form-group"><label>NOMBRE DE LA MARCA</label><input type="text" name="n_marca" data-mayus maxlength="60" required></div>
            <button type="submit" class="btn-submit">AGREGAR MARCA</button>
        </form>
    </details>

    <!-- 3) Agregar un modelo a una marca existente -->
    <details class="alta" <?= $abrirAgregar ? 'open' : '' ?>>
        <summary>AGREGAR MODELO A UNA MARCA EXISTENTE</summary>
        <form method="POST" action="modificar_valores.php" class="form-cliente" autocomplete="off">
            <?php camposComunes('agregar_modelo', $tipo, $sel); ?>
            <?php if ($esBien): ?><div class="form-group"><label>TIPO DE BIEN</label><?php selectTipoBien($todosTipos, 'n_tipo_bien', $sel['tipo_bien'], $estiloSel); ?></div><?php endif; ?>
            <div class="form-group"><label>MARCA</label>
                <select name="n_marca" id="n-marca-modelo" required style="<?= $estiloSel ?>">
                    <option value="" disabled <?= in_array($sel['marca'], $listaMarcasModelo, true) ? '' : 'selected' ?>><?= ($esBien && !$sel['tipo_bien']) ? 'Seleccione primero el tipo de bien' : ($listaMarcasModelo ? 'Seleccionar' : 'No hay marcas para este tipo de bien') ?></option>
                    <?php foreach ($listaMarcasModelo as $m): ?><option value="<?= h($m) ?>" <?= $m === $sel['marca'] ? 'selected' : '' ?>><?= h($m) ?></option><?php endforeach; ?>
                </select></div>
            <div class="form-group"><label>MODELO</label><input type="text" name="n_modelo" data-mayus maxlength="150" required></div>
            <div class="form-group"><label>VALOR (PESOS)<?= $esVeh ? ' - 0 KM' : '' ?></label><input type="number" name="n_valor" min="1" step="0.01" required></div>
            <?php if ($esBici): ?>
            <div style="background:#fff;color:#333;border-radius:12px;padding:8px 12px;">
                <strong style="color:#1e5a8e;font-size:13px;">Datos de la bicicleta</strong>
                <label class="mini">TIPO <select name="n_tipo_bici" style="width:100%;padding:8px;border-radius:8px;"><?php foreach (TIPOS_BICI_ADMIN as $t): ?><option value="<?= h($t) ?>" <?= $t === 'urbana' ? 'selected' : '' ?>><?= h(strtoupper($t)) ?></option><?php endforeach; ?></select></label>
                <label class="mini">RODADO <input type="number" name="n_rodado" min="10" max="40" step="0.5" value="26" style="width:100%;padding:8px;border-radius:8px;"></label>
                <label class="mini">MATERIAL DEL CUADRO <select name="n_material" style="width:100%;padding:8px;border-radius:8px;"><?php foreach (['aluminio', 'acero', 'carbono', 'otro'] as $t): ?><option value="<?= h($t) ?>"><?= h(strtoupper($t)) ?></option><?php endforeach; ?></select></label>
                <label class="mini">AÑO DEL MODELO <input type="number" name="n_anio" min="1980" max="<?= (int)date('Y') + 1 ?>" value="<?= (int)date('Y') ?>" style="width:100%;padding:8px;border-radius:8px;"></label>
            </div>
            <?php endif; ?>
            <button type="submit" class="btn-submit">AGREGAR MODELO</button>
        </form>
    </details>

    <?php if ($esBien): ?>
    <!-- 4) Solo bienes personales: tipos de bien y categorías -->
    <details class="alta" <?= $abrirAgregar ? 'open' : '' ?>>
        <summary>AGREGAR TIPO DE BIEN O CATEGORÍA</summary>
        <form method="POST" action="modificar_valores.php" class="form-cliente" autocomplete="off">
            <?php camposComunes('agregar_tipo', $tipo, $sel); ?>
            <div class="perfil-titulo">NUEVO TIPO DE BIEN</div>
            <div class="form-group"><label>CATEGORÍA</label>
                <select name="n_categoria" required style="<?= $estiloSel ?>">
                    <option value="" disabled selected>Seleccionar</option>
                    <?php foreach ($categorias as $c): ?><option value="<?= (int)$c['id_categoria'] ?>"><?= h($c['nombre']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="form-group"><label>NOMBRE DEL TIPO</label><input type="text" name="n_nombre" maxlength="100" required></div>
            <button type="submit" class="btn-submit">AGREGAR TIPO</button>
        </form>
        <form method="POST" action="modificar_valores.php" class="form-cliente" autocomplete="off">
            <?php camposComunes('agregar_categoria', $tipo, $sel); ?>
            <div class="perfil-titulo">NUEVA CATEGORÍA</div>
            <div class="form-group"><label>NOMBRE DE LA CATEGORÍA</label><input type="text" name="n_nombre" maxlength="80" required></div>
            <button type="submit" class="btn-submit">AGREGAR CATEGORÍA</button>
        </form>
    </details>
    <?php endif; ?>
</div>

<script src="mayusculas.js"></script>
<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    // Menús en cascada: al elegir uno se reinician los siguientes y se recarga la pantalla
    document.querySelectorAll('#form-buscar select').forEach(function (s) {
        s.addEventListener('change', function () {
            (s.dataset.reset || '').split(',').forEach(function (n) { var e = n && s.form.elements[n]; if (e) e.disabled = true; });
            s.form.submit();
        });
    });
</script>
<?php if ($esBien): ?>
<script>
    // «Agregar modelo»: al elegir el tipo de bien, la lista de marcas muestra solo las de ese tipo
    (function () {
        var MARCAS = <?= json_encode($marcasPorTipo, JSON_UNESCAPED_UNICODE) ?>;
        var marcaSel = document.getElementById('n-marca-modelo');
        if (!marcaSel) return;
        var form = marcaSel.form;
        var tipoSel = form.elements['n_tipo_bien'];
        if (!tipoSel) return;
        tipoSel.addEventListener('change', function () {
            var lista = MARCAS[tipoSel.value] || [];
            marcaSel.innerHTML = '';
            var ph = document.createElement('option');
            ph.value = ''; ph.disabled = true; ph.selected = true;
            ph.textContent = lista.length ? 'Seleccionar' : 'No hay marcas para este tipo de bien';
            marcaSel.appendChild(ph);
            lista.forEach(function (m) { var o = document.createElement('option'); o.value = m; o.textContent = m; marcaSel.appendChild(o); });
        });
    })();
</script>
<?php endif; ?>
</body>
</html>
