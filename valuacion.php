<?php
// Consulta de vehículos (autos y motos): valor de referencia y características.
// Requiere $conn (conexion.php).
//
//  * VALOR DE REFERENCIA (referenciaVehiculo / valorVehiculo): proveedor de precios externo (opcional) y, si no hay o no responde,
//    el catálogo del sistema: valor 0 km del modelo x depreciación por antigüedad. Siempre se informa la fuente y la fecha.
//    Es un valor de REFERENCIA para cotizar: no es una tasación oficial ni el precio que acepte la aseguradora.
//  * CARACTERÍSTICAS (nhtsaModelos / nhtsaVin): API pública NHTSA vPIC. No informa precios.

function configValuacion(): array {
    static $c = null;
    if ($c === null) $c = require __DIR__ . '/config_valuacion.php';
    return $c;
}

function listaModelos(mysqli $conn, string $tipo, string $marca): array {
    $st = $conn->prepare("SELECT modelo FROM modelos_vehiculo WHERE tipo = ? AND marca = ? ORDER BY modelo");
    $st->bind_param("ss", $tipo, $marca);
    $st->execute();
    return array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'modelo');
}

// ---------------------------------------------------------------------------
// HTTP: GET que devuelve JSON. Nunca lanza excepciones: devuelve ['ok','http','data','error'].
// ---------------------------------------------------------------------------
function httpGetJson(string $url, array $cabeceras = [], int $timeout = 8): array {
    $c = configValuacion();
    $cabeceras[] = 'Accept: application/json';
    $respuesta = false; $http = 0; $error = '';

    if (function_exists('curl_init')) {
        $ssl = !empty($c['verificar_ssl']);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_HTTPHEADER => $cabeceras, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $ssl, CURLOPT_SSL_VERIFYHOST => $ssl ? 2 : 0,
        ]);
        $respuesta = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($respuesta === false) $error = curl_error($ch);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true, 'header' => implode("\r\n", $cabeceras)]]);
        $respuesta = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $http = (int)$m[1];
        if ($respuesta === false) $error = 'sin conexión';
    } else {
        return ['ok' => false, 'http' => 0, 'data' => null, 'error' => 'El servidor no tiene curl ni allow_url_fopen habilitados.'];
    }

    if ($respuesta === false) return ['ok' => false, 'http' => $http, 'data' => null, 'error' => $error ?: 'sin respuesta'];
    if ($http === 401 || $http === 403) return ['ok' => false, 'http' => $http, 'data' => null, 'error' => 'autenticación rechazada (revisá la clave configurada)'];
    if ($http === 429) return ['ok' => false, 'http' => $http, 'data' => null, 'error' => 'límite de consultas alcanzado'];
    if ($http < 200 || $http >= 300) return ['ok' => false, 'http' => $http, 'data' => null, 'error' => "respuesta HTTP $http"];
    $json = json_decode($respuesta, true);
    if (!is_array($json)) return ['ok' => false, 'http' => $http, 'data' => null, 'error' => 'respuesta con formato inesperado'];
    return ['ok' => true, 'http' => $http, 'data' => $json, 'error' => ''];
}

// ---------------------------------------------------------------------------
// Proveedor de precios externo (opcional)
// ---------------------------------------------------------------------------
function valorDesdeApiDetalle(string $tipo, string $marca, string $modelo, int $anio): array {
    $c = configValuacion();
    if (empty($c['api_activa']) || empty($c['api_url'])) return ['valor' => null, 'error' => null];   // desactivado: no es un error

    $url = $c['api_url'] . (strpos($c['api_url'], '?') === false ? '?' : '&')
         . http_build_query(['tipo' => $tipo, 'marca' => $marca, 'modelo' => $modelo, 'anio' => $anio]);
    $cab = !empty($c['api_token']) ? ['Authorization: Bearer ' . $c['api_token']] : [];
    $r = httpGetJson($url, $cab, (int)($c['timeout'] ?? 8));
    if (!$r['ok']) return ['valor' => null, 'error' => $r['error']];

    $valor = $r['data']['valor'] ?? null;
    if (!is_numeric($valor) || (float)$valor <= 0) return ['valor' => null, 'error' => 'el proveedor no informó un valor para ese vehículo'];
    return ['valor' => (float)$valor, 'error' => null];
}

