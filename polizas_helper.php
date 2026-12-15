<?php
// Funciones compartidas por guardar_poliza_*.php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
include_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/calcular_prima.php";
require_once __DIR__ . "/pagos_helper.php";
require_once __DIR__ . "/sesion_helper.php";

const MAX_ARCHIVO = 5 * 1024 * 1024; // 5 MB por archivo
const COBERTURAS = ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'];
const STAFF_ROLES = ['Empleado'];
const MIME_IMAGEN = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const MIME_FACTURA = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

function fallar(string $msg, int $code = 400): void {
    http_response_code($code);
    echo htmlspecialchars($msg) . "<br><a href='javascript:history.back()'>Volver</a>";
    exit;
}

function soloPost(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header("Location: usuario_sin_poliza.php");
        exit;
    }
    // Si los archivos superan post_max_size, PHP descarta todo el formulario sin avisar
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        fallar("Los archivos son demasiado pesados para el servidor (máximo " . ini_get('post_max_size') . " en total). Probá con fotos más livianas.");
    }
}

// Devuelve el id_cliente del usuario logueado (solo rol Cliente)
function requerirCliente(mysqli $conn): int {
    if (!validarSesionActual($conn) || ($_SESSION['rol'] ?? '') !== 'Cliente') {   // cuenta dada de baja o sin sesión: sin acceso
        header("Location: index.html");
        exit;
    }
    $stmt = $conn->prepare("SELECT id_cliente FROM clientes WHERE id_usuario = ?");
    $stmt->bind_param("i", $_SESSION['id_usuario']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        fallar("Tu usuario no tiene un cliente asociado.", 403);
    }
    return (int)$row['id_cliente'];
}

