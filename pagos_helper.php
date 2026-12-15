<?php
// Cuotas de las pólizas y pagos con Mercado Pago. Requiere $conn (conexion.php).

function configPagos(): array {
    static $c = null;
    if ($c === null) $c = require __DIR__ . '/config_pagos.php';
    return $c;
}

function urlBasePago(): string {
    $c = configPagos();
    if (!empty($c['url_base'])) return rtrim($c['url_base'], '/');
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $proto . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
}

// Llamada a la API de Mercado Pago. Devuelve ['http' => código, 'json' => respuesta, 'error' => texto]
function mpLlamar(string $metodo, string $ruta, ?array $cuerpo = null): array {
    if (!function_exists('curl_init')) return ['http' => 0, 'json' => null, 'error' => 'PHP no tiene activada la extensión cURL'];
    $c = configPagos();
    $ssl = !empty($c['verificar_ssl']);
    $ch = curl_init('https://api.mercadopago.com' . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['access_token'], 'Content-Type: application/json'],
        CURLOPT_SSL_VERIFYPEER => $ssl,
        CURLOPT_SSL_VERIFYHOST => $ssl ? 2 : 0,
    ]);
    if ($metodo === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    }
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['http' => $http, 'json' => $resp !== false ? json_decode($resp, true) : null, 'error' => $err];
}

// ---------- Cuotas ----------