function valorDesdeApi(string $tipo, string $marca, string $modelo, int $anio): ?float {
    return valorDesdeApiDetalle($tipo, $marca, $modelo, $anio)['valor'];
}

// ---------------------------------------------------------------------------
// Valor de referencia con su fuente y fecha
// ---------------------------------------------------------------------------
// Devuelve: ok, valor, fuente, fecha_consulta, fecha_dato (cuándo se actualizó el dato de origen), detalle (cálculo), avisos[], motivo (si no hay valor)
function referenciaVehiculo(mysqli $conn, string $tipo, string $marca, string $modelo, int $anio): array {
    $r = ['ok' => false, 'valor' => null, 'fuente' => '', 'fecha_consulta' => date('Y-m-d H:i:s'), 'fecha_dato' => null, 'detalle' => [], 'avisos' => [], 'motivo' => null];

    if (!in_array($tipo, ['Auto', 'Moto'], true)) { $r['motivo'] = 'Tipo de vehículo inválido.'; return $r; }
    if ($marca === '' || $modelo === '') { $r['motivo'] = 'Elegí marca y modelo.'; return $r; }
    if ($anio < 1980 || $anio > (int)date('Y') + 1) { $r['motivo'] = 'El año debe estar entre 1980 y ' . ((int)date('Y') + 1) . '.'; return $r; }

    // 1) Proveedor externo, si está activado
    $api = valorDesdeApiDetalle($tipo, $marca, $modelo, $anio);
    if ($api['valor'] !== null) {
        $r['ok'] = true; $r['valor'] = round($api['valor'], 2);
        $r['fuente'] = configValuacion()['api_nombre'] ?: 'Proveedor de precios externo';
        $r['detalle'] = ['origen' => 'api'];
        return $r;
    }
    if ($api['error'] !== null) $r['avisos'][] = 'El proveedor externo de precios no respondió (' . $api['error'] . '): se usó el catálogo del sistema.';

    // 2) Catálogo del sistema: valor 0 km x depreciación por antigüedad
    $st = $conn->prepare("SELECT * FROM modelos_vehiculo WHERE tipo = ? AND marca = ? AND modelo = ?");
    $st->bind_param("sss", $tipo, $marca, $modelo);
    $st->execute();
    $m = $st->get_result()->fetch_assoc();
    if (!$m) {
        $r['motivo'] = 'Ese modelo todavía no tiene valor de referencia cargado en el sistema. Consultá con un asesor para que lo incorpore.';
        return $r;
    }

    $st = $conn->prepare("SELECT tasa_anual, piso_pct FROM depreciacion_vehiculo WHERE tipo = ?");
    $st->bind_param("s", $tipo);
    $st->execute();
    $d = $st->get_result()->fetch_assoc() ?: ['tasa_anual' => 0, 'piso_pct' => 100];

    $edad = max(0, (int)date('Y') - $anio);
    $factor = max((float)$d['piso_pct'] / 100, pow(1 - (float)$d['tasa_anual'] / 100, $edad));
    $r['ok'] = true;
    $r['valor'] = round((float)$m['valor_0km'] * $factor, 2);
    $r['fuente'] = $m['fuente'] ?? 'Catálogo interno';
    $r['fecha_dato'] = $m['fecha_actualizacion'] ?? null;
    $r['detalle'] = ['origen' => 'catalogo', 'valor_0km' => (float)$m['valor_0km'], 'anios' => $edad,
                     'depreciacion_anual' => (float)$d['tasa_anual'], 'piso_pct' => (float)$d['piso_pct'], 'factor' => round($factor, 4)];
    return $r;
}

// Valor de un vehículo (compatibilidad): null si no hay valor de referencia.
function valorVehiculo(mysqli $conn, string $tipo, string $marca, string $modelo, int $anio): ?float {
    $r = referenciaVehiculo($conn, $tipo, $marca, $modelo, $anio);
    return $r['ok'] ? $r['valor'] : null;
}