if (!function_exists('h')) {
    function h($s): string {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

// Devuelve [id_cliente, esStaff].
// Cliente: su propio id. Empleado/administrador: el cliente cuyo DNI viene en $_POST['dni_cliente'].
function clienteObjetivo(mysqli $conn): array {
    if (!validarSesionActual($conn)) { header("Location: index.html"); exit; }   // cuenta dada de baja o sin sesión
    $rol = $_SESSION['rol'] ?? '';
    if ($rol === 'Cliente') {
        return [requerirCliente($conn), false];
    }
    if (empty($_SESSION['id_usuario']) || !in_array($rol, STAFF_ROLES, true)) {
        header("Location: index.html");
        exit;
    }
    $dni = trim($_POST['dni_cliente'] ?? '');
    if (!preg_match('/^[0-9]{7,8}$/', $dni)) fallar("Falta el DNI del cliente");
    $stmt = $conn->prepare("SELECT c.id_cliente, u.estado FROM clientes c JOIN usuarios u ON u.id_usuario = c.id_usuario WHERE c.dni = ?");
    $stmt->bind_param("s", $dni);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) fallar("No existe un cliente con ese DNI. Primero hay que darlo de alta.");
    if ($row['estado'] !== 'Activo') fallar("La cuenta de ese cliente no está activa: no se pueden realizar acciones con ella.");
    // Un empleado solo puede cargar una póliza a nombre de un cliente si lo autenticó (código enviado a su correo registrado)
    if ($rol === 'Empleado' && ($_SESSION['auth_cliente'][(int)$dni] ?? 0) <= time()) {
        fallar("Falta autenticar al cliente: volvé a la búsqueda del cliente y verificá su identidad con el código enviado a su correo.", 403);
    }
    return [(int)$row['id_cliente'], true];
}

// La marca tiene que estar en el catálogo de marcas del tipo de vehículo
function marcaDeCatalogo(mysqli $conn, string $tipo): string {
    $m = texto('marca', 80);
    if (!in_array($m, listaMarcas($conn, $tipo), true)) fallar("Elegí una marca de la lista.");
    return $m;
}

// El modelo tiene que estar cargado para esa marca
function modeloDeCatalogo(mysqli $conn, string $tipo, string $marca): string {
    $m = texto('modelo', 100);
    if (!in_array($m, listaModelos($conn, $tipo, $marca), true)) fallar("Elegí un modelo de la lista.");
    return $m;
}

// Valor de un auto o moto según el sistema; si no está cargado, no se puede asegurar
function valorDelSistema(mysqli $conn, string $tipo, string $marca, string $modelo, int $anio): float {
    $v = valorVehiculo($conn, $tipo, $marca, $modelo, $anio);
    if ($v === null) fallar("El sistema no tiene la valuación de ese vehículo para ese año. Consultá con un asesor.");
    return $v;
}

function valorBien(string $campo = 'valor'): float {
    $v = numeroPositivo($campo);
    if ($v > 9999999999) fallar("El valor ingresado es demasiado alto.");
    return $v;
}

function texto(string $campo, int $max = 100, bool $obligatorio = true): ?string {
    $v = trim($_POST[$campo] ?? '');
    if ($v === '') {
        if ($obligatorio) fallar("Falta completar el campo: $campo");
        return null;
    }
    if (mb_strlen($v) > $max) fallar("El campo $campo es demasiado largo");
    return $v;
}

function elegir(string $campo, array $validos): string {
    $v = trim($_POST[$campo] ?? '');
    if (!in_array($v, $validos, true)) fallar("Valor inválido en el campo: $campo");
    return $v;
}

function numeroPositivo(string $campo): float {
    $v = $_POST[$campo] ?? '';
    if (!is_numeric($v) || (float)$v <= 0) fallar("El campo $campo debe ser un número mayor a 0");
    return (float)$v;
}

// Valida y guarda un archivo subido. Devuelve la ruta relativa.
function guardarArchivo(array $file, string $subcarpeta, array $mimePermitidos): string {
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        fallar("Un archivo supera el tamaño que acepta el servidor (" . ini_get('upload_max_filesize') . "). Probá con uno más liviano.");
    }
    if ($err !== UPLOAD_ERR_OK) {
        fallar("No se pudo subir un archivo (código $err). Volvé a intentarlo.");
    }
    if ($file['size'] > MAX_ARCHIVO) {
        fallar("Cada archivo puede pesar hasta 5 MB.");
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($mimePermitidos[$mime])) {
        fallar("Tipo de archivo no permitido.");
    }
    $dir = __DIR__ . "/uploads/" . $subcarpeta;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        fallar("No se pudo crear la carpeta de archivos.", 500);
    }
    $nombre = bin2hex(random_bytes(16)) . "." . $mimePermitidos[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . "/" . $nombre)) {
        fallar("No se pudo guardar el archivo.", 500);
    }
    return "uploads/" . $subcarpeta . "/" . $nombre;
}

