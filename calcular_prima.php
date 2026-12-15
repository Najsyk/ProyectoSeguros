<?php
// Prima mensual = prima base x (1 + (recargos - descuentos) / 100)
// Prima base: valor del bien x tasa mensual del tipo de póliza. En motos con cobertura: monto fijo + % del valor.
// Pago anual: prima mensual x 12 con el descuento "Pago anual" (primas_config).
// Recargos: localidad (coeficiente - 1), siniestros, edad, cobertura, uso, marca/modelo/combustible, etc.
// Descuentos: buen historial (0 siniestros).
// Requiere $conn (conexion.php) ya incluido.

require_once __DIR__ . '/valuacion.php';
require_once __DIR__ . '/pagos_helper.php';

const COBERTURAS_BIENES = ['Robo y hurto', 'Daño accidental', 'Todo riesgo'];

const USOS_COMERCIALES_AUTO = ['laboral', 'plataformas-digitales', 'servicio-publico'];

// Base mensual fija por tipo de póliza (se usa junto con TASA_COBERTURA)
const BASE_FIJA_RC = ['Moto' => 15000.00];

// % mensual del valor que se suma a la base fija, por cobertura
const TASA_COBERTURA = ['Moto' => [
    'Responsabilidad civil' => 0.00,
    'Terceros completo'     => 0.15,
    'Todo riesgo'           => 0.35,
]];

