<?php
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);

// Cuotas de las pólizas del cliente. Las anuladas no se muestran: son restos de cuotas rehechas (por una edición) o canceladas.
$st = $conn->prepare("SELECT pg.id_pago, pg.fecha_pago, pg.fecha_pagado, pg.monto, pg.estado_pago, pg.nro_cuota, pg.total_cuotas,
                             p.numero_poliza, p.tipo_poliza, p.frecuencia_pago, p.estado AS estado_poliza, p.fecha_aprobacion, p.fecha_vencimiento, p.motivo_baja
                      FROM pagos pg
                      JOIN polizas p ON p.id_poliza = pg.id_poliza
                      JOIN clientes c ON c.id_cliente = p.id_cliente
                      WHERE c.id_usuario = ? AND pg.estado_pago <> 'Anulado'
                      ORDER BY pg.fecha_pago DESC, pg.id_pago DESC LIMIT 150");
$st->bind_param("i", $_SESSION['id_usuario']);
$st->execute();
$todas = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Solo lo relevante para el período contratado:
//  * lo ya pagado (historial);
//  * lo que falta pagar del período corriente (el mes, o el año si paga por año), incluidas las vencidas, y solo de pólizas vigentes.
// Las cuotas de meses o años futuros no se muestran hasta que llegue su período, ni las de pólizas canceladas o vencidas.
$cuotas = array_values(array_filter($todas, function ($c) {
    if ($c['estado_pago'] === 'Confirmado') return true;
    $vigente = ($c['estado_poliza'] === 'Pendiente' && $c['fecha_aprobacion']) || ($c['estado_poliza'] === 'Activa' && !polizaVencida($c));
    if (!$vigente) return false;
    $limite = $c['frecuencia_pago'] === 'Anual' ? date('Y') . '-12-31' : date('Y-m-t');
    if ($c['fecha_pago'] > $limite) return false;
    if ($c['estado_poliza'] === 'Activa' && $c['fecha_vencimiento'] && $c['fecha_pago'] > $c['fecha_vencimiento']) return false;
    return true;
}));

function estadoCuota(array $c): array {
    if ($c['estado_pago'] === 'Confirmado') return ['PAGADO', 'estado-ok'];
    if ($c['estado_pago'] === 'Rechazado') return ['RECHAZADO', 'estado-malo'];
    return $c['fecha_pago'] < date('Y-m-d') ? ['VENCIDO', 'estado-malo'] : ['PENDIENTE', 'estado-pendiente'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registros de pago</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="consultar_polizas.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">REGISTROS DE PAGO</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="consultar_polizas.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container sin-zoom" style="max-width:900px !important; margin-top:30px;">
    <div class="perfil-titulo" style="margin-top:0;">MIS CUOTAS</div>
    <p style="font-size:12px;text-align:center;color:#1e5a8e;margin-top:0;">Se muestran las cuotas que ya pagaste y las del período en curso.</p>
    <?php if (!$cuotas): ?><p style="text-align:center;font-weight:bold;font-size:14px;">Todavía no tenés cuotas emitidas. Se generan cuando un empleado aprueba tu póliza.</p><?php else: ?>
    <div class="tabla-wrap">
        <table class="tabla-grid">
            <thead><tr><th>Póliza</th><th>Cuota</th><th>Vence</th><th>Pagada el</th><th class="derecha">Monto</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($cuotas as $c): [$texto, $clase] = estadoCuota($c);
                $anual = $c['frecuencia_pago'] === 'Anual';
                $pagable = in_array($c['estado_pago'], ['Pendiente', 'Rechazado'], true) && ($c['estado_poliza'] === 'Activa' || $c['fecha_aprobacion']); ?>
            <tr class="fila-dato">
                <td><strong><?= h($c['numero_poliza']) ?></strong><br><small><?= h($c['tipo_poliza']) ?></small></td>
                <td><?= $anual ? 'Anual ' . h(date('Y', strtotime($c['fecha_pago']))) : ($c['nro_cuota'] ? (int)$c['nro_cuota'] . ' de ' . (int)$c['total_cuotas'] : '-') ?></td>
                <td><?= h(date('d/m/Y', strtotime($c['fecha_pago']))) ?></td>
                <td><?= $c['fecha_pagado'] ? h(date('d/m/Y', strtotime($c['fecha_pagado']))) : '-' ?></td>
                <td class="derecha"><strong><?= h(dineroAR($c['monto'])) ?></strong></td>
                <td><span class="etiqueta-estado <?= $clase ?>"><?= $texto ?></span></td>
                <td class="celda-acciones">
                    <?php if ($pagable): ?><a class="btn-accion" href="pasarela_de_pago_cliente.php?id_pago=<?= (int)$c['id_pago'] ?>">Pagar</a><?php endif; ?>
                    <a class="btn-accion oscuro" href="descargar_cuota.php?id_pago=<?= (int)$c['id_pago'] ?>" title="Descargar la cuota en PDF">PDF</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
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