// Convierte $_FILES['campo'][] (múltiple) en una lista de archivos individuales
function archivosMultiples(string $campo): array {
    $out = [];
    if (empty($_FILES[$campo]['name'])) return $out;
    foreach ((array)$_FILES[$campo]['name'] as $i => $n) {
        if ($_FILES[$campo]['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name'     => $n,
            'tmp_name' => $_FILES[$campo]['tmp_name'][$i],
            'error'    => $_FILES[$campo]['error'][$i],
            'size'     => $_FILES[$campo]['size'][$i],
        ];
    }
    return $out;
}

function borrarArchivos(array $rutas): void {
    foreach ($rutas as $r) {
        $p = __DIR__ . "/" . $r;
        if (is_file($p)) unlink($p);
    }
}

// Crea la fila en `polizas` y devuelve [id_poliza, numero_poliza]
function crearPoliza(mysqli $conn, int $idCliente, string $tipo, ?float $valor, ?float $montoCubierto = null,
                     ?string $cobertura = null, string $frecuencia = 'Mensual', string $estado = 'Pendiente'): array {
    $tmp = 'TMP-' . bin2hex(random_bytes(8));
    vencerPolizas($conn);
    $stmt = $conn->prepare("INSERT INTO polizas (id_cliente, numero_poliza, tipo_poliza, estado, fecha_inicio, fecha_vencimiento, monto_cubierto, valor, cobertura, frecuencia_pago)
                            VALUES (?, ?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR), ?, ?, ?, ?)");
    $stmt->bind_param("isssddss", $idCliente, $tmp, $tipo, $estado, $montoCubierto, $valor, $cobertura, $frecuencia);
    $stmt->execute();
    $id = $conn->insert_id;

    $numero = 'POL-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    $up = $conn->prepare("UPDATE polizas SET numero_poliza = ? WHERE id_poliza = ?");
    $up->bind_param("si", $numero, $id);
    $up->execute();

    // La prima se calcula con calcularPrima() una vez insertado el detalle de la póliza
    return [$id, $numero];
}

function auditar(mysqli $conn, string $accion, string $detalle): void {
    $stmt = $conn->prepare("INSERT INTO auditoria (id_usuario, accion, fecha_hora, detalle) VALUES (?, ?, NOW(), ?)");
    $stmt->bind_param("iss", $_SESSION['id_usuario'], $accion, $detalle);
    $stmt->execute();
}

// ---------------------------------------------------------------------------
// Consulta de póliza (cliente): los datos validados se guardan en la sesión y se muestran en un resumen
// con la prima mensual y la anual. Recién al tocar CONTRATAR se crea la solicitud (persistirPoliza).
// ---------------------------------------------------------------------------

// Guarda la consulta en la sesión y lleva al resumen. $d trae los datos ya validados y la lista de archivos subidos ('archivos').
function guardarConsulta(string $tipo, array $d): void {
    // Si había otra consulta sin contratar se borran sus archivos, salvo los que se conservan al editar (se reutilizan)
    $anteriores = $_SESSION['consulta']['d']['archivos'] ?? [];
    $conservados = array_intersect($anteriores, $d['archivos'] ?? []);
    borrarArchivos(array_values(array_diff($anteriores, $conservados)));
    // Se guarda también lo que se escribió en el formulario, para poder precargarlo si el cliente toca «Editar datos»
    $post = array_filter($_POST, 'is_string');
    unset($post['csrf']);
    $_SESSION['consulta'] = ['tipo' => $tipo, 'd' => $d, 'post' => $post, 'ts' => time()];
    header("Location: resumen_consulta.php");
    exit;
}

// N° de chasis o de motor: hasta 17 caracteres, siempre en mayúsculas
function identificadorVehiculo(string $campo, bool $obligatorio = true): ?string {
    $v = texto($campo, 17, $obligatorio);
    return $v === null ? null : mb_strtoupper($v, 'UTF-8');
}

// Crea la póliza (y su detalle) con los datos ya validados. Devuelve el número de póliza.
// Si la carga la hace un empleado ($esStaff) queda aprobada y se activa con el primer pago.
function persistirPoliza(mysqli $conn, int $idCliente, bool $esStaff, string $tipo, array $d): string {
    // Última barrera contra duplicados (patente, chasis y motor de autos y motos): antes de escribir nada
    if (in_array($tipo, ['Auto', 'Moto'], true)) {
        foreach (['patente', 'chasis', 'motor'] as $c) exigirVehiculoNuevo($conn, $c, isset($d[$c]) ? (string)$d[$c] : null);
    }
    if ($tipo === 'Bienes personales') exigirSerieBienNueva($conn, isset($d['serie']) ? (string)$d['serie'] : null);
    $conn->begin_transaction();
    try {
        switch ($tipo) {
            case 'Auto':
                [$idPoliza, $numero] = crearPoliza($conn, $idCliente, 'Auto', $d['valor'], null, $d['cobertura'], $d['frecuencia'], 'Pendiente');
                $stmt = $conn->prepare("INSERT INTO poliza_auto (id_poliza, marca, modelo, anio, patente, motor, combustible, uso, chasis)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ississsss", $idPoliza, $d['marca'], $d['modelo'], $d['anio'], $d['patente'], $d['motor'], $d['combustible'], $d['uso'], $d['chasis']);
                $stmt->execute();
                break;

            case 'Moto':
                [$idPoliza, $numero] = crearPoliza($conn, $idCliente, 'Moto', $d['valor'], null, $d['cobertura'], $d['frecuencia'], 'Pendiente');
                $stmt = $conn->prepare("INSERT INTO poliza_moto (id_poliza, marca, modelo, anio, chasis, motor, uso, patente)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ississss", $idPoliza, $d['marca'], $d['modelo'], $d['anio'], $d['chasis'], $d['motor'], $d['uso'], $d['patente']);
                $stmt->execute();
                break;

            case 'Bicicleta':
                [$idPoliza, $numero] = crearPoliza($conn, $idCliente, 'Bicicleta', $d['valor'], null, $d['cobertura'], $d['frecuencia'], 'Pendiente');
                $stmt = $conn->prepare("INSERT INTO poliza_bici (id_poliza, marca, modelo, tipo, cuadro_serie, rodado, valor_aproximado, factura_archivo, uso,
                                                                 id_modelo, anio, material, precio_referencia, fecha_precio_referencia, observaciones)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssdssiisdss", $idPoliza, $d['marca'], $d['modelo'], $d['tipo'], $d['serie'], $d['rodado'], $d['valor'], $d['factura'], $d['uso'],
                                  $d['id_modelo'], $d['anio'], $d['material'], $d['precio_referencia'], $d['fecha_precio'], $d['observaciones']);
                $stmt->execute();
                break;

            default: // Bienes personales: la suma asegurada se guarda como monto cubierto y como valor estimado
                [$idPoliza, $numero] = crearPoliza($conn, $idCliente, 'Bienes personales', $d['valor'], $d['valor'], $d['cobertura'] ?? null, $d['frecuencia'], 'Pendiente');
                $stmt = $conn->prepare("INSERT INTO poliza_bienespersonales (id_poliza, nombre_producto, marca, modelo, numero_serie, color, valor_estimado, factura_archivo,
                                                                             id_tipo_bien, tipo_bien, categoria_bien, id_modelo, precio_referencia, fecha_precio_referencia)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("isssssdsissids", $idPoliza, $d['nombre_producto'], $d['marca'], $d['modelo'], $d['serie'], $d['color'], $d['valor'], $d['factura'],
                                  $d['id_tipo_bien'], $d['tipo_bien'], $d['categoria_bien'], $d['id_modelo'], $d['precio_referencia'], $d['fecha_precio']);
                $stmt->execute();
                $idBien = $conn->insert_id;
                $stmtImg = $conn->prepare("INSERT INTO poliza_bienes_imagenes (id_bien, ruta) VALUES (?, ?)");
                foreach ($d['imagenes'] as $ruta) {
                    $stmtImg->bind_param("is", $idBien, $ruta);
                    $stmtImg->execute();
                }
        }

        calcularPrima($conn, $idPoliza);
        // Autos y motos: se guarda con la póliza el valor de referencia consultado (fuente, fecha) y el valor usado
        if (in_array($tipo, ['Auto', 'Moto'], true)) registrarValuacion($conn, $idPoliza, $tipo, $d['marca'], $d['modelo'], (int)$d['anio'], (float)$d['valor']);
        if ($tipo === 'Bicicleta') registrarValuacionBici($conn, $idPoliza, $d);   // precio de referencia del catálogo (copia histórica) y valor declarado
        if ($esStaff) aprobarPoliza($conn, $idPoliza);   // la carga un empleado: queda aprobada y se activa con el primer pago
        auditar($conn, 'ALTA_POLIZA', "Póliza $numero ($tipo) solicitada");
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        borrarArchivos($d['archivos'] ?? []);
        fallar("No se pudo guardar la póliza. Intentá de nuevo.", 500);
    }
    return $numero;
}