// Guarda con la póliza el valor de referencia consultado (fuente, fecha) y el valor que se usó para cotizar.
// Si el valor usado difiere del de referencia (por ejemplo, el catálogo cambió), queda registrada la diferencia.
function registrarValuacion(mysqli $conn, int $idPoliza, string $tipo, string $marca, string $modelo, int $anio, float $valorUsado): void {
    if (!in_array($tipo, ['Auto', 'Moto'], true)) return;
    try {
        $r = referenciaVehiculo($conn, $tipo, $marca, $modelo, $anio);
        $detalle = json_encode(['marca' => $marca, 'modelo' => $modelo, 'anio' => $anio, 'calculo' => $r['detalle'], 'avisos' => $r['avisos'], 'fecha_dato' => $r['fecha_dato']], JSON_UNESCAPED_UNICODE);
        $fuente = $r['ok'] ? $r['fuente'] : 'Sin valor de referencia';
        $ref = $r['ok'] ? $r['valor'] : null;
        $st = $conn->prepare("INSERT INTO valuaciones_vehiculo (id_poliza, fuente, valor_referencia, valor_usado, detalle) VALUES (?, ?, ?, ?, ?)");
        $st->bind_param("isdds", $idPoliza, $fuente, $ref, $valorUsado, $detalle);
        $st->execute();
    } catch (Throwable $e) { /* si la migración de vehículos todavía no se aplicó, la póliza se crea igual */ }
}

// ---------------------------------------------------------------------------
// NHTSA vPIC: características (sin precios)
// ---------------------------------------------------------------------------
// Consulta una ruta de la API con caché en la base. Devuelve ['ok','data','cache','fecha','desactualizado','error'].
function nhtsaConsulta(mysqli $conn, string $ruta): array {
    $c = configValuacion();
    if (empty($c['nhtsa_activa'])) return ['ok' => false, 'data' => null, 'cache' => false, 'fecha' => null, 'desactualizado' => false, 'error' => 'La consulta externa de características está desactivada.'];

    $clave = strlen('nhtsa:' . $ruta) <= 190 ? 'nhtsa:' . $ruta : 'nhtsa:' . sha1($ruta);
    $viejo = null;
    try {
        $st = $conn->prepare("SELECT respuesta, fecha FROM vehiculo_api_cache WHERE clave = ?");
        $st->bind_param("s", $clave);
        $st->execute();
        $viejo = $st->get_result()->fetch_assoc();
    } catch (Throwable $e) { $viejo = null; }   // sin tabla de caché: se consulta igual

    if ($viejo && strtotime($viejo['fecha']) > time() - 86400 * (int)($c['cache_dias'] ?? 30)) {
        $data = json_decode($viejo['respuesta'], true);
        if (is_array($data)) return ['ok' => true, 'data' => $data, 'cache' => true, 'fecha' => $viejo['fecha'], 'desactualizado' => false, 'error' => ''];
    }

    $r = httpGetJson(rtrim($c['nhtsa_url'], '/') . '/' . $ruta . '?format=json', [], (int)($c['timeout'] ?? 8));
    if ($r['ok'] && isset($r['data']['Results']) && is_array($r['data']['Results'])) {
        try {
            $json = json_encode($r['data'], JSON_UNESCAPED_UNICODE);
            $st = $conn->prepare("REPLACE INTO vehiculo_api_cache (clave, respuesta, fecha) VALUES (?, ?, NOW())");
            $st->bind_param("ss", $clave, $json);
            $st->execute();
        } catch (Throwable $e) { /* la caché es opcional */ }
        return ['ok' => true, 'data' => $r['data'], 'cache' => false, 'fecha' => date('Y-m-d H:i:s'), 'desactualizado' => false, 'error' => ''];
    }

    // La API no respondió: si hay una respuesta vieja guardada, se usa avisando que puede estar desactualizada
    if ($viejo && ($data = json_decode($viejo['respuesta'], true)) && is_array($data)) {
        return ['ok' => true, 'data' => $data, 'cache' => true, 'fecha' => $viejo['fecha'], 'desactualizado' => true, 'error' => $r['error'] ?: 'formato inesperado'];
    }
    return ['ok' => false, 'data' => null, 'cache' => false, 'fecha' => null, 'desactualizado' => false, 'error' => $r['error'] ?: 'respuesta con formato inesperado'];
}