// Genera las cuotas de una póliza ya cotizada: 12 mensuales, o una sola (con descuento) si paga todo el año.
// $desde: fecha desde la que vencen las cuotas (renovación anual); sin ella son las cuotas de una póliza nueva
function generarCuotas(mysqli $conn, int $idPoliza, ?string $desde = null): int {
    if ($desde === null) {
        $st = $conn->prepare("SELECT COUNT(*) AS n FROM pagos WHERE id_poliza = ? AND estado_pago <> 'Anulado'");
        $st->bind_param("i", $idPoliza);
        $st->execute();
        if ((int)$st->get_result()->fetch_assoc()['n'] > 0) return 0;
    }

    $st = $conn->prepare("SELECT p.frecuencia_pago,
                                 (SELECT q.prima_final FROM cotizaciones q WHERE q.id_poliza = p.id_poliza ORDER BY q.id_cotizacion DESC LIMIT 1) AS mensual,
                                 (SELECT q.prima_anual FROM cotizaciones q WHERE q.id_poliza = p.id_poliza ORDER BY q.id_cotizacion DESC LIMIT 1) AS anual
                          FROM polizas p WHERE p.id_poliza = ?");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    $f = $st->get_result()->fetch_assoc();
    if (!$f) return 0;

    $anual = ($f['frecuencia_pago'] === 'Anual');
    $monto = (float)($anual ? $f['anual'] : $f['mensual']);
    if ($monto <= 0) return 0;
    $total = $anual ? 1 : 12;

    $ins = $conn->prepare("INSERT INTO pagos (id_poliza, fecha_pago, monto, estado_pago, nro_cuota, total_cuotas)
                           VALUES (?, DATE_ADD(COALESCE(?, CURDATE()), INTERVAL ? MONTH), ?, 'Pendiente', ?, ?)");
    for ($i = 1; $i <= $total; $i++) {
        $meses = $i - 1;
        $ins->bind_param("isidii", $idPoliza, $desde, $meses, $monto, $i, $total);
        $ins->execute();
    }
    return $total;
}

// Si cambia la prima (forma de pago, valor, cobertura), se anulan las cuotas sin pagar y se vuelven a generar
function regenerarCuotas(mysqli $conn, int $idPoliza): int {
    $st = $conn->prepare("UPDATE pagos SET estado_pago = 'Anulado' WHERE id_poliza = ? AND estado_pago IN ('Pendiente', 'Rechazado')");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return generarCuotas($conn, $idPoliza);
}

// Aprobación de un empleado: se generan las cuotas. La póliza se activa recién cuando se registra el primer pago.
function aprobarPoliza(mysqli $conn, int $idPoliza): int {
    $st = $conn->prepare("UPDATE polizas SET fecha_aprobacion = CURDATE() WHERE id_poliza = ? AND estado = 'Pendiente' AND fecha_aprobacion IS NULL");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return generarCuotas($conn, $idPoliza);
}

// Una póliza aprobada pasa a "Activa" cuando tiene su primer pago; la vigencia (1 año) empieza ese día
function activarSiCorresponde(mysqli $conn, int $idPoliza): bool {
    $st = $conn->prepare("UPDATE polizas SET estado = 'Activa', fecha_inicio = CURDATE(), fecha_vencimiento = DATE_ADD(CURDATE(), INTERVAL 1 YEAR)
                          WHERE id_poliza = ? AND estado = 'Pendiente' AND fecha_aprobacion IS NOT NULL");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    if ($st->affected_rows <= 0) return false;
    // Las cuotas que faltan pasan a vencer mes a mes desde el día de activación
    $st = $conn->prepare("UPDATE pagos SET fecha_pago = DATE_ADD(CURDATE(), INTERVAL (nro_cuota - 1) MONTH)
                          WHERE id_poliza = ? AND estado_pago = 'Pendiente' AND nro_cuota IS NOT NULL");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return true;
}

// Marca una cuota como pagada (idempotente) y activa la póliza si era el primer pago
function confirmarCuota(mysqli $conn, int $idPago, string $referencia, string $metodo): array {
    $conn->begin_transaction();
    try {
        $st = $conn->prepare("SELECT id_poliza, estado_pago FROM pagos WHERE id_pago = ? FOR UPDATE");
        $st->bind_param("i", $idPago);
        $st->execute();
        $c = $st->get_result()->fetch_assoc();
        if (!$c || $c['estado_pago'] === 'Anulado') { $conn->rollback(); return ['ok' => false, 'error' => 'La cuota no existe o está anulada']; }
        if ($c['estado_pago'] === 'Confirmado') { $conn->commit(); return ['ok' => true, 'ya_pagada' => true, 'activada' => false]; }

        $up = $conn->prepare("UPDATE pagos SET estado_pago = 'Confirmado', fecha_pagado = NOW(), referencia_transaccion = ?, metodo = ? WHERE id_pago = ?");
        $up->bind_param("ssi", $referencia, $metodo, $idPago);
        $up->execute();
        $activada = activarSiCorresponde($conn, (int)$c['id_poliza']);
        $conn->commit();
        return ['ok' => true, 'ya_pagada' => false, 'activada' => $activada];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

// Cuota que pertenece al cliente indicado (con los datos de su póliza)
function cuotaDeCliente(mysqli $conn, int $idPago, int $idUsuario): ?array {
    $st = $conn->prepare("SELECT pg.id_pago, pg.id_poliza, pg.monto, pg.fecha_pago, pg.estado_pago, pg.nro_cuota, pg.total_cuotas,
                                 p.numero_poliza, p.tipo_poliza, p.cobertura, p.frecuencia_pago, p.estado AS estado_poliza, p.fecha_aprobacion, p.fecha_vencimiento, p.motivo_baja
                          FROM pagos pg
                          JOIN polizas p ON p.id_poliza = pg.id_poliza
                          JOIN clientes c ON c.id_cliente = p.id_cliente
                          WHERE pg.id_pago = ? AND c.id_usuario = ?");
    $st->bind_param("ii", $idPago, $idUsuario);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

// Último día del período que se puede pagar hoy: fin del mes corriente (cuota mensual) o fin del año corriente (cuota anual).
// Es la misma regla de la función de la base fn_cuota_vigente().
function limitePeriodoPago(string $frecuencia): string {
    return $frecuencia === 'Anual' ? date('Y') . '-12-31' : date('Y-m-t');
}

// ¿La cuota ya corresponde al período corriente? Las de meses (o años) futuros no se muestran ni se pagan todavía.
function cuotaEnPeriodo(array $c): bool {
    return $c['fecha_pago'] <= limitePeriodoPago((string)($c['frecuencia_pago'] ?? 'Mensual'));
}

// Cuota que el cliente debe pagar ahora para una póliza (la devuelve fn_cuota_vigente), o null si no hay ninguna
function cuotaVigente(mysqli $conn, int $idPoliza): ?array {
    $st = $conn->prepare("SELECT id_pago, nro_cuota, total_cuotas, monto, fecha_pago FROM pagos WHERE id_pago = fn_cuota_vigente(?)");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

// "octubre de 2026" para los carteles de cuota
function mesAnioAR(string $fecha): string {
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($fecha);
    return $meses[(int)date('n', $t) - 1] . ' de ' . date('Y', $t);
}

// ¿La póliza ya venció? (terminó su vigencia, aunque el sistema todavía no la haya pasado a cancelada)
function polizaVencida(array $p): bool {
    $estado = $p['estado_poliza'] ?? $p['estado'] ?? '';
    $vence = $p['fecha_vencimiento'] ?? null;
    if ($estado === 'Cancelada') return ($p['motivo_baja'] ?? '') === 'vencimiento';
    return $estado === 'Activa' && $vence && $vence < date('Y-m-d');
}

// ¿Se puede pagar esta cuota ahora? Devuelve null si sí, o el motivo
function motivoNoPagable(array $c): ?string {
    if ($c['estado_pago'] === 'Confirmado') return 'Esta cuota ya está paga.';
    if ($c['estado_pago'] === 'Anulado') return 'Esta cuota fue anulada.';
    // Una póliza vencida se puede ver pero no pagar
    if (polizaVencida($c)) return 'La póliza está vencida: no admite pagos. Podés renovarla desde «Mis pólizas».';
    if ($c['estado_poliza'] === 'Cancelada') return 'La póliza está dada de baja.';
    if ($c['estado_poliza'] === 'Pendiente' && !$c['fecha_aprobacion']) return 'La póliza todavía no fue aprobada por un empleado.';
    if (!cuotaEnPeriodo($c)) return 'Esta cuota todavía no está disponible: se puede pagar a partir de su mes.';
    return null;
}

// ---------- Notificaciones al cliente ----------

// Aviso por cuotas vencidas: se avisa una sola vez por cuota (el enlace de pago de la cuota identifica el aviso).
// Se ejecuta cuando el cliente entra a su panel. Solo para pólizas vigentes: las vencidas ya no se pagan.
function avisarCuotasVencidas(mysqli $conn, int $idUsuario): void {
    try {
        $st = $conn->prepare("SELECT pg.id_pago, pg.nro_cuota, pg.total_cuotas, pg.monto, pg.fecha_pago, p.numero_poliza, p.frecuencia_pago
                              FROM pagos pg
                              JOIN polizas p ON p.id_poliza = pg.id_poliza
                              JOIN clientes c ON c.id_cliente = p.id_cliente
                              WHERE c.id_usuario = ? AND p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE()
                                AND pg.estado_pago IN ('Pendiente', 'Rechazado') AND pg.fecha_pago < CURDATE()
                                AND NOT EXISTS (SELECT 1 FROM notificaciones n WHERE n.id_usuario = c.id_usuario AND n.tipo = 'cuota_vencida'
                                                AND n.enlace = CONCAT('pasarela_de_pago_cliente.php?id_pago=', pg.id_pago))");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $c) {
            $cuota = $c['frecuencia_pago'] === 'Anual' ? 'La cuota anual ' . date('Y', strtotime($c['fecha_pago']))
                   : 'La cuota ' . (int)$c['nro_cuota'] . '/' . (int)$c['total_cuotas'] . ' (' . mesAnioAR($c['fecha_pago']) . ')';
            notificar($conn, $idUsuario, 'cuota_vencida', "Cuota vencida de tu póliza {$c['numero_poliza']}",
                      "$cuota de tu póliza {$c['numero_poliza']} venció el " . date('d/m/Y', strtotime($c['fecha_pago']))
                      . ". Si no acreditás el pago, la póliza no será vigente. Pagala ahora con Mercado Pago.",
                      "pasarela_de_pago_cliente.php?id_pago=" . (int)$c['id_pago']);
        }
    } catch (Throwable $e) { /* si todavía no se corrió la migración de notificaciones, se ignora */ }
}

// Deja una alerta para el usuario (aparece en su panel hasta que la marque como leída)
function notificar(mysqli $conn, int $idUsuario, string $tipo, string $titulo, string $mensaje, ?string $enlace = null): void {
    $st = $conn->prepare("INSERT INTO notificaciones (id_usuario, tipo, titulo, mensaje, enlace) VALUES (?, ?, ?, ?, ?)");
    $st->bind_param("issss", $idUsuario, $tipo, $titulo, $mensaje, $enlace);
    $st->execute();
}

function notificacionesSinLeer(mysqli $conn, int $idUsuario): array {
    try {
        // Solo avisos de pólizas ACTIVAS (no vencidas) o PENDIENTES. Se descartan los de pólizas dadas de baja, canceladas o vencidas,
        // los de cuotas que ya se pagaron o se anularon y los de rechazo (el sistema es de autogestión: ya no hay solicitudes rechazadas).
        $st = $conn->prepare("SELECT n.id_notificacion, n.tipo, n.titulo, n.mensaje, n.enlace, n.fecha
                              FROM notificaciones n
                              LEFT JOIN pagos g ON n.enlace = CONCAT('pasarela_de_pago_cliente.php?id_pago=', g.id_pago)
                              LEFT JOIN polizas p ON p.id_poliza = g.id_poliza
                              WHERE n.id_usuario = ? AND n.leida = 0 AND n.tipo <> 'poliza_rechazada'
                                AND (g.id_pago IS NULL OR g.estado_pago IN ('Pendiente', 'Rechazado'))
                                AND (p.id_poliza IS NULL OR p.estado = 'Pendiente' OR (p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE()))
                              ORDER BY n.id_notificacion DESC LIMIT 10");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) { return []; }   // si todavía no se corrió la migración 12
}

// Dibuja las alertas pendientes del cliente (requiere admin_helper.php: h() y csrfToken())
function mostrarNotificaciones(mysqli $conn, int $idUsuario): void {
    foreach (notificacionesSinLeer($conn, $idUsuario) as $n) {
        $alerta = in_array($n['tipo'], ['cuota_vencida', 'cuota_diferencia'], true);
        ?>
        <div class="info-box" style="display:block;border-left-color:<?= $alerta ? '#ff4d4d' : '#27ae60' ?>;margin-bottom:12px;">
            <p><strong><?= $alerta ? '⚠ ' : '🔔 ' ?><?= h($n['titulo']) ?></strong></p>
            <p><?= nl2br(h($n['mensaje'])) ?></p>
            <p style="font-size:12px;"><?= h(date('d/m/Y H:i', strtotime($n['fecha']))) ?></p>
            <form method="POST" action="notificacion_leida.php" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid #dbe4ef;">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$n['id_notificacion'] ?>">
                <?php if ($n['enlace']): ?><a class="btn-submit" style="flex:none;text-decoration:none;text-align:center;padding:8px 16px;font-size:12px;" href="<?= h($n['enlace']) ?>"><?= strpos($n['enlace'], 'pasarela_') === 0 ? 'PAGAR AHORA' : 'IR AL CHAT' ?></a><?php endif; ?>
                <button type="submit" class="btn-cancel" style="flex:none;padding:8px 16px;font-size:12px;height:auto;">ENTENDIDO</button>
            </form>
        </div>
        <?php
    }
}

// Aplica un pago de Mercado Pago (ya consultado a su API) sobre la cuota que corresponde
function aplicarPagoMP(mysqli $conn, array $pago): array {
    $estado = (string)($pago['status'] ?? '');
    if (!preg_match('/^cuota-(\d+)$/', (string)($pago['external_reference'] ?? ''), $m)) {
        return ['ok' => false, 'estado' => $estado, 'error' => 'El pago no corresponde a ninguna cuota.'];
    }
    $idPago = (int)$m[1];
    $st = $conn->prepare("SELECT monto FROM pagos WHERE id_pago = ?");
    $st->bind_param("i", $idPago);
    $st->execute();
    $cuota = $st->get_result()->fetch_assoc();
    if (!$cuota) return ['ok' => false, 'estado' => $estado, 'error' => 'La cuota no existe.'];
    if ($estado !== 'approved') return ['ok' => false, 'estado' => $estado, 'id_pago' => $idPago];

    if (($pago['currency_id'] ?? '') !== 'ARS' || (float)($pago['transaction_amount'] ?? 0) + 0.01 < (float)$cuota['monto']) {
        return ['ok' => false, 'estado' => $estado, 'id_pago' => $idPago, 'error' => 'El importe acreditado no coincide con la cuota.'];
    }
    $r = confirmarCuota($conn, $idPago, (string)($pago['id'] ?? ''), 'Mercado Pago');
    $r['estado'] = $estado;
    $r['id_pago'] = $idPago;
    return $r;
}

// ---------- Cambios de prima (cambio de cobertura, siniestro aceptado) ----------

function ultimaPrima(mysqli $conn, int $idPoliza): ?array {
    $st = $conn->prepare("SELECT prima_final, prima_anual FROM cotizaciones WHERE id_poliza = ? ORDER BY id_cotizacion DESC LIMIT 1");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

// Diferencia entre la prima vieja y la nueva.
//  Mensual: diferencia de una cuota (se suma o resta en la próxima cuota).
//  Anual: diferencia del año proporcional a los días que quedan de vigencia.
function diferenciaCambioPrima(array $pol, array $viejo, array $nuevo): array {
    if (($pol['frecuencia_pago'] ?? 'Mensual') === 'Anual') {
        if ($viejo['prima_anual'] === null || $nuevo['prima_anual'] === null) return ['modo' => 'anual', 'dias' => 0, 'total' => 365, 'monto' => 0.0];
        $ini = strtotime($pol['fecha_inicio']); $fin = strtotime($pol['fecha_vencimiento']); $hoy = strtotime(date('Y-m-d'));
        $total = max(1, (int)round(($fin - $ini) / 86400));
        $dias = max(0, min($total, (int)round(($fin - $hoy) / 86400)));
        return ['modo' => 'anual', 'dias' => $dias, 'total' => $total,
                'monto' => round(((float)$nuevo['prima_anual'] - (float)$viejo['prima_anual']) * $dias / $total, 2)];
    }
    return ['modo' => 'mensual', 'monto' => round((float)$nuevo['prima_final'] - (float)$viejo['prima_final'], 2)];
}

// Después de recalcular la prima de una póliza: actualiza las cuotas.
//  Pendiente aprobada: se rehacen las cuotas.
//  Activa mensual: la cuota del período no cambia; la diferencia se suma/resta en la próxima y de ahí en adelante rige la prima nueva.
//  Activa anual: diferencia proporcional a los días que quedan; si hay que pagar más se genera una orden de pago, si no, un reintegro.
function reajustarCuotasPorPrima(mysqli $conn, int $idPoliza, array $viejo, string $motivo = 'cambio de prima'): array {
    $ninguno = ['modo' => 'ninguno', 'monto' => 0.0, 'mensaje' => ''];
    $st = $conn->prepare("SELECT p.numero_poliza, p.estado, p.fecha_aprobacion, p.frecuencia_pago, p.fecha_inicio, p.fecha_vencimiento, c.id_usuario
                          FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE p.id_poliza = ?");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    $pol = $st->get_result()->fetch_assoc();
    $nuevo = ultimaPrima($conn, $idPoliza);
    if (!$pol || !$nuevo) return $ninguno;
    if ($pol['estado'] === 'Pendiente') {
        if ($pol['fecha_aprobacion']) regenerarCuotas($conn, $idPoliza);
        return ['modo' => 'regenerada', 'monto' => 0.0, 'mensaje' => ''];
    }
    if ($pol['estado'] !== 'Activa') return $ninguno;

    $din = fn($n) => '$ ' . number_format((float)$n, 2, ',', '.');
    $d = diferenciaCambioPrima($pol, $viejo, $nuevo);
    $concepto = mb_substr('Ajuste por ' . $motivo, 0, 60);

    if ($d['modo'] === 'mensual') {
        $limite = limitePeriodoPago('Mensual');
        $q = $conn->prepare("SELECT id_pago, monto, concepto FROM pagos WHERE id_poliza = ? AND estado_pago IN ('Pendiente', 'Rechazado') AND fecha_pago > ? ORDER BY fecha_pago, id_pago");
        $q->bind_param("is", $idPoliza, $limite);
        $q->execute();
        $filas = $q->get_result()->fetch_all(MYSQLI_ASSOC);
        $up = $conn->prepare("UPDATE pagos SET monto = ?, concepto = ? WHERE id_pago = ?");
        foreach ($filas as $i => $f) {
            $monto = (float)$nuevo['prima_final'];
            $con = null;
            if ($i === 0) {
                $previo = (!empty($f['concepto']) && strpos($f['concepto'], 'Ajuste') === 0) ? round((float)$f['monto'] - (float)$viejo['prima_final'], 2) : 0.0;   // ajuste anterior todavía sin pagar
                $ajuste = round($d['monto'] + $previo, 2);
                if (abs($ajuste) >= 0.01) { $monto = max(0.01, round($monto + $ajuste, 2)); $con = $concepto; }
            }
            $up->bind_param("dsi", $monto, $con, $f['id_pago']);
            $up->execute();
        }
        $msg = $filas ? 'La cuota del período no cambia. Desde la próxima, la cuota es de ' . $din($nuevo['prima_final'])
                . (abs($d['monto']) >= 0.01 ? ($d['monto'] > 0 ? ' y en la próxima se suma la diferencia de ' : ' y en la próxima se descuenta la diferencia de ') . $din(abs($d['monto'])) : '') . '.' : '';
        return ['modo' => 'mensual', 'monto' => $d['monto'], 'mensaje' => $msg];
    }

    $dif = $d['monto'];
    if ($dif >= 0.01) {
        $ins = $conn->prepare("INSERT INTO pagos (id_poliza, fecha_pago, monto, estado_pago, concepto) VALUES (?, CURDATE(), ?, 'Pendiente', ?)");
        $ins->bind_param("ids", $idPoliza, $dif, $concepto);
        $ins->execute();
        $idPago = (int)$conn->insert_id;
        notificar($conn, (int)$pol['id_usuario'], 'cuota_diferencia', "Orden de pago por diferencia en tu póliza {$pol['numero_poliza']}",
                  "Por el $motivo y los {$d['dias']} días de vigencia que quedan, tenés que pagar una diferencia de " . $din($dif) . ".",
                  "pasarela_de_pago_cliente.php?id_pago=$idPago");
        return ['modo' => 'anual', 'monto' => $dif, 'mensaje' => 'Se generó una orden de pago por la diferencia de ' . $din($dif) . ' (proporcional a ' . $d['dias'] . ' días).'];
    }
    if ($dif <= -0.01) {
        $monto = -$dif;
        $mot = mb_substr("Reintegro por $motivo, póliza {$pol['numero_poliza']} ({$d['dias']} días)", 0, 255);
        $ins = $conn->prepare("INSERT INTO devoluciones (id_poliza, monto, motivo) VALUES (?, ?, ?)");
        $ins->bind_param("ids", $idPoliza, $monto, $mot);
        $ins->execute();
        notificar($conn, (int)$pol['id_usuario'], 'reintegro', "Te corresponde un reintegro por tu póliza {$pol['numero_poliza']}",
                  "Por el $motivo te corresponde un reintegro de " . $din($monto) . ". Un empleado lo gestiona y te avisamos cuando esté realizado.", null);
        return ['modo' => 'anual', 'monto' => $dif, 'mensaje' => 'Te corresponde un reintegro de ' . $din($monto) . ' (proporcional a ' . $d['dias'] . ' días). Quedó registrado.'];
    }
    return ['modo' => 'anual', 'monto' => 0.0, 'mensaje' => 'No hay diferencia para cobrar ni reintegrar.'];
}

// Reevaluación anual: en los meses 10, 11 y 12 de vigencia se avisa al cliente (una vez por mes y póliza), con acceso al chat
function avisarReevaluacion(mysqli $conn, int $idUsuario): void {
    try {
        $st = $conn->prepare("SELECT p.numero_poliza, p.fecha_vencimiento, TIMESTAMPDIFF(MONTH, p.fecha_inicio, CURDATE()) + 1 AS mes
                              FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente
                              WHERE c.id_usuario = ? AND p.estado = 'Activa' AND p.fecha_vencimiento >= CURDATE() AND p.fecha_solicitud_baja IS NULL
                                AND TIMESTAMPDIFF(MONTH, p.fecha_inicio, CURDATE()) + 1 >= 10");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        $ck = $conn->prepare("SELECT 1 FROM notificaciones WHERE id_usuario = ? AND tipo = 'reevaluacion' AND titulo = ? LIMIT 1");
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $p) {
            $mes = min(12, (int)$p['mes']);
            $titulo = "Reevaluación anual de tu póliza {$p['numero_poliza']} (mes $mes de 12)";
            $ck->bind_param("is", $idUsuario, $titulo);
            $ck->execute();
            if ($ck->get_result()->fetch_row()) continue;
            notificar($conn, $idUsuario, 'reevaluacion', $titulo,
                      "Tu póliza vence el " . date('d/m/Y', strtotime($p['fecha_vencimiento'])) . ". Al vencer se reevalúa: si no tenés deuda ni baja solicitada, se renueva sola con la misma cobertura y el valor actualizado de tu bien. Si querés cambiar algo, escribinos por el chat.",
                      'chat_cliente.php');
        }
    } catch (Throwable $e) { /* sin la tabla de notificaciones se ignora */ }
}

// ---------- Cambio de forma de pago (mensual <-> anual) en una póliza activa ----------

// Calcula qué pasa si el cliente cambia la forma de pago (sin guardar nada).
//  Mensual -> Anual: las cuotas mensuales sin pagar se reemplazan por un único pago = prima anual (con descuento) x cuotas que faltaban / 12.
//  Anual -> Mensual: del costo de los meses que quedan (a la nueva prima mensual) se descuenta la parte del año ya pagada y no usada.
//  Si además cambia la cobertura, la diferencia queda incluida en el cálculo.
function planCambioFormaPago(mysqli $conn, array $pol, array $viejo, array $nuevo, string $frecNueva, bool $cambiaCobertura): array {
    $din = fn($n) => '$ ' . number_format((float)$n, 2, ',', '.');
    $idPoliza = (int)$pol['id_poliza'];
    if ($frecNueva === 'Anual') {
        $st = $conn->prepare("SELECT COUNT(*) AS n FROM pagos WHERE id_poliza = ? AND estado_pago = 'Pendiente'");
        $st->bind_param("i", $idPoliza);
        $st->execute();
        $p = (int)$st->get_result()->fetch_assoc()['n'];
        if ($p < 1) return ['ok' => false, 'motivo' => 'No quedan cuotas mensuales por pagar: no hay nada que pasar a pago anual. El cambio se puede hacer al renovar.'];
        if ((float)$nuevo['prima_anual'] <= 0) return ['ok' => false, 'motivo' => 'No se pudo calcular la prima anual.'];
        $ajuste = $cambiaCobertura ? round((float)$nuevo['prima_final'] - (float)$viejo['prima_final'], 2) : 0.0;
        $monto = max(0.01, round((float)$nuevo['prima_anual'] * $p / 12 + $ajuste, 2));
        $texto = "Pasás a pago anual. Las $p cuotas mensuales que te faltaban se reemplazan por un único pago de " . $din($monto)
               . " (prima anual con " . number_format((float)$nuevo['descuento_anual'], 2, ',', '.') . "% de descuento, proporcional a $p de 12 meses"
               . ($ajuste != 0.0 ? ", más la diferencia de cobertura del período ya pagado: " . $din($ajuste) : '') . "). Se genera una orden de pago.";
        return ['ok' => true, 'modo' => 'a_anual', 'monto' => $monto, 'pendientes' => $p, 'texto' => $texto];
    }
    // Anual -> Mensual
    if ($viejo['prima_anual'] === null) return ['ok' => false, 'motivo' => 'No hay una prima anual vigente para comparar.'];
    $ini = strtotime($pol['fecha_inicio']); $fin = strtotime($pol['fecha_vencimiento']); $hoy = strtotime(date('Y-m-d'));
    $total = max(1, (int)round(($fin - $ini) / 86400));
    $dias = max(0, min($total, (int)round(($fin - $hoy) / 86400)));
    if ($dias < 1) return ['ok' => false, 'motivo' => 'La póliza está por vencer: el cambio de forma de pago se puede hacer al renovar.'];
    $f = $dias / $total;
    $m = max(1, (int)round(12 * $f));
    $credito = round((float)$viejo['prima_anual'] * $f, 2);
    $costo = round((float)$nuevo['prima_final'] * $m, 2);
    $neto = round($costo - $credito, 2);
    if ($neto >= 0.01) {
        $texto = "Pasás a pago mensual por los $m meses que quedan de vigencia (" . $din($nuevo['prima_final']) . " por mes = " . $din($costo) . "). Se descuenta la parte del año que ya pagaste y no usaste (" . $din($credito)
               . " por $dias días): vas a pagar $m cuotas de unos " . $din($neto / $m) . ". La primera vence hoy.";
    } else {
        $texto = "Pasás a pago mensual. Lo que ya pagaste por los $dias días que quedan (" . $din($credito) . ") supera el costo de los meses restantes (" . $din($costo) . "): te corresponde un reintegro de " . $din(abs($neto)) . " y no hay cuotas para pagar.";
    }
    return ['ok' => true, 'modo' => 'a_mensual', 'neto' => $neto, 'meses' => $m, 'dias' => $dias, 'texto' => $texto];
}

// Aplica el cambio de forma de pago calculado por planCambioFormaPago (dentro de la transacción del que llama). Devuelve el mensaje para el cliente.
function aplicarCambioFormaPago(mysqli $conn, int $idPoliza, array $pol, array $plan, string $frecNueva): string {
    $din = fn($n) => '$ ' . number_format((float)$n, 2, ',', '.');
    $st = $conn->prepare("SELECT c.id_usuario FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE p.id_poliza = ?");
    $st->bind_param("i", $idPoliza);
    $st->execute();
    $idUsuario = (int)$st->get_result()->fetch_assoc()['id_usuario'];
    $numero = $pol['numero_poliza'];

    $up = $conn->prepare("UPDATE polizas SET frecuencia_pago = ? WHERE id_poliza = ?");
    $up->bind_param("si", $frecNueva, $idPoliza);
    $up->execute();
    $an = $conn->prepare("UPDATE pagos SET estado_pago = 'Anulado' WHERE id_poliza = ? AND estado_pago IN ('Pendiente', 'Rechazado')");
    $an->bind_param("i", $idPoliza);
    $an->execute();

    if ($plan['modo'] === 'a_anual') {
        $monto = (float)$plan['monto'];
        $concepto = 'Pago anual del resto de la vigencia';
        $ins = $conn->prepare("INSERT INTO pagos (id_poliza, fecha_pago, monto, estado_pago, concepto) VALUES (?, CURDATE(), ?, 'Pendiente', ?)");
        $ins->bind_param("ids", $idPoliza, $monto, $concepto);
        $ins->execute();
        $idPago = (int)$conn->insert_id;
        notificar($conn, $idUsuario, 'cuota_diferencia', "Orden de pago anual de tu póliza $numero",
                  "Pasaste a pago anual. Tenés que pagar " . $din($monto) . " por el resto de la vigencia.", "pasarela_de_pago_cliente.php?id_pago=$idPago");
        return "Pasaste a pago anual: tenés una orden de pago de " . $din($monto) . ".";
    }

    $neto = (float)$plan['neto'];
    $m = (int)$plan['meses'];
    if ($neto >= 0.01) {
        $ins = $conn->prepare("INSERT INTO pagos (id_poliza, fecha_pago, monto, estado_pago, nro_cuota, total_cuotas, concepto)
                               VALUES (?, DATE_ADD(CURDATE(), INTERVAL ? MONTH), ?, 'Pendiente', ?, ?, ?)");
        $porCuota = round($neto / $m, 2);
        $primero = 0;
        for ($i = 1; $i <= $m; $i++) {
            $monto = $i < $m ? $porCuota : round($neto - $porCuota * ($m - 1), 2);
            $monto = max(0.01, $monto);
            $meses = $i - 1;
            $concepto = mb_substr("Cuota $i/$m por cambio a pago mensual", 0, 60);
            $ins->bind_param("iidiis", $idPoliza, $meses, $monto, $i, $m, $concepto);
            $ins->execute();
            if ($i === 1) $primero = (int)$conn->insert_id;
        }
        notificar($conn, $idUsuario, 'cuota_diferencia', "Cambiaste a pago mensual la póliza $numero",
                  "Quedaron $m cuotas mensuales de unos " . $din($porCuota) . ". La primera vence hoy.", "pasarela_de_pago_cliente.php?id_pago=$primero");
        return "Pasaste a pago mensual: $m cuotas de unos " . $din($porCuota) . " (la primera vence hoy).";
    }
    if ($neto <= -0.01) {
        $monto = abs($neto);
        $mot = mb_substr("Reintegro por cambio a pago mensual, póliza $numero ({$plan['dias']} días)", 0, 255);
        $ins = $conn->prepare("INSERT INTO devoluciones (id_poliza, monto, motivo) VALUES (?, ?, ?)");
        $ins->bind_param("ids", $idPoliza, $monto, $mot);
        $ins->execute();
        notificar($conn, $idUsuario, 'reintegro', "Te corresponde un reintegro por tu póliza $numero",
                  "Por el cambio a pago mensual te corresponde un reintegro de " . $din($monto) . ". Un empleado lo gestiona y te avisamos cuando esté realizado.", null);
        return "Pasaste a pago mensual. Te corresponde un reintegro de " . $din($monto) . ".";
    }
    return "Pasaste a pago mensual.";
}
?>