// Datos del bien para mostrar en el resumen: etiqueta => valor
function lineasResumen(string $tipo, array $d): array {
    $m = fn($n) => '$ ' . number_format((float)$n, 2, ',', '.');
    switch ($tipo) {
        case 'Auto':
            return ['Marca' => $d['marca'], 'Modelo' => $d['modelo'], 'Año' => $d['anio'], 'Dominio' => $d['patente'], 'N° de chasis' => $d['chasis'],
                    'N° de motor' => $d['motor'], 'Combustible' => strtoupper($d['combustible']), 'Uso' => $d['uso'],
                    'Valor del vehículo (según el sistema)' => $m($d['valor']), 'Cobertura' => $d['cobertura']];
        case 'Moto':
            return ['Marca' => $d['marca'], 'Modelo' => $d['modelo'], 'Año' => $d['anio'], 'Dominio' => $d['patente'], 'N° de chasis' => $d['chasis'],
                    'N° de motor' => $d['motor'], 'Uso' => $d['uso'], 'Valor del vehículo (según el sistema)' => $m($d['valor']), 'Cobertura' => $d['cobertura']];
        case 'Bicicleta':
            return ['Marca' => $d['marca'], 'Modelo' => $d['modelo'], 'Año de fabricación' => $d['anio'], 'Tipo' => $d['tipo'], 'Rodado' => $d['rodado'],
                    'Material del cuadro' => $d['material'], 'N° de cuadro / serie' => $d['serie'] ?? '', 'Uso' => $d['uso'],
                    'Precio de referencia del modelo' => !empty($d['precio_referencia']) ? $m($d['precio_referencia']) . ' (valor de referencia, no es una tasación)' : 'Sin precio de referencia: un empleado revisará el valor declarado',
                    'Valor declarado' => $m($d['valor']), 'Observaciones' => $d['observaciones'] ?? '', 'Cobertura' => $d['cobertura']];
        default:
            return ['Categoría' => $d['categoria_bien'] ?? '', 'Tipo de bien' => $d['tipo_bien'] ?? '', 'Marca' => $d['marca'], 'Modelo' => $d['modelo'], 'Color' => $d['color'],
                    'Precio de referencia del modelo' => !empty($d['precio_referencia']) ? $m($d['precio_referencia']) . ' (valor de referencia, no es una tasación)' : 'Sin precio de referencia: un empleado revisará la suma declarada',
                    'Suma asegurada' => $m($d['valor']), 'Cobertura' => $d['cobertura'] ?? ''];
    }
}