// Modelos que NHTSA tiene registrados para una marca y año (sirve para comprobar que el modelo elegido existe en esa base).
function nhtsaModelos(mysqli $conn, string $marca, int $anio, string $modeloBuscado = ''): array {
    $ruta = 'GetModelsForMakeYear/make/' . rawurlencode($marca) . '/modelyear/' . $anio;
    $r = nhtsaConsulta($conn, $ruta);
    if (!$r['ok']) return ['ok' => false, 'error' => $r['error']];

    $modelos = [];
    foreach ($r['data']['Results'] as $fila) {
        if (!empty($fila['Model_Name'])) $modelos[] = (string)$fila['Model_Name'];
    }
    $modelos = array_values(array_unique($modelos));
    sort($modelos, SORT_NATURAL | SORT_FLAG_CASE);

    $coincide = null;
    if ($modeloBuscado !== '' && $modelos) {
        $coincide = false;
        $buscado = mb_strtolower(trim($modeloBuscado));
        foreach ($modelos as $m) {
            $mm = mb_strtolower($m);
            if ($mm === $buscado || strpos($mm, $buscado) !== false || strpos($buscado, $mm) !== false) { $coincide = true; break; }
        }
    }
    return ['ok' => true, 'modelos' => $modelos, 'coincide' => $coincide, 'fecha' => $r['fecha'], 'cache' => $r['cache'], 'desactualizado' => $r['desactualizado'], 'error' => $r['error']];
}

// Decodifica un VIN (17 caracteres) y devuelve sus características: marca, modelo, año, versión, combustible, motor, etc.
function nhtsaVin(mysqli $conn, string $vin): array {
    $vin = strtoupper(trim($vin));
    if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) return ['ok' => false, 'error' => 'El VIN debe tener 17 letras y números (no usa I, O ni Q).'];

    $r = nhtsaConsulta($conn, 'decodevinvalues/' . $vin);
    if (!$r['ok']) return ['ok' => false, 'error' => $r['error']];
    $f = $r['data']['Results'][0] ?? null;
    if (!is_array($f) || (empty($f['Make']) && empty($f['Model']))) {
        return ['ok' => false, 'error' => 'La base NHTSA no reconoce ese VIN (es habitual en vehículos fabricados o vendidos solo en Argentina).'];
    }

    $campos = ['Make' => 'Marca', 'Model' => 'Modelo', 'ModelYear' => 'Año', 'Trim' => 'Versión', 'Series' => 'Serie', 'BodyClass' => 'Carrocería',
               'VehicleType' => 'Tipo de vehículo', 'FuelTypePrimary' => 'Combustible', 'EngineCylinders' => 'Cilindros', 'DisplacementL' => 'Cilindrada (L)',
               'EngineHP' => 'Potencia (HP)', 'TransmissionStyle' => 'Transmisión', 'DriveType' => 'Tracción', 'PlantCountry' => 'País de fabricación'];
    $datos = [];
    foreach ($campos as $k => $etiqueta) {
        if (isset($f[$k]) && trim((string)$f[$k]) !== '') $datos[$etiqueta] = trim((string)$f[$k]);
    }

    $comb = mb_strtolower($f['FuelTypePrimary'] ?? '');
    $sugerido = null;
    if (strpos($comb, 'gasoline') !== false) $sugerido = 'nafta';
    elseif (strpos($comb, 'diesel') !== false) $sugerido = 'gasoil';
    elseif (strpos($comb, 'natural gas') !== false) $sugerido = 'gnc';

    $avisos = [];
    if (!empty($f['ErrorText']) && trim((string)$f['ErrorCode']) !== '0') $avisos[] = 'Decodificación parcial: ' . $f['ErrorText'];
    return ['ok' => true, 'datos' => $datos, 'anio' => isset($f['ModelYear']) && ctype_digit((string)$f['ModelYear']) ? (int)$f['ModelYear'] : null,
            'combustible_sugerido' => $sugerido, 'avisos' => $avisos, 'fecha' => $r['fecha'], 'cache' => $r['cache'], 'desactualizado' => $r['desactualizado']];
}

