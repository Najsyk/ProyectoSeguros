<?php
include("admin_helper.php");
require_once __DIR__ . "/pdf_simple.php";
requerirRol(['Administrador', 'Empleado']);

$tipo    = $_GET['tipo'] ?? '';
$formato = $_GET['formato'] ?? 'pdf';
$dni     = trim($_GET['dni'] ?? '');
$alcance = (($_GET['alcance'] ?? '') === 'activos') ? 'activos' : 'historico';   // activos = cuentas en estado Activo; histórico = todas (activas e inactivas). Aplica a clientes, empleados y administradores
if (!in_array($tipo, ['clientes', 'empleados', 'administradores', 'polizas', 'persona', 'primas', 'cotizaciones', 'vencimientos', 'poliza'], true) || !in_array($formato, ['pdf', 'csv'], true)) {
    http_response_code(400);
    die("Pedido de informe inválido");
}

// El empleado solo puede descargar el informe de una póliza y el de vencimientos
if ($_SESSION['rol'] === 'Empleado' && !in_array($tipo, ['poliza', 'vencimientos'], true)) {
    http_response_code(403);
    die("No tenés permiso para este informe");
}

function fch($f): string { return $f ? date('d/m/Y', strtotime($f)) : ''; }
function dniTxt($id): string { return ((int)$id >= 1000000) ? (string)$id : 'sin DNI'; }
function pares(array $datos): array { $f = []; foreach ($datos as $k => $v) $f[] = [$k, (string)$v]; return $f; }

$secciones = [];   // cada una: titulo, cabeceras, filas, anchos
$nombreArchivo = "informe_$tipo";
$detalle = $tipo;