// ---------------------------------------------------------------------------
// Bicicletas: validación compartida del alta (guardar_poliza_bici.php)
// ---------------------------------------------------------------------------
const TIPOS_BICI = ['urbana', 'ruta', 'triatlon', 'montaña', 'plegable', 'bmx', 'paseo', 'hibrida', 'pista', 'electrica', 'gravel', 'infantil'];
const MATERIALES_BICI = ['acero', 'aluminio', 'carbono', 'otro'];

// Lee y valida los datos de la bicicleta del formulario. Si el modelo es del catálogo, tipo, rodado y material salen del catálogo
// (no se puede elegir un modelo que no corresponda a la marca) y se guarda una copia del precio de referencia.
function datosBicicletaDesdePost(mysqli $conn): array {
    $marca = marcaDeCatalogo($conn, 'Bicicleta');
    $anio = (int)($_POST['anio'] ?? 0);
    if ($anio < 1980 || $anio > (int)date('Y') + 1) fallar("Año de fabricación inválido");
    $uso = elegir('uso', ['particular', 'comercial']);
    $valor = valorBien('valor');
    $serie = texto('serie', 100, false);   // opcional: puede estar incompleto
    $obs = texto('observaciones', 500, false);
    $idModelo = (int)($_POST['id_modelo'] ?? 0);

    if ($idModelo > 0) {
        $m = modeloBicicletaPorId($conn, $idModelo, $marca);
        if (!$m) fallar("El modelo elegido no corresponde a la marca seleccionada.");
        return ['marca' => $marca, 'id_modelo' => (int)$m['id_modelo'], 'modelo' => $m['modelo'], 'tipo' => $m['tipo'], 'rodado' => (string)(float)$m['rodado'],
                'material' => $m['material'], 'anio' => $anio, 'precio_referencia' => (float)$m['precio_referencia'], 'fecha_precio' => $m['fecha_actualizacion'],
                'valor' => $valor, 'serie' => $serie, 'uso' => $uso, 'observaciones' => $obs];
    }

    // Modelo que no está en el catálogo (o marca "Otra"): se cargan los datos a mano y no hay precio de referencia
    $rodado = $_POST['rodado'] ?? '';
    if (!is_numeric($rodado) || $rodado < 10 || $rodado > 40) fallar("Rodado inválido");
    return ['marca' => $marca, 'id_modelo' => null, 'modelo' => mb_strtoupper(texto('modelo', 100), 'UTF-8'), 'tipo' => elegir('tipo', TIPOS_BICI), 'rodado' => (string)(float)$rodado,
            'material' => elegir('material', MATERIALES_BICI), 'anio' => $anio, 'precio_referencia' => null, 'fecha_precio' => null,
            'valor' => $valor, 'serie' => $serie, 'uso' => $uso, 'observaciones' => $obs];
}