// ---------------------------------------------------------------------------
// Catálogo de bicicletas (modelos_bicicleta): marca -> modelos con tipo, rodado, material, año y precio de referencia.
// Los precios son valores de REFERENCIA que mantiene la administración: no son una cotización ni una tasación.
// ---------------------------------------------------------------------------
function modelosBicicleta(mysqli $conn, string $marca, bool $soloActivos = true): array {
    try {
        $st = $conn->prepare("SELECT mb.id_modelo, mb.modelo, mb.tipo, mb.rodado, mb.material, mb.anio_modelo, mb.precio_referencia, mb.estado, mb.fecha_actualizacion, mb.fuente, mb.observaciones
                              FROM modelos_bicicleta mb JOIN marcas m ON m.id_marca = mb.id_marca
                              WHERE m.tipo = 'Bicicleta' AND m.nombre = ?" . ($soloActivos ? " AND mb.estado = 'Activo'" : "") . "
                              ORDER BY mb.modelo, mb.rodado");
        $st->bind_param("s", $marca);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) { return []; }   // si todavía no se aplicó la migración del catálogo
}

// Un modelo activo, verificando que pertenezca a la marca elegida (null si no corresponde)
function modeloBicicletaPorId(mysqli $conn, int $idModelo, string $marca): ?array {
    foreach (modelosBicicleta($conn, $marca, true) as $m) {
        if ((int)$m['id_modelo'] === $idModelo) return $m;
    }
    return null;
}

// Guarda con la póliza la valuación de una bicicleta: precio de referencia del catálogo (copia, con su fecha) y valor declarado.
function registrarValuacionBici(mysqli $conn, int $idPoliza, array $d): void {
    try {
        $tiene = !empty($d['precio_referencia']);
        $fuente = $tiene ? 'Catálogo de bicicletas (valor de referencia)' : 'Sin precio de referencia (modelo fuera del catálogo)';
        $ref = $tiene ? (float)$d['precio_referencia'] : null;
        $usado = (float)$d['valor'];
        $detalle = json_encode(['marca' => $d['marca'], 'modelo' => $d['modelo'], 'id_modelo' => $d['id_modelo'] ?? null, 'anio' => $d['anio'] ?? null,
                                'fecha_precio_referencia' => $d['fecha_precio'] ?? null], JSON_UNESCAPED_UNICODE);
        $st = $conn->prepare("INSERT INTO valuaciones_vehiculo (id_poliza, fuente, valor_referencia, valor_usado, detalle) VALUES (?, ?, ?, ?, ?)");
        $st->bind_param("isdds", $idPoliza, $fuente, $ref, $usado, $detalle);
        $st->execute();
    } catch (Throwable $e) { /* la póliza se crea igual si la tabla todavía no existe */ }
}

// Renovación: actualiza la copia del precio de referencia con el valor vigente del catálogo y registra la nueva valuación.
function refrescarReferenciaBici(mysqli $conn, int $idPoliza): void {
    try {
        $st = $conn->prepare("SELECT b.id_bici, b.id_modelo, b.marca, b.modelo, b.anio, b.valor_aproximado, mb.precio_referencia, mb.fecha_actualizacion
                              FROM poliza_bici b LEFT JOIN modelos_bicicleta mb ON mb.id_modelo = b.id_modelo WHERE b.id_poliza = ?");
        $st->bind_param("i", $idPoliza);
        $st->execute();
        $b = $st->get_result()->fetch_assoc();
        if (!$b) return;
        $up = $conn->prepare("UPDATE poliza_bici SET precio_referencia = ?, fecha_precio_referencia = ? WHERE id_bici = ?");
        $up->bind_param("dsi", $b['precio_referencia'], $b['fecha_actualizacion'], $b['id_bici']);
        $up->execute();
        registrarValuacionBici($conn, $idPoliza, ['marca' => $b['marca'], 'modelo' => $b['modelo'], 'id_modelo' => $b['id_modelo'], 'anio' => $b['anio'],
            'precio_referencia' => $b['precio_referencia'], 'fecha_precio' => $b['fecha_actualizacion'], 'valor' => $b['valor_aproximado']]);
    } catch (Throwable $e) { /* sin catálogo: se mantiene la copia anterior */ }
}

// ---------------------------------------------------------------------------
// Catálogo de bienes personales: categorías (categorias_bien) y tipos de cada categoría (tipos_bien)
// ---------------------------------------------------------------------------
function categoriasBien(mysqli $conn): array {
    try {
        return $conn->query("SELECT id_categoria, nombre FROM categorias_bien WHERE estado = 'Activo' ORDER BY orden, nombre")->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) { return []; }   // si todavía no se aplicó la migración del catálogo
}

function tiposBien(mysqli $conn, int $idCategoria): array {
    try {
        $st = $conn->prepare("SELECT id_tipo, nombre FROM tipos_bien WHERE id_categoria = ? AND estado = 'Activo' ORDER BY orden, nombre");
        $st->bind_param("i", $idCategoria);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) { return []; }
}

// Un tipo activo, verificando que pertenezca a la categoría elegida (null si no corresponde)
function tipoBienPorId(mysqli $conn, int $idTipo, int $idCategoria): ?array {
    try {
        $st = $conn->prepare("SELECT t.id_tipo, t.nombre AS tipo, c.id_categoria, c.nombre AS categoria
                              FROM tipos_bien t JOIN categorias_bien c ON c.id_categoria = t.id_categoria
                              WHERE t.id_tipo = ? AND c.id_categoria = ? AND t.estado = 'Activo' AND c.estado = 'Activo'");
        $st->bind_param("ii", $idTipo, $idCategoria);
        $st->execute();
        return $st->get_result()->fetch_assoc() ?: null;
    } catch (Throwable $e) { return null; }
}

// ---------------------------------------------------------------------------
// Catálogo de modelos de bienes personales (modelos_bien): tipo de bien -> marca -> modelo con precio de referencia.
// Son valores de REFERENCIA que mantiene la administración: no son una cotización ni una tasación.
// ---------------------------------------------------------------------------
function marcasBien(mysqli $conn, int $idTipo): array {
    try {
        try {   // marcas con modelos activos + marcas cargadas solas (tabla marcas_bien)
            $st = $conn->prepare("SELECT marca FROM modelos_bien WHERE id_tipo = ? AND estado = 'Activo' UNION SELECT marca FROM marcas_bien WHERE id_tipo = ? ORDER BY marca");
            $st->bind_param("ii", $idTipo, $idTipo);
        } catch (Throwable $e) {
            $st = $conn->prepare("SELECT DISTINCT marca FROM modelos_bien WHERE id_tipo = ? AND estado = 'Activo' ORDER BY marca");
            $st->bind_param("i", $idTipo);
        }
        $st->execute();
        return array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'marca');
    } catch (Throwable $e) { return []; }   // si todavía no se aplicó la migración del catálogo
}

function modelosBien(mysqli $conn, int $idTipo, string $marca, bool $soloActivos = true): array {
    try {
        $st = $conn->prepare("SELECT id_modelo, marca, modelo, precio_referencia, estado, fecha_actualizacion, fuente FROM modelos_bien
                              WHERE id_tipo = ? AND marca = ?" . ($soloActivos ? " AND estado = 'Activo'" : "") . " ORDER BY modelo");
        $st->bind_param("is", $idTipo, $marca);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) { return []; }
}

// Un modelo activo, verificando que pertenezca al tipo de bien elegido (null si no corresponde)
function modeloBienPorId(mysqli $conn, int $idModelo, int $idTipo): ?array {
    try {
        $st = $conn->prepare("SELECT id_modelo, marca, modelo, precio_referencia, fecha_actualizacion FROM modelos_bien WHERE id_modelo = ? AND id_tipo = ? AND estado = 'Activo'");
        $st->bind_param("ii", $idModelo, $idTipo);
        $st->execute();
        return $st->get_result()->fetch_assoc() ?: null;
    } catch (Throwable $e) { return null; }
}

// Renovación: actualiza la copia del precio de referencia con el valor vigente del catálogo
function refrescarReferenciaBien(mysqli $conn, int $idPoliza): void {
    try {
        $st = $conn->prepare("SELECT b.id_bien, mb.precio_referencia, mb.fecha_actualizacion FROM poliza_bienespersonales b
                              LEFT JOIN modelos_bien mb ON mb.id_modelo = b.id_modelo WHERE b.id_poliza = ?");
        $st->bind_param("i", $idPoliza);
        $st->execute();
        $b = $st->get_result()->fetch_assoc();
        if (!$b) return;
        $up = $conn->prepare("UPDATE poliza_bienespersonales SET precio_referencia = ?, fecha_precio_referencia = ? WHERE id_bien = ?");
        $up->bind_param("dsi", $b['precio_referencia'], $b['fecha_actualizacion'], $b['id_bien']);
        $up->execute();
    } catch (Throwable $e) { /* sin catálogo: se mantiene la copia anterior */ }
}
?>