if ($tipo === 'clientes') {
    $titulo = $alcance === 'activos' ? "Informe de clientes activos" : "Informe histórico de clientes (activos e inactivos)";
    $nombreArchivo = "informe_clientes_" . $alcance;
    // Incluye a los clientes con y sin póliza. "Pólizas" = vigentes (activas); "Anteriores" = pólizas que ya terminaron (dadas de baja, vencidas o rechazadas)
    $res = $conn->query("SELECT u.id_usuario, u.nombre, u.apellido, u.mail, u.estado, u.fecha_alta, u.motivo_baja, u.detalle_baja, c.localidad, c.celular,
                                (SELECT COUNT(*) FROM polizas p WHERE p.id_cliente = c.id_cliente AND p.estado = 'Activa') AS vigentes,
                                (SELECT COUNT(*) FROM polizas p WHERE p.id_cliente = c.id_cliente AND p.estado = 'Cancelada') AS anteriores
                         FROM usuarios u LEFT JOIN clientes c ON c.id_usuario = u.id_usuario
                         WHERE u.rol = 'Cliente'" . ($alcance === 'activos' ? " AND u.estado = 'Activo'" : "") . " ORDER BY u.apellido, u.nombre");
    $filas = [];
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
        $fila = [dniTxt($r['id_usuario']), $r['apellido'], $r['nombre'], $r['mail'], $r['localidad'], $r['celular'], $r['estado'], fch($r['fecha_alta']), $r['vigentes'] ?? 0, $r['anteriores'] ?? 0];
        if ($alcance !== 'activos') $fila[] = trim(($r['motivo_baja'] ?? '') . ($r['detalle_baja'] ? ': ' . $r['detalle_baja'] : ''));   // motivo de la baja del cliente
        $filas[] = $fila;
    }
    $cab = ['DNI', 'Apellido', 'Nombre', 'Mail', 'Localidad', 'Celular', 'Estado', 'Alta desde', 'Pólizas', 'Anteriores'];
    $anch = [10, 16, 14, 28, 18, 13, 9, 11, 8, 10];
    if ($alcance !== 'activos') { $cab[] = 'Motivo de baja'; $anch[] = 20; }
    $secciones[] = ['titulo' => 'Clientes (' . count($filas) . ')', 'cabeceras' => $cab, 'filas' => $filas, 'anchos' => $anch];
    $detalle = ($alcance === 'activos' ? "Clientes activos: " : "Histórico de clientes: ") . count($filas);

} elseif ($tipo === 'empleados') {
    $titulo = $alcance === 'activos' ? "Informe de empleados activos" : "Informe histórico de empleados (activos e inactivos)";
    $nombreArchivo = "informe_empleados_" . $alcance;
    $res = $conn->query("SELECT u.id_usuario, u.nombre, u.apellido, u.mail, u.estado, e.legajo, e.celular
                         FROM usuarios u LEFT JOIN empleados e ON e.id_usuario = u.id_usuario
                         WHERE u.rol = 'Empleado'" . ($alcance === 'activos' ? " AND u.estado = 'Activo'" : "") . " ORDER BY u.apellido, u.nombre");
    $filas = [];
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [dniTxt($r['id_usuario']), $r['apellido'], $r['nombre'], $r['mail'], $r['legajo'], $r['celular'], $r['estado']];
    }
    $secciones[] = ['titulo' => 'Empleados (' . count($filas) . ')', 'cabeceras' => ['DNI', 'Apellido', 'Nombre', 'Mail', 'Legajo', 'Celular', 'Estado'],
                    'filas' => $filas, 'anchos' => [10, 18, 16, 30, 10, 14, 10]];
    $detalle = ($alcance === 'activos' ? "Empleados activos: " : "Histórico de empleados: ") . count($filas);

} elseif ($tipo === 'polizas') {
    // Pólizas activas (vigentes hoy) o histórico de todas las pólizas (activas, vencidas, canceladas, rechazadas y pendientes)
    $titulo = $alcance === 'activos' ? "Informe de pólizas activas" : "Informe histórico de pólizas";
    $nombreArchivo = "informe_polizas_" . $alcance;
    $res = $conn->query("SELECT p.numero_poliza, p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.valor, p.estado, p.fecha_inicio, p.fecha_vencimiento, p.motivo_baja, p.detalle_baja,
                                u.id_usuario, u.apellido, u.nombre" . SQL_BIEN_COLS . ",
                                (SELECT q.prima_final FROM cotizaciones q WHERE q.id_poliza = p.id_poliza ORDER BY q.id_cotizacion DESC LIMIT 1) AS prima
                         FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario" . SQL_BIEN_JOINS . "
                         " . ($alcance === 'activos' ? "WHERE p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE()" : "") . " ORDER BY p.id_poliza DESC");
    $filas = [];
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
        $vencida = ($r['estado'] === 'Activa' && $r['fecha_vencimiento'] < date('Y-m-d')) || ($r['estado'] === 'Cancelada' && $r['motivo_baja'] === 'vencimiento');
        $estado = $vencida ? 'Vencida' : ($r['estado'] === 'Cancelada' ? ($r['motivo_baja'] === 'rechazada' ? 'Rechazada' : 'Cancelada') : $r['estado']);
        $fila = [$r['numero_poliza'], $r['tipo_poliza'], marcaModelo($r), dniTxt($r['id_usuario']), $r['apellido'] . ', ' . $r['nombre'], $r['cobertura'] ?? '',
                 $r['frecuencia_pago'], dineroAR($r['valor'] ?? 0), $r['prima'] !== null ? dineroAR($r['prima']) : '', fch($r['fecha_inicio']), fch($r['fecha_vencimiento']), $estado];
        if ($alcance !== 'activos') $fila[] = trim(($r['motivo_baja'] ?? '') . ($r['detalle_baja'] ? ': ' . $r['detalle_baja'] : ''));
        $filas[] = $fila;
    }
    $cab = ['Póliza', 'Tipo', 'Marca - Modelo', 'DNI', 'Titular', 'Cobertura', 'Pago', 'Valor', 'Prima mensual', 'Inicio', 'Vence', 'Estado'];
    $anch = [10, 10, 20, 9, 18, 11, 8, 14, 13, 9, 9, 9];
    if ($alcance !== 'activos') { $cab[] = 'Motivo de baja'; $anch[] = 16; }
    $secciones[] = ['titulo' => 'Pólizas (' . count($filas) . ')', 'cabeceras' => $cab, 'filas' => $filas, 'anchos' => $anch];
    $detalle = ($alcance === 'activos' ? "Pólizas activas: " : "Histórico de pólizas: ") . count($filas);

} elseif ($tipo === 'cotizaciones') {
    [$desde, $hasta, $etiquetaPeriodo] = rangoPeriodo($_GET);
    $titulo = "Informe de cotizaciones - $etiquetaPeriodo";
    $sql = "SELECT q.fecha, p.numero_poliza, p.tipo_poliza, p.estado, u.id_usuario AS dni, u.nombre, u.apellido, q.valor_bien, q.prima_final, q.prima_anual
            FROM cotizaciones q
            JOIN polizas p ON p.id_poliza = q.id_poliza
            JOIN clientes c ON c.id_cliente = p.id_cliente
            JOIN usuarios u ON u.id_usuario = c.id_usuario
            WHERE 1 = 1";
    $tiposB = ''; $valsB = [];
    if ($desde) { $sql .= " AND q.fecha >= ?"; $tiposB .= 's'; $valsB[] = $desde; }
    if ($hasta) { $sql .= " AND q.fecha <= ?"; $tiposB .= 's'; $valsB[] = $hasta; }
    $sql .= " ORDER BY q.fecha DESC, q.id_cotizacion DESC";
    $st = $conn->prepare($sql);
    if ($tiposB !== '') $st->bind_param($tiposB, ...$valsB);
    $st->execute();
    $filas = [];
    $suma = 0.0;
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [fch($r['fecha']), $r['numero_poliza'], $r['tipo_poliza'], $r['apellido'] . ', ' . $r['nombre'], dniTxt($r['dni']),
                    $r['valor_bien'] !== null ? dineroAR($r['valor_bien']) : '', dineroAR($r['prima_final']), $r['prima_anual'] !== null ? dineroAR($r['prima_anual']) : '', $r['estado']];
        $suma += (float)$r['prima_final'];
    }
    $secciones[] = ['titulo' => 'Resumen', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [34, 24], 'filas' => pares([
        'Período' => $etiquetaPeriodo, 'Cotizaciones' => count($filas), 'Prima mensual promedio' => $filas ? dineroAR($suma / count($filas)) : '—',
    ])];
    $secciones[] = ['titulo' => 'Cotizaciones', 'cabeceras' => ['Fecha', 'Póliza', 'Tipo', 'Cliente', 'DNI', 'Valor del bien', 'Prima mensual', 'Pago anual', 'Estado'],
                    'filas' => $filas, 'anchos' => [11, 12, 17, 24, 10, 16, 16, 16, 10]];
    $detalle = "Cotizaciones ($etiquetaPeriodo): " . count($filas);

} elseif ($tipo === 'administradores') {
    $titulo = $alcance === 'activos' ? "Informe de administradores activos" : "Informe histórico de administradores (activos e inactivos)";
    $nombreArchivo = "informe_administradores_" . $alcance;
    $res = $conn->query("SELECT u.id_usuario, u.nombre, u.apellido, u.mail, u.estado, a.nacionalidad
                         FROM usuarios u LEFT JOIN administradores a ON a.id_usuario = u.id_usuario
                         WHERE u.rol = 'Administrador'" . ($alcance === 'activos' ? " AND u.estado = 'Activo'" : "") . " ORDER BY u.apellido, u.nombre");
    $filas = [];
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [dniTxt($r['id_usuario']), $r['apellido'], $r['nombre'], $r['mail'], $r['nacionalidad'], $r['estado']];
    }
    $secciones[] = ['titulo' => 'Administradores (' . count($filas) . ')', 'cabeceras' => ['DNI', 'Apellido', 'Nombre', 'Mail', 'Nacionalidad', 'Estado'],
                    'filas' => $filas, 'anchos' => [10, 20, 18, 34, 18, 10]];
    $detalle = ($alcance === 'activos' ? "Administradores activos: " : "Histórico de administradores: ") . count($filas);

} elseif ($tipo === 'vencimientos') {
    $v = consultaVencimientos($conn, $_GET['rango'] ?? 'prox30');
    $titulo = "Pólizas por vencer - " . $v['etiqueta'];
    $nombreArchivo = "informe_vencimientos_" . $v['rango'];
    $filas = [];
    foreach ($v['filas'] as $r) {
        $filas[] = [$r['numero_poliza'], $r['tipo_poliza'], $r['apellido'] . ', ' . $r['nombre'], dniTxt($r['dni']), fch($r['fecha_vencimiento']),
                    $r['estado'] . ($r['fecha_solicitud_baja'] ? ' (baja solicitada)' : ''), $r['mail'] . ($r['celular'] ? ' / ' . $r['celular'] : '')];
    }
    $secciones[] = ['titulo' => $v['etiqueta'] . ' (' . count($filas) . ')', 'cabeceras' => ['Póliza', 'Tipo', 'Titular', 'DNI', 'Vence', 'Estado', 'Contacto'],
                    'filas' => $filas, 'anchos' => [12, 17, 26, 10, 11, 24, 40]];
    $detalle = "Vencimientos (" . $v['etiqueta'] . "): " . count($filas);

} elseif ($tipo === 'poliza') {
    $num = trim($_GET['numero'] ?? '');
    $st = $conn->prepare("SELECT p.*, u.id_usuario AS dni, u.nombre, u.apellido, u.mail, c.celular, c.localidad
                          FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente JOIN usuarios u ON u.id_usuario = c.id_usuario
                          WHERE p.numero_poliza = ?");
    $st->bind_param("s", $num);
    $st->execute();
    $p = $st->get_result()->fetch_assoc();
    if (!$p) { http_response_code(404); die("No existe esa póliza"); }

    $titulo = "Informe de la póliza " . $p['numero_poliza'];
    $nombreArchivo = "informe_poliza_" . $p['numero_poliza'];
    $detalle = "Informe de la póliza " . $p['numero_poliza'];
    $esPend = $p['estado'] === 'Pendiente';
    $secciones[] = ['titulo' => 'Datos de la póliza', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 70], 'filas' => pares([
        'Número' => $p['numero_poliza'], 'Tipo' => $p['tipo_poliza'], 'Estado' => $p['estado'],
        'Vigencia' => $esPend ? 'comienza con el primer pago' : fch($p['fecha_inicio']) . ' al ' . fch($p['fecha_vencimiento']),
        'Cobertura' => $p['cobertura'] ?? '', 'Forma de pago' => $p['frecuencia_pago'],
        ($p['tipo_poliza'] === 'Bienes personales' ? 'Suma asegurada' : 'Valor del bien') => $p['valor'] !== null ? dineroAR($p['valor']) : '',
        'Baja' => $p['estado'] === 'Cancelada' ? (fch($p['fecha_baja']) . ' - ' . ($p['motivo_baja'] ?? '')) : ($p['fecha_solicitud_baja'] ? 'solicitada el ' . fch($p['fecha_solicitud_baja']) : ''),
    ])];
    $secciones[] = ['titulo' => 'Titular', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 70], 'filas' => pares([
        'Nombre' => $p['nombre'] . ' ' . $p['apellido'], 'DNI' => dniTxt($p['dni']), 'Correo' => $p['mail'], 'Celular' => $p['celular'] ?? '', 'Localidad' => $p['localidad'] ?? '',
    ])];

    $tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];
    $filasBien = [];
    foreach (filaDetalle($conn, $tablas[$p['tipo_poliza']], (int)$p['id_poliza']) as $k => $val) {
        if (in_array($k, ['id_auto', 'id_moto', 'id_bici', 'id_bien', 'id_poliza', 'factura_archivo', 'id_tipo_bien', 'id_modelo', 'fecha_precio_referencia'], true) || $val === null || $val === '') continue;
        $filasBien[] = [ucfirst(str_replace('_', ' ', $k)), in_array($k, ['valor_aproximado', 'valor_estimado'], true) ? dineroAR($val) : (string)$val];
    }
    $secciones[] = ['titulo' => 'Bien asegurado', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 70], 'filas' => $filasBien];

    $st = $conn->prepare("SELECT prima_final, prima_anual FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
    $st->bind_param("i", $p['id_poliza']);
    $st->execute();
    $cot = $st->get_result()->fetch_assoc();
    $secciones[] = ['titulo' => 'Prima', 'cabeceras' => ['Concepto', 'Monto'], 'anchos' => [28, 30], 'filas' => $cot
        ? [['Prima mensual', dineroAR($cot['prima_final'])], ['Pago anual', $cot['prima_anual'] !== null ? dineroAR($cot['prima_anual']) : '']] : []];

    $st = $conn->prepare("SELECT nro_cuota, total_cuotas, fecha_pago, monto, estado_pago, fecha_pagado, metodo FROM pagos WHERE id_poliza = ? ORDER BY fecha_pago, id_pago");
    $st->bind_param("i", $p['id_poliza']);
    $st->execute();
    $filas = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $g) {
        $filas[] = [$g['nro_cuota'] ? $g['nro_cuota'] . '/' . $g['total_cuotas'] : '', fch($g['fecha_pago']), dineroAR($g['monto']), $g['estado_pago'], $g['fecha_pagado'] ? date('d/m/Y H:i', strtotime($g['fecha_pagado'])) : '', $g['metodo'] ?? ''];
    }
    $secciones[] = ['titulo' => 'Cuotas', 'cabeceras' => ['Cuota', 'Vence', 'Monto', 'Estado', 'Pagada el', 'Medio'], 'anchos' => [8, 12, 18, 12, 18, 16], 'filas' => $filas];

    $st = $conn->prepare("SELECT fecha_siniestro, etapa, estado, descripcion FROM siniestros WHERE id_poliza = ? ORDER BY id_siniestro");
    $st->bind_param("i", $p['id_poliza']);
    $st->execute();
    $filas = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
        $filas[] = [fch($s['fecha_siniestro']), $s['etapa'] . ($s['etapa'] === 'Finalizado' ? ' (' . $s['estado'] . ')' : ''), $s['descripcion']];
    }
    $secciones[] = ['titulo' => 'Siniestros', 'cabeceras' => ['Ocurrió', 'Etapa', 'Descripción'], 'anchos' => [12, 24, 90], 'filas' => $filas];

} elseif ($tipo === 'primas') {
    $titulo = "Valores de primas vigentes";
    $filas = [];
    foreach ($conn->query("SELECT tipo_poliza, tasa_mensual FROM primas_base ORDER BY tipo_poliza")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['tipo_poliza'], number_format((float)$r['tasa_mensual'], 3, ',', '.') . '% del valor del bien por mes'];
    }
    $secciones[] = ['titulo' => 'Tasa mensual por tipo de póliza (prima básica = valor del bien x tasa)', 'cabeceras' => ['Tipo', 'Tasa mensual'], 'filas' => $filas, 'anchos' => [24, 44]];

    // Valores de los vehículos: autos y motos (valor 0 km de cada modelo) y bicicletas (valor declarado en las pólizas)
    $filas = [];
    foreach ($conn->query("SELECT tipo, marca, modelo, valor_0km FROM modelos_vehiculo ORDER BY tipo, marca, modelo")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['tipo'], $r['marca'], $r['modelo'], dineroAR($r['valor_0km'])];
    }
    $secciones[] = ['titulo' => 'Valores de autos y motos (valor 0 km del modelo)', 'cabeceras' => ['Tipo', 'Marca', 'Modelo', 'Valor 0 km'], 'filas' => $filas, 'anchos' => [8, 22, 30, 20]];

    $filas = [];
    foreach ($conn->query("SELECT tipo, tasa_anual, piso_pct FROM depreciacion_vehiculo ORDER BY tipo")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['tipo'], number_format((float)$r['tasa_anual'], 2, ',', '.') . '% por año', number_format((float)$r['piso_pct'], 2, ',', '.') . '% del valor 0 km'];
    }
    $secciones[] = ['titulo' => 'Depreciación por antigüedad (valor del vehículo = valor 0 km con esta baja por cada año, sin bajar del piso)', 'cabeceras' => ['Tipo', 'Depreciación', 'Piso'], 'filas' => $filas, 'anchos' => [8, 22, 28]];

    $filas = [];
    try {
        foreach ($conn->query("SELECT m.nombre AS marca, mb.modelo, mb.tipo, mb.rodado, mb.material, mb.anio_modelo, mb.precio_referencia, mb.fecha_actualizacion
                               FROM modelos_bicicleta mb JOIN marcas m ON m.id_marca = mb.id_marca WHERE mb.estado = 'Activo' ORDER BY m.nombre, mb.modelo")->fetch_all(MYSQLI_ASSOC) as $r) {
            $filas[] = [$r['marca'], $r['modelo'], $r['tipo'], (float)$r['rodado'], $r['material'], $r['anio_modelo'], dineroAR($r['precio_referencia']), fch($r['fecha_actualizacion'])];
        }
    } catch (Throwable $e) { $filas = []; }
    if ($filas) $secciones[] = ['titulo' => 'Bicicletas: precios de referencia del catálogo (valores ilustrativos)', 'cabeceras' => ['Marca', 'Modelo', 'Tipo', 'Rodado', 'Material', 'Año', 'Precio ref.', 'Actualizado'],
                               'filas' => $filas, 'anchos' => [14, 22, 10, 7, 10, 6, 16, 11]];

    $filas = [];
    try {
        foreach ($conn->query("SELECT c.nombre AS categoria, t.nombre AS tipo, mb.marca, mb.modelo, mb.precio_referencia, mb.estado, mb.fecha_actualizacion
                               FROM modelos_bien mb JOIN tipos_bien t ON t.id_tipo = mb.id_tipo JOIN categorias_bien c ON c.id_categoria = t.id_categoria
                               WHERE mb.estado = 'Activo' ORDER BY c.orden, t.orden, mb.marca, mb.modelo")->fetch_all(MYSQLI_ASSOC) as $r) {
            $filas[] = [$r['categoria'], $r['tipo'], $r['marca'], $r['modelo'], dineroAR($r['precio_referencia']), fch($r['fecha_actualizacion'])];
        }
    } catch (Throwable $e) { $filas = []; }
    if ($filas) $secciones[] = ['titulo' => 'Bienes personales: precios de referencia del catálogo (valores ilustrativos)', 'cabeceras' => ['Categoría', 'Tipo de bien', 'Marca', 'Modelo', 'Precio ref.', 'Actualizado'],
                               'filas' => $filas, 'anchos' => [22, 22, 14, 22, 16, 11]];

    $filas = [];
    foreach ($conn->query("SELECT marca, COUNT(*) AS cant, MIN(valor_aproximado) AS minimo, AVG(valor_aproximado) AS promedio, MAX(valor_aproximado) AS maximo
                           FROM poliza_bici GROUP BY marca ORDER BY marca")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['marca'], $r['cant'], dineroAR($r['minimo']), dineroAR($r['promedio']), dineroAR($r['maximo'])];
    }
    if (!$filas) $filas[] = ['Todavía no hay pólizas de bicicleta', '', '', '', ''];
    $secciones[] = ['titulo' => 'Bicicletas: valores declarados por los clientes en sus pólizas, por marca', 'cabeceras' => ['Marca', 'Pólizas', 'Mínimo', 'Promedio', 'Máximo'], 'filas' => $filas, 'anchos' => [24, 8, 18, 18, 18]];

    $filas = [];
    foreach ($conn->query("SELECT tipo_poliza, grupo, concepto, porcentaje FROM primas_config ORDER BY tipo_poliza, id_prima")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['tipo_poliza'], $r['grupo'], $r['concepto'], number_format((float)$r['porcentaje'], 2, ',', '.') . '%', $r['grupo'] === 'Descuentos' ? 'Descuento' : 'Recargo'];
    }
    $secciones[] = ['titulo' => 'Porcentajes (se suman o restan sobre la prima básica; "Pago anual" es el descuento por pagar el año completo)', 'cabeceras' => ['Tipo', 'Grupo', 'Concepto', 'Porcentaje', 'Efecto'], 'filas' => $filas, 'anchos' => [18, 30, 28, 12, 10]];

    $filas = [];
    foreach ($conn->query("SELECT jurisdiccion, partido, riesgo, coeficiente FROM zonas_riesgo ORDER BY jurisdiccion, coeficiente DESC, partido")->fetch_all(MYSQLI_ASSOC) as $r) {
        $filas[] = [$r['jurisdiccion'], $r['partido'], $r['riesgo'], number_format((float)$r['coeficiente'], 2, ',', '.')];
    }
    $secciones[] = ['titulo' => 'Coeficientes por localidad (1,00 = sin recargo)', 'cabeceras' => ['Jurisdicción', 'Partido o comuna', 'Riesgo', 'Coeficiente'], 'filas' => $filas, 'anchos' => [20, 30, 20, 12]];
    $detalle = "Valores de primas al " . date('d/m/Y H:i');

} else { // persona
    if (!preg_match('/^[0-9]{7,8}$/', $dni)) { http_response_code(400); die("DNI inválido"); }
    $n = (int)$dni;
    $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado, ultimo_acceso FROM usuarios WHERE id_usuario = ?");
    $st->bind_param("i", $n);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u) { http_response_code(404); die("No existe una persona con ese DNI"); }

    $titulo = "Informe de " . $u['nombre'] . " " . $u['apellido'] . " (DNI $dni)";
    $nombreArchivo = "informe_persona_$dni";
    $detalle = "Informe de DNI $dni";
    $secciones[] = ['titulo' => 'Datos de la cuenta', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 80], 'filas' => pares([
        'DNI (id de usuario)' => dniTxt($u['id_usuario']), 'Nombre' => $u['nombre'], 'Apellido' => $u['apellido'], 'Correo' => $u['mail'],
        'Tipo de usuario' => $u['rol'], 'Estado' => $u['estado'], 'Último acceso' => $u['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($u['ultimo_acceso'])) : '',
    ])];

    if ($u['rol'] === 'Cliente') {
        $st = $conn->prepare("SELECT c.id_cliente, c.dni, c.fecha_nacimiento, c.nacionalidad, c.localidad, c.direccion, c.celular, c.cantidad_siniestros FROM clientes c WHERE c.id_usuario = ?");
        $st->bind_param("i", $n);
        $st->execute();
        $c = $st->get_result()->fetch_assoc() ?: [];
        $secciones[] = ['titulo' => 'Datos personales', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 80], 'filas' => pares([
            'Fecha de nacimiento' => fch($c['fecha_nacimiento'] ?? null), 'Nacionalidad' => $c['nacionalidad'] ?? '', 'Localidad' => $c['localidad'] ?? '',
            'Dirección' => $c['direccion'] ?? '', 'Celular' => $c['celular'] ?? '',
        ])];

        // Resumen calculado por el procedimiento almacenado sp_resumen_cliente
        $res = $conn->query("CALL sp_resumen_cliente($n)");
        $r = $res ? $res->fetch_assoc() : null;
        if ($res) $res->free();
        while ($conn->more_results()) $conn->next_result();
        if ($r) {
            $secciones[] = ['titulo' => 'Resumen', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [34, 20], 'filas' => pares([
                'Pólizas en total' => $r['polizas_total'], 'Pólizas activas' => $r['polizas_activas'], 'Pólizas canceladas' => $r['polizas_canceladas'],
                'Siniestros comunicados' => $r['siniestros_denunciados'], 'Siniestros en el historial de tarifa' => $r['cantidad_siniestros'],
            ])];
        }

        $filas = [];
        if (!empty($c['id_cliente'])) {
            $st = $conn->prepare("SELECT p.numero_poliza, p.tipo_poliza, p.estado, p.cobertura, p.frecuencia_pago, p.fecha_inicio, p.fecha_vencimiento, p.motivo_baja, p.detalle_baja, p.fecha_solicitud_baja,
                                         (SELECT q.prima_final FROM cotizaciones q WHERE q.id_poliza = p.id_poliza ORDER BY q.id_cotizacion DESC LIMIT 1) AS prima
                                  FROM polizas p WHERE p.id_cliente = ? ORDER BY p.id_poliza");
            $st->bind_param("i", $c['id_cliente']);
            $st->execute();
            foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
                $baja = $p['motivo_baja'] ? $p['motivo_baja'] . ($p['detalle_baja'] ? ': ' . $p['detalle_baja'] : '') : '';
                if ($p['estado'] === 'Activa' && $p['fecha_solicitud_baja']) $baja = 'solicitada ' . fch($p['fecha_solicitud_baja']) . ($baja ? ': ' . $baja : '');
                $filas[] = [$p['numero_poliza'], $p['tipo_poliza'], $p['estado'], $p['cobertura'], $p['frecuencia_pago'], fch($p['fecha_inicio']), fch($p['fecha_vencimiento']),
                            $p['prima'] !== null ? dineroAR($p['prima']) : '', $baja];
            }
        }
        $secciones[] = ['titulo' => 'Pólizas (incluye las dadas de baja)', 'cabeceras' => ['Número', 'Tipo', 'Estado', 'Cobertura', 'Pago', 'Inicio', 'Vence', 'Prima', 'Baja'],
                        'filas' => $filas, 'anchos' => [12, 18, 10, 22, 9, 11, 11, 14, 24]];

        $filas = [];
        if (!empty($c['id_cliente'])) {
            $st = $conn->prepare("SELECT p.numero_poliza, s.fecha_siniestro, s.fecha_denuncia, CONCAT(s.etapa, IF(s.etapa = 'Finalizado', CONCAT(' (', s.estado, ')'), '')) AS estado, s.descripcion
                                  FROM siniestros s JOIN polizas p ON p.id_poliza = s.id_poliza WHERE p.id_cliente = ? ORDER BY s.id_siniestro");
            $st->bind_param("i", $c['id_cliente']);
            $st->execute();
            foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
                $filas[] = [$s['numero_poliza'], fch($s['fecha_siniestro']), fch($s['fecha_denuncia']), $s['estado'], $s['descripcion']];
            }
        }
        $secciones[] = ['titulo' => 'Siniestros comunicados', 'cabeceras' => ['Póliza', 'Ocurrió', 'Comunicado', 'Etapa', 'Descripción'], 'filas' => $filas, 'anchos' => [12, 11, 11, 24, 86]];

    } elseif ($u['rol'] === 'Empleado') {
        $st = $conn->prepare("SELECT legajo, fecha_nacimiento, celular FROM empleados WHERE id_usuario = ?");
        $st->bind_param("i", $n);
        $st->execute();
        $e = $st->get_result()->fetch_assoc() ?: [];
        $secciones[] = ['titulo' => 'Datos del empleado', 'cabeceras' => ['Dato', 'Valor'], 'anchos' => [28, 80], 'filas' => pares([
            'Legajo' => $e['legajo'] ?? '', 'Fecha de nacimiento' => fch($e['fecha_nacimiento'] ?? null), 'Celular' => $e['celular'] ?? '',
        ])];
    }
}