// Bienes personales: lee y valida la categoría y el tipo de bien (el tipo tiene que pertenecer a la categoría elegida)
function datosTipoBienDesdePost(mysqli $conn): array {
    $idCategoria = (int)($_POST['id_categoria'] ?? 0);
    $idTipo = (int)($_POST['id_tipo_bien'] ?? 0);
    if ($idCategoria <= 0 || $idTipo <= 0) fallar("Elegí la categoría y el tipo de bien");
    $t = tipoBienPorId($conn, $idTipo, $idCategoria);
    if (!$t) fallar("El tipo de bien elegido no corresponde a la categoría seleccionada.");
    return ['id_tipo_bien' => (int)$t['id_tipo'], 'tipo_bien' => $t['tipo'], 'categoria_bien' => $t['categoria']];
}

// ---------------------------------------------------------------------------
// Dominio (patente) y control de duplicados de vehículos
// ---------------------------------------------------------------------------

// Lee el dominio del formulario: sin espacios (ni adentro), solo letras y números, en mayúsculas
function dominioDesdePost(): string {
    $raw = trim((string)($_POST['dominio'] ?? ''));
    if ($raw === '') fallar("Falta completar el campo: dominio");
    if (preg_match('/[\s\x{00A0}]/u', $raw)) fallar("El dominio no puede contener espacios. Ingresalo sin espacios (por ejemplo: AB123CD).");
    if (mb_strlen($raw) > 20) fallar("El dominio es demasiado largo.");
    $d = mb_strtoupper($raw, 'UTF-8');
    if (!preg_match('/^[A-Z0-9]+$/', $d)) fallar("El dominio solo admite letras y números, sin espacios ni símbolos.");
    return $d;
}