// Busca el coeficiente de una localidad/barrio/partido/comuna.
// Si el nombre está en varias zonas (p. ej. "El Palomar"), toma la de mayor riesgo.
function buscarZona(mysqli $conn, ?string $localidad): ?array {
    $loc = trim((string)$localidad);
    if ($loc === '') return null;
    $stmt = $conn->prepare("SELECT z.jurisdiccion, z.partido, z.coeficiente
                            FROM zonas_localidades l
                            JOIN zonas_riesgo z ON z.id_zona = l.id_zona
                            WHERE l.nombre = ?
                            ORDER BY z.coeficiente DESC LIMIT 1");
    $stmt->bind_param("s", $loc);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function porcentajesTipo(mysqli $conn, string $tipo): array {
    $stmt = $conn->prepare("SELECT concepto, porcentaje FROM primas_config WHERE tipo_poliza = ?");
    $stmt->bind_param("s", $tipo);
    $stmt->execute();
    $out = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[$r['concepto']] = (float)$r['porcentaje'];
    }
    return $out;
}

function agregarItem(array &$lista, array $pct, string $concepto, int $veces = 1): void {
    if (!isset($pct[$concepto])) return;
    $lista[] = [
        'concepto' => $veces > 1 ? "$concepto x$veces" : $concepto,
        'pct'      => round($pct[$concepto] * $veces, 2),
    ];
}

function filaDetalle(mysqli $conn, string $tabla, int $idPoliza): array {
    // $tabla viene siempre de una lista fija (ver contextoPoliza), nunca del usuario
    $stmt = $conn->prepare("SELECT * FROM $tabla WHERE id_poliza = ?");
    $stmt->bind_param("i", $idPoliza);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: [];
}

// Datos de una póliza ya guardada que se necesitan para cotizarla
function contextoPoliza(mysqli $conn, int $idPoliza): ?array {
    $stmt = $conn->prepare("SELECT p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.valor, p.estado,
                                   c.localidad, c.fecha_nacimiento, c.cantidad_siniestros
                            FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente
                            WHERE p.id_poliza = ?");
    $stmt->bind_param("i", $idPoliza);
    $stmt->execute();
    $p = $stmt->get_result()->fetch_assoc();
    if (!$p) return null;

    $ctx = [
        'tipo' => $p['tipo_poliza'], 'valor' => $p['valor'], 'cobertura' => $p['cobertura'], 'frecuencia' => $p['frecuencia_pago'],
        'localidad' => $p['localidad'], 'fecha_nacimiento' => $p['fecha_nacimiento'], 'siniestros' => (int)$p['cantidad_siniestros'],
        'uso' => '', 'combustible' => '',
    ];
    $tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici'];
    if (isset($tablas[$p['tipo_poliza']])) {
        $d = filaDetalle($conn, $tablas[$p['tipo_poliza']], $idPoliza);
        $ctx['uso'] = $d['uso'] ?? '';
        $ctx['combustible'] = $d['combustible'] ?? '';
        // Autos y motos: el valor sale del sistema (marca + modelo + año). Solo se revalúa mientras la póliza está pendiente:
        // una vez activa el valor no cambia a mitad de año (se reevalúa en la renovación anual)
        if ($p['estado'] === 'Pendiente' && in_array($p['tipo_poliza'], ['Auto', 'Moto'], true)) {
            $v = valorVehiculo($conn, $p['tipo_poliza'], (string)($d['marca'] ?? ''), (string)($d['modelo'] ?? ''), (int)($d['anio'] ?? 0));
            if ($v !== null) {
                $ctx['valor'] = $v;
                if ((float)$p['valor'] !== $v) {
                    $up = $conn->prepare("UPDATE polizas SET valor = ? WHERE id_poliza = ?");
                    $up->bind_param("di", $v, $idPoliza);
                    $up->execute();
                }
            }
        }
    }
    return $ctx;
}

// Calcula la prima a partir de un contexto (sin guardar nada). Sirve para cotizar antes de crear la póliza.
// $d: tipo, valor, cobertura, localidad, fecha_nacimiento, siniestros, uso, combustible
function cotizarPrima(mysqli $conn, array $d): array {
    $tipo = $d['tipo'] ?? '';
    $valor = (float)($d['valor'] ?? 0);
    if ($valor <= 0) return ['ok' => false, 'motivo' => 'Falta el valor del bien'];

    $stmt = $conn->prepare("SELECT tasa_mensual FROM primas_base WHERE tipo_poliza = ?");
    $stmt->bind_param("s", $tipo);
    $stmt->execute();
    $tasa = (float)($stmt->get_result()->fetch_assoc()['tasa_mensual'] ?? 0);
    if ($tasa <= 0) return ['ok' => false, 'motivo' => 'Falta cargar la tasa mensual de este tipo de póliza'];

    $zona = buscarZona($conn, $d['localidad'] ?? '');
    // Cotización sin cliente (empleado): sin localidad se usa un coeficiente neutro
    if (!$zona && !empty($d['sin_zona'])) $zona = ['jurisdiccion' => '', 'partido' => 'sin localidad (coef. neutro)', 'coeficiente' => 1.00];
    if (!$zona) return ['ok' => false, 'motivo' => 'La localidad del cliente no tiene coeficiente'];

    $pct = porcentajesTipo($conn, $tipo);
    $recargos = [];
    $descuentos = [];

    // Localidad: el coeficiente 1.45 equivale a un recargo del 45%
    $coef = (float)$zona['coeficiente'];
    $recargos[] = ['concepto' => 'Localidad: ' . $zona['partido'] . ' (x' . number_format($coef, 2) . ')', 'pct' => round(($coef - 1) * 100, 2)];

    // Siniestros: +X% por cada uno aceptado
    $siniestros = (int)($d['siniestros'] ?? 0);
    if ($siniestros > 0) agregarItem($recargos, $pct, 'Historial siniestros', $siniestros);

    // Edad del cliente
    if (!empty($d['fecha_nacimiento'])) {
        $edad = (new DateTime($d['fecha_nacimiento']))->diff(new DateTime())->y;
        agregarItem($recargos, $pct, $edad < 30 ? 'Edad <30' : ($edad <= 59 ? 'Edad 30-59' : 'Edad >59'));
    }

    // Cobertura elegida
    if (!empty($d['cobertura'])) agregarItem($recargos, $pct, $d['cobertura']);

    // Datos propios de cada tipo de póliza
    $uso = $d['uso'] ?? '';
    $comercial = false;
    switch ($tipo) {
        case 'Auto':
            $comercial = in_array($uso, USOS_COMERCIALES_AUTO, true);
            agregarItem($recargos, $pct, 'Marca');
            agregarItem($recargos, $pct, 'Modelo');
            if (($d['combustible'] ?? '') === 'nafta') agregarItem($recargos, $pct, 'Nafta');
            if (($d['combustible'] ?? '') === 'gnc')   agregarItem($recargos, $pct, 'Gas');
            break;
        case 'Moto':
            $comercial = $uso === 'comercial';
            agregarItem($recargos, $pct, 'Marca');
            agregarItem($recargos, $pct, 'Modelo');
            break;
        case 'Bicicleta':
            $comercial = $uso === 'comercial';
            foreach (['Tipo', 'Rodado', 'Marca', 'Modelo'] as $c) agregarItem($recargos, $pct, $c);
            break;
        case 'Bienes personales':
            foreach (['Tipo de bien', 'Marca', 'Modelo'] as $c) agregarItem($recargos, $pct, $c);
            break;
    }
    if (in_array($tipo, ['Auto', 'Moto', 'Bicicleta'], true)) {
        agregarItem($recargos, $pct, $comercial ? 'Comercial' : 'Particular');
    }

    // Descuento por buen historial
    if ($siniestros === 0) agregarItem($descuentos, $pct, 'Buen historial');

    // Prima base mensual: fija + % del valor si el tipo y la cobertura lo definen; si no, % del valor según la tasa
    $cob = $d['cobertura'] ?? '';
    if (isset(TASA_COBERTURA[$tipo][$cob])) {
        $base = round(BASE_FIJA_RC[$tipo] + $valor * TASA_COBERTURA[$tipo][$cob] / 100, 2);
    } else {
        $base = round($valor * $tasa / 100, 2);
    }
    $totalRecargos   = array_sum(array_column($recargos, 'pct'));
    $totalDescuentos = array_sum(array_column($descuentos, 'pct'));
    $ajuste  = round($totalRecargos - $totalDescuentos, 2);
    $mensual = max(0, round($base * (1 + $ajuste / 100), 2));

    // Pago anual: 12 cuotas con descuento
    $descAnual = (float)($pct['Pago anual'] ?? 0);
    $anual = round($mensual * 12 * (1 - $descAnual / 100), 2);

    return [
        'ok' => true, 'valor' => $valor, 'tasa' => $tasa, 'coef' => $coef, 'zona' => $zona['partido'],
        'prima_base' => $base, 'ajuste' => $ajuste, 'prima_final' => $mensual,
        'descuento_anual' => $descAnual, 'prima_anual' => $anual,
        'recargos' => $recargos, 'descuentos' => $descuentos,
    ];
}

// Calcula y guarda la cotización de una póliza. Llamar DESPUÉS de insertar el detalle (poliza_auto, etc.).
function calcularPrima(mysqli $conn, int $idPoliza): array {
    $ctx = contextoPoliza($conn, $idPoliza);
    if (!$ctx) return ['ok' => false, 'motivo' => 'Póliza inexistente'];

    $r = cotizarPrima($conn, $ctx);
    if (!$r['ok']) return $r;

    $detalle = json_encode(['recargos' => $r['recargos'], 'descuentos' => $r['descuentos']], JSON_UNESCAPED_UNICODE);
    $ins = $conn->prepare("INSERT INTO cotizaciones (id_poliza, fecha, calculada, prima_base, coef_localidad, porcentaje_ajuste, prima_final,
                                                     localidad_usada, detalle, valor_bien, tasa_mensual, prima_anual, descuento_anual)
                           VALUES (?, CURDATE(), 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iddddssdddd", $idPoliza, $r['prima_base'], $r['coef'], $r['ajuste'], $r['prima_final'],
                     $ctx['localidad'], $detalle, $r['valor'], $r['tasa'], $r['prima_anual'], $r['descuento_anual']);
    $ins->execute();
    return $r;
}

// Marcas tipificadas por tipo de vehículo ('Auto', 'Moto' o 'Bicicleta')
function listaMarcas(mysqli $conn, string $tipo): array {
    $st = $conn->prepare("SELECT nombre FROM marcas WHERE tipo = ? ORDER BY (nombre = 'Otra'), nombre");
    $st->bind_param("s", $tipo);
    $st->execute();
    return array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'nombre');
}

// Las pólizas activas cuyo vencimiento ya pasó se dan de baja (como mucho una vez por hora en cada sesión).
// Es el mismo control que hace el evento ev_vencer_polizas de la base de datos.
function vencerPolizas(mysqli $conn): void {
    if (($_SESSION['venc_ts'] ?? 0) > time() - 3600) return;
    $_SESSION['venc_ts'] = time();
    try {
        // Al vencer, la póliza se reevalúa y se renueva sola (misma cobertura) si no hay deuda, ni baja solicitada, ni más de 30 días de atraso.
        // En cualquier otro caso se cancela por vencimiento.
        $res = $conn->query("SELECT id_poliza, tipo_poliza, fecha_vencimiento, fecha_solicitud_baja, DATEDIFF(CURDATE(), fecha_vencimiento) AS atraso,
                                    fn_cuotas_adeudadas(id_poliza) AS deuda
                             FROM polizas WHERE estado = 'Activa' AND fecha_vencimiento < CURDATE()");
        foreach ($res->fetch_all(MYSQLI_ASSOC) as $p) {
            $renovada = false;
            if (empty($p['fecha_solicitud_baja']) && (int)$p['atraso'] <= 30 && (int)$p['deuda'] === 0) $renovada = renovarPolizaAutomatica($conn, $p);
            if (!$renovada) {
                $up = $conn->prepare("UPDATE polizas SET estado = 'Cancelada', motivo_baja = COALESCE(motivo_baja, 'vencimiento'), fecha_baja = CURDATE()
                                      WHERE id_poliza = ? AND estado = 'Activa' AND fecha_vencimiento < CURDATE()");
                $up->bind_param("i", $p['id_poliza']);
                $up->execute();
            }
        }
    } catch (Throwable $e) { /* si la base todavía no tiene la migración, se ignora */ }
}

// Reevaluación anual: la misma póliza se renueva. Empieza donde terminó la anterior, con el valor del bien actualizado y cuotas nuevas.
function renovarPolizaAutomatica(mysqli $conn, array $p): bool {
    $id = (int)$p['id_poliza'];
    $conn->begin_transaction();
    try {
        $tipo = $p['tipo_poliza'];
        if ($tipo === 'Auto' || $tipo === 'Moto') {
            $d = filaDetalle($conn, $tipo === 'Auto' ? 'poliza_auto' : 'poliza_moto', $id);
            $v = valorVehiculo($conn, $tipo, (string)($d['marca'] ?? ''), (string)($d['modelo'] ?? ''), (int)($d['anio'] ?? 0));
            if ($v !== null) {
                $up = $conn->prepare("UPDATE polizas SET valor = ? WHERE id_poliza = ?");
                $up->bind_param("di", $v, $id);
                $up->execute();
                registrarValuacion($conn, $id, $tipo, (string)$d['marca'], (string)$d['modelo'], (int)$d['anio'], (float)$v);
            }
        } elseif ($tipo === 'Bicicleta') refrescarReferenciaBici($conn, $id);
        elseif ($tipo === 'Bienes personales') refrescarReferenciaBien($conn, $id);

        $inicio = $p['fecha_vencimiento'];
        $up = $conn->prepare("UPDATE polizas SET fecha_inicio = ?, fecha_vencimiento = DATE_ADD(?, INTERVAL 1 YEAR) WHERE id_poliza = ? AND estado = 'Activa'");
        $up->bind_param("ssi", $inicio, $inicio, $id);
        $up->execute();
        $c = calcularPrima($conn, $id);
        if (!$c['ok']) throw new RuntimeException($c['motivo']);
        $n = generarCuotas($conn, $id, max($inicio, date('Y-m-d')));
        if ($n < 1) throw new RuntimeException('Sin cuotas');

        $q = $conn->prepare("SELECT cl.id_usuario, po.numero_poliza, po.fecha_vencimiento,
                                    (SELECT MIN(g.id_pago) FROM pagos g WHERE g.id_poliza = po.id_poliza AND g.estado_pago = 'Pendiente') AS id_pago
                             FROM polizas po JOIN clientes cl ON cl.id_cliente = po.id_cliente WHERE po.id_poliza = ?");
        $q->bind_param("i", $id);
        $q->execute();
        if ($r = $q->get_result()->fetch_assoc()) {
            notificar($conn, (int)$r['id_usuario'], 'poliza_renovada', "Tu póliza {$r['numero_poliza']} se renovó",
                      "Se reevaluó y se renovó con la misma cobertura hasta el " . date('d/m/Y', strtotime($r['fecha_vencimiento']))
                      . ". Tu nueva cuota es de $ " . number_format((float)$c['prima_final'], 2, ',', '.') . " por mes (o $ " . number_format((float)$c['prima_anual'], 2, ',', '.') . " pagando el año).",
                      $r['id_pago'] ? "pasarela_de_pago_cliente.php?id_pago=" . (int)$r['id_pago'] : null);
        }
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        return false;
    }
}
?>