// Registro del informe pedido
$fmtBD = $formato === 'pdf' ? 'PDF' : 'Excel';
$tipoRep = "Informe $tipo";
$st = $conn->prepare("INSERT INTO reportes (tipo_reporte, fecha_generacion, formato, id_usuario, detalle) VALUES (?, NOW(), ?, ?, ?)");
$st->bind_param("ssis", $tipoRep, $fmtBD, $_SESSION['id_usuario'], $detalle);
$st->execute();
auditarAdmin($conn, 'INFORME', "$tipoRep ($fmtBD)" . ($tipo === 'persona' ? " DNI $dni" : ''));

$archivo = $nombreArchivo . '_' . date('Y-m-d') . '.' . $formato;
$generado = "Generado el " . date('d/m/Y H:i') . " por " . $_SESSION['nombre'] . " " . $_SESSION['apellido'];

if ($formato === 'pdf') {
    $pdf = new PdfSimple($titulo);
    $pdf->linea($titulo, true, 16);
    $pdf->linea($generado, false, 9);
    $pdf->espacio(10);
    foreach ($secciones as $s) {
        $pdf->linea($s['titulo'], true, 11);
        $pdf->tabla($s['cabeceras'], $s['filas'], $s['anchos']);
        $pdf->espacio(12);
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    echo $pdf->salida();
} else {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // para que Excel respete los acentos
    fputcsv($out, [$titulo], ';', '"', '\\');
    fputcsv($out, [$generado], ';', '"', '\\');
    foreach ($secciones as $s) {
        fputcsv($out, [], ';', '"', '\\');
        fputcsv($out, [$s['titulo']], ';', '"', '\\');
        fputcsv($out, $s['cabeceras'], ';', '"', '\\');
        foreach ($s['filas'] as $f) fputcsv($out, $f, ';', '"', '\\');
    }
    fclose($out);
}
exit;
?>