// ¿Ya hay una póliza VIGENTE (pendiente, o activa y no vencida) de cualquier cliente con esa patente, chasis o motor?
// Las pólizas canceladas (baja, rechazo) o vencidas no cuentan: así un vehículo se puede volver a asegurar o renovar.
function vehiculoDuplicado(mysqli $conn, string $campo, string $valor, int $excluirPoliza = 0): bool {
    if (!in_array($campo, ['patente', 'chasis', 'motor'], true) || trim($valor) === '') return false;
    foreach (['poliza_auto', 'poliza_moto'] as $tabla) {   // nombres de tabla y columna salen de listas fijas, nunca del usuario
        $st = $conn->prepare("SELECT 1 FROM $tabla d JOIN polizas p ON p.id_poliza = d.id_poliza
                              WHERE d.$campo = ? AND p.id_poliza <> ?
                                AND (p.estado = 'Pendiente' OR (p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE()))
                              LIMIT 1");
        $st->bind_param("si", $valor, $excluirPoliza);
        $st->execute();
        if ($st->get_result()->fetch_row()) return true;
    }
    return false;
}

function mensajeDuplicado(string $campo): string {
    $que = ['patente' => 'esa patente (dominio)', 'chasis' => 'ese número de chasis', 'motor' => 'ese número de motor', 'serie' => 'ese número de serie'][$campo] ?? 'esos datos';
    $mismo = $campo === 'serie' ? 'el mismo bien' : 'el mismo vehículo';
    return "Ya existe una póliza vigente (activa o pendiente) con $que. No se puede asegurar dos veces $mismo. Si es tuyo y creés que es un error, comunicate con un asesor.";
}

function exigirVehiculoNuevo(mysqli $conn, string $campo, ?string $valor, int $excluirPoliza = 0): void {
    if ($valor === null || trim($valor) === '') return;
    if (vehiculoDuplicado($conn, $campo, $valor, $excluirPoliza)) fallar(mensajeDuplicado($campo), 409);
}

// ---------------------------------------------------------------------------
// Bienes personales: modelo del catálogo y número de serie
// ---------------------------------------------------------------------------

// Marca y modelo: del catálogo (con su precio de referencia) o escritos a mano (sin precio de referencia)
function datosModeloBienDesdePost(mysqli $conn, int $idTipo): array {
    $idModelo = (int)($_POST['id_modelo'] ?? 0);
    if ($idModelo > 0) {
        $m = modeloBienPorId($conn, $idModelo, $idTipo);
        if (!$m) fallar("El modelo elegido no corresponde al tipo de bien seleccionado.");
        return ['marca' => $m['marca'], 'modelo' => $m['modelo'], 'id_modelo' => (int)$m['id_modelo'],
                'precio_referencia' => (float)$m['precio_referencia'], 'fecha_precio' => $m['fecha_actualizacion']];
    }
    $sel = trim((string)($_POST['marca'] ?? ''));
    if ($sel === '__otra__') $marca = mayus(texto('marca_otra', 100));
    else {
        if (!in_array($sel, marcasBien($conn, $idTipo), true)) fallar("Elegí una marca de la lista o indicá otra.");
        $marca = $sel;
    }
    return ['marca' => $marca, 'modelo' => mayus(texto('modelo', 100)), 'id_modelo' => null, 'precio_referencia' => null, 'fecha_precio' => null];
}

function serieBienDesdePost(): ?string {
    $v = texto('serie', 100, false);
    return $v === null ? null : mb_strtoupper($v, 'UTF-8');
}

// ¿Ya hay una póliza vigente (pendiente, o activa y no vencida) con ese número de serie?
function serieBienDuplicada(mysqli $conn, string $serie, int $excluirPoliza = 0): bool {
    if (trim($serie) === '') return false;
    $st = $conn->prepare("SELECT 1 FROM poliza_bienespersonales b JOIN polizas p ON p.id_poliza = b.id_poliza
                          WHERE b.numero_serie = ? AND p.id_poliza <> ?
                            AND (p.estado = 'Pendiente' OR (p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE())) LIMIT 1");
    $st->bind_param("si", $serie, $excluirPoliza);
    $st->execute();
    return (bool)$st->get_result()->fetch_row();
}

function exigirSerieBienNueva(mysqli $conn, ?string $serie, int $excluirPoliza = 0): void {
    if ($serie === null || trim($serie) === '') return;
    if (serieBienDuplicada($conn, $serie, $excluirPoliza)) fallar(mensajeDuplicado('serie'), 409);
}
?>
