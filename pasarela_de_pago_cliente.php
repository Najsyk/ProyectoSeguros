<?php
include("admin_helper.php");
require_once __DIR__ . "/pagos_helper.php";
requerirRol(['Cliente']);

$cuota = cuotaDeCliente($conn, (int)($_GET['id_pago'] ?? 0), (int)$_SESSION['id_usuario']);
$motivo = $cuota ? motivoNoPagable($cuota) : 'No se encontró la cuota.';

// Datos del bien asegurado (tipo + marca + modelo)
$bien = '';
if ($cuota) {
    $tablas = ['Auto' => 'poliza_auto', 'Moto' => 'poliza_moto', 'Bicicleta' => 'poliza_bici', 'Bienes personales' => 'poliza_bienespersonales'];
    $d = filaDetalle($conn, $tablas[$cuota['tipo_poliza']], (int)$cuota['id_poliza']);
    $bien = trim($cuota['tipo_poliza'] . ' · ' . trim(($d['marca'] ?? '') . ' ' . ($d['modelo'] ?? '')), ' ·');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pagar cuota - Mercado Pago</title>
<link rel="stylesheet" href="styles.css">
<style>
    .resumen-item { display:flex; justify-content:space-between; gap:12px; margin-bottom:12px; border-bottom:1px dashed #ccc; padding-bottom:8px; font-size:14px; }
    .resumen-total { display:flex; justify-content:space-between; font-size:19px; font-weight:bold; color:#333; margin-top:16px; }
    .btn-mp { background:#009ee3; color:#fff; font-weight:bold; font-size:16px; padding:14px; border-radius:10px; border:none; width:100%; cursor:pointer; }
    .btn-mp:hover { background:#007ebd; }
    .btn-mp:disabled { opacity:.6; cursor:not-allowed; }
</style>
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="registro_pagos.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">PAGAR CUOTA</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="consultar_polizas.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:460px !important; margin-top:40px;">
<?php if ($motivo): ?>
    <div class="aviso-error"><?= h($motivo) ?></div>
    <div class="form-action"><button type="button" class="btn-submit" onclick="window.location.href='registro_pagos.php'">VOLVER A MIS PAGOS</button></div>
<?php else: ?>
    <div style="background:#fff;border-radius:15px;padding:20px;border-left:5px solid #009ee3;">
        <div class="resumen-item"><span><strong>Póliza</strong></span><span><?= h($cuota['numero_poliza']) ?></span></div>
        <div class="resumen-item"><span><strong>Bien asegurado</strong></span><span><?= h($bien) ?></span></div>
        <?php if ($cuota['cobertura']): ?><div class="resumen-item"><span><strong>Cobertura</strong></span><span><?= h($cuota['cobertura']) ?></span></div><?php endif; ?>
        <div class="resumen-item"><span><strong>Forma de pago</strong></span><span><?= h($cuota['frecuencia_pago']) ?></span></div>
        <?php if ($cuota['nro_cuota']): ?><div class="resumen-item"><span><strong>Cuota</strong></span><span><?= (int)$cuota['nro_cuota'] ?> de <?= (int)$cuota['total_cuotas'] ?></span></div><?php endif; ?>
        <div class="resumen-item"><span><strong>Vencimiento</strong></span><span><?= h(date('d/m/Y', strtotime($cuota['fecha_pago']))) ?></span></div>
        <div class="resumen-total"><span>Total a pagar:</span><span style="color:#009ee3;"><?= h(dineroAR($cuota['monto'])) ?></span></div>
    </div>

    <p style="text-align:center;font-size:13px;margin:14px 0;">Al continuar vas a pasar a la plataforma segura de Mercado Pago. Cuando termines, volvés acá.</p>
    <button class="btn-mp" id="btn-pagar" type="button" onclick="iniciarPago()">Pagar con Mercado Pago</button>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

<?php if (!$motivo): ?>
    const ID_PAGO = <?= (int)$cuota['id_pago'] ?>;
    const CSRF = <?= json_encode(csrfToken()) ?>;

    function iniciarPago() {
        const boton = document.getElementById('btn-pagar');
        boton.textContent = 'Procesando...';
        boton.disabled = true;

        fetch('crear_preferencia.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_pago: ID_PAGO, csrf: CSRF })
        })
        .then(function (r) { return r.text(); })
        .then(function (texto) {
            var data;
            try { data = JSON.parse(texto); } catch (e) { console.error('Respuesta cruda de PHP:', texto); throw new Error('Error en el servidor.'); }
            if (data.link_de_pago) { window.location.href = data.link_de_pago; return; }
            console.error(data);
            alert((data.error || 'Error desconocido') + (data.detalle ? '\n\n' + data.detalle : ''));
            reset();
        })
        .catch(function (e) { alert(e.message || 'No se pudo conectar con el servidor.'); reset(); });
    }
    function reset() {
        const boton = document.getElementById('btn-pagar');
        boton.textContent = 'Pagar con Mercado Pago';
        boton.disabled = false;
    }
<?php endif; ?>
</script>
</body>
</html>
