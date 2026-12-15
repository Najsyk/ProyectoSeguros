<?php
// Cotizador del empleado: auto, moto, bicicleta y bienes personales SIN pedir DNI, chasis ni motor.
// Muestra el valor de referencia y la prima mensual/anual de las 3 coberturas. Desde cada cobertura se continúa con la contratación
// (alta_poliza.php), donde recién se pide el DNI del cliente y el resto de los datos.
include("admin_helper.php");
requerirRol(['Empleado']);
$b = [];   // bien_campos.php: sin valores previos
$marcasIni = array_values(array_filter(listaMarcas($conn, 'Auto'), fn($m) => mb_strtoupper($m) !== 'OTRA'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cotizar</title>
<link rel="stylesheet" href="styles.css">
<style>
    .form-group select { width:100%; padding:12px; border-radius:10px; border:none; background:#fff; color:#333; font-weight:500; text-align-last:center; box-sizing:border-box; }
    .planes { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; margin-top:12px; }
    .plan { background:#fff; border-radius:14px; padding:14px 16px; border-top:5px solid #4facfe; color:#333; display:flex; flex-direction:column; gap:6px; }
    .plan.sel { border-top-color:#27ae60; box-shadow:0 0 0 2px #27ae60 inset; }
    .plan h4 { margin:0; color:#1e5a8e; font-size:15px; text-transform:uppercase; }
    .plan .anual { font-size:15px; }
    .plan details { font-size:12px; }
    .plan details summary { cursor:pointer; font-weight:bold; color:#1e5a8e; }
    .plan .btn-accion { margin-top:auto; }
    .opcionales { background:rgba(255,255,255,.3); border-radius:12px; padding:8px 12px; }
    .opcionales summary { cursor:pointer; font-weight:bold; color:#1e5a8e; }
</style>
</head>
<body>
<div class="header-top" style="justify-content:flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);font-size:18px;">COTIZAR</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin:0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="empleado.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container sin-zoom" style="max-width:900px !important; margin-top:30px;">
    <p style="font-size:13px;color:#1e5a8e;text-align:center;">
        Cotizá con los datos que te pasó el cliente: no hace falta el DNI, el chasis ni el motor. Vas a ver el valor y lo que pagaría con cada cobertura.
        Si decide contratar, seguís desde acá y recién ahí se piden el DNI y el resto de los datos.
    </p>

    <form id="form-cot" class="form-cliente" autocomplete="off" novalidate style="max-width:520px;margin:0 auto;">
        <div class="form-group"><label>¿QUÉ SE COTIZA?</label>
            <select id="tipo">
                <option value="Auto">AUTO</option>
                <option value="Moto">MOTO</option>
                <option value="Bicicleta">BICICLETA</option>
                <option value="Bienes personales">BIENES PERSONALES</option>
            </select></div>

        <!-- Vehículos (auto, moto, bicicleta) -->
        <div id="sec-veh" style="display:flex;flex-direction:column;gap:12px;">
            <div class="form-group"><label>MARCA</label>
                <select id="v-marca"><option value="" disabled selected>Seleccionar</option>
                    <?php foreach ($marcasIni as $m): ?><option value="<?= h($m) ?>"><?= h($m) ?></option><?php endforeach; ?>
                </select></div>
            <div class="form-group"><label>MODELO</label>
                <select id="v-modelo"><option value="" disabled selected>Seleccione primero la marca</option></select></div>
            <div class="form-group"><label>AÑO</label>
                <input type="number" id="v-anio" min="1980" max="<?= (int)date('Y') + 1 ?>" placeholder="Ej: 2021"></div>
            <div class="form-group"><label>USO</label>
                <select id="v-uso"></select></div>
            <div class="form-group" id="g-comb"><label>TIPO DE COMBUSTIBLE</label>
                <select id="v-comb"><option value="" disabled selected>Seleccionar</option>
                    <option value="nafta">NAFTA</option><option value="gasoil">GASOIL</option><option value="gnc">GNC</option><option value="otros">OTROS</option>
                </select></div>
        </div>

        <!-- Bienes personales: categoría > tipo > marca > modelo (catálogo) + suma asegurada -->
        <div id="sec-bien" style="display:none;flex-direction:column;gap:12px;">
            <?php include __DIR__ . '/bien_campos.php'; ?>
            <div class="form-group"><label>SUMA ASEGURADA <br> (pesos)</label>
                <input type="number" name="suma_asegurada" min="1" step="0.01"></div>
        </div>

        <div class="form-group"><label>COBERTURA (opcional)</label>
            <select id="cobertura"></select></div>

        <details class="opcionales">
            <summary>DATOS OPCIONALES DEL CLIENTE (afinan la cotización)</summary>
            <div class="form-group" style="margin-top:10px;"><label>LOCALIDAD</label>
                <input type="text" id="localidad" list="lista-localidades" placeholder="Localidad / barrio" maxlength="100">
                <datalist id="lista-localidades"></datalist></div>
            <div class="form-group" style="margin-top:10px;"><label>FECHA DE NACIMIENTO</label>
                <input type="date" id="fnac"></div>
        </details>

        <button type="submit" class="btn-submit" id="btn-cotizar">COTIZAR</button>
    </form>

    <div id="resultado"></div>
</div>

<script src="mayusculas.js"></script>
<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var COB = { veh: ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'], bien: <?= json_encode(COBERTURAS_BIENES, JSON_UNESCAPED_UNICODE) ?> };
    var USOS = {
        Auto: [['particular', 'PARTICULAR'], ['laboral', 'LABORAL'], ['plataformas-digitales', 'PLATAFORMAS DIGITALES'], ['servicio-publico', 'SERVICIO PÚBLICO']],
        Moto: [['particular', 'PARTICULAR'], ['comercial', 'COMERCIAL'], ['recreativo', 'RECREATIVO']],
        Bicicleta: [['particular', 'PARTICULAR'], ['comercial', 'COMERCIAL']]
    };
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function json(url, o) { return fetch(url, o).then(function (r) { return r.json(); }); }
    function tipo() { return $('tipo').value; }
    function esBien() { return tipo() === 'Bienes personales'; }
    function esBici() { return tipo() === 'Bicicleta'; }
    function opciones(sel, ph, items) {
        sel.innerHTML = '<option value="" disabled selected>' + esc(ph) + '</option>' +
            items.map(function (i) { return '<option value="' + esc(i[0]) + '">' + esc(i[1]) + '</option>'; }).join('');
    }

    function ajustar() {
        var t = tipo();
        $('sec-veh').style.display = esBien() ? 'none' : 'flex';
        $('sec-bien').style.display = esBien() ? 'flex' : 'none';
        $('g-comb').style.display = t === 'Auto' ? '' : 'none';
        $('v-anio').placeholder = esBici() ? 'Año de fabricación' : 'Ej: 2021';
        if (!esBien()) {
            $('v-uso').innerHTML = '<option value="" disabled selected>Seleccionar</option>' + USOS[t].map(function (u) { return '<option value="' + u[0] + '">' + u[1] + '</option>'; }).join('');
        }
        var lista = esBien() ? COB.bien : COB.veh;
        $('cobertura').innerHTML = '<option value="">Ver las 3 coberturas</option>' +
            lista.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c.toUpperCase()) + '</option>'; }).join('');
        $('resultado').innerHTML = '';
    }

    function cargarMarcas() {
        BICIS = [];
        opciones($('v-marca'), 'Seleccionar', []);
        opciones($('v-modelo'), 'Seleccione primero la marca', []);
        json('vehiculo_api.php?accion=marcas&tipo=' + tipo()).then(function (r) {
            opciones($('v-marca'), 'Seleccionar', (r.marcas || []).map(function (m) { return [m, m]; }));
        });
    }
    var BICIS = [];
    $('tipo').addEventListener('change', function () { ajustar(); if (!esBien()) cargarMarcas(); });

    $('v-marca').addEventListener('change', function () {
        opciones($('v-modelo'), 'Cargando...', []);
        var armar = function (items) { opciones($('v-modelo'), items.length ? 'Seleccionar' : 'Esta marca no tiene modelos cargados', items); };
        if (esBici()) {
            json('bicicletas_api.php?accion=modelos&marca=' + encodeURIComponent($('v-marca').value)).then(function (r) {
                BICIS = r.modelos || [];
                armar(BICIS.map(function (m) { return [m.id_modelo, m.modelo + ' · R' + parseFloat(m.rodado) + ' · ' + m.tipo + ' · ' + m.material]; }));
            });
        } else {
            json('modelos.php?tipo=' + tipo() + '&marca=' + encodeURIComponent($('v-marca').value)).then(function (l) {
                armar(l.map(function (m) { return [m, m]; }));
            });
        }
    });

    fetch('localidades.php').then(function (r) { return r.json(); }).then(function (l) {
        var dl = $('lista-localidades');
        l.forEach(function (n) { var o = document.createElement('option'); o.value = n; dl.appendChild(o); });
    }).catch(function () {});

    // Datos del formulario
    function datos() {
        var d = new URLSearchParams(), t = tipo();
        d.set('tipo', t);
        if (esBien()) {
            d.set('id_categoria', $('bien-categoria').value);
            d.set('id_tipo_bien', $('bien-tipo').value);
            d.set('marca', $('bien-marca').value);
            d.set('marca_otra', $('bien-marca-otra').value.trim());
            var im = $('bien-modelo').value;
            d.set('id_modelo', /^[0-9]+$/.test(im) ? im : '');
            d.set('modelo', $('bien-modelo-texto').value.trim());
            d.set('suma_asegurada', document.querySelector('[name="suma_asegurada"]').value);
        } else {
            d.set('marca', $('v-marca').value);
            d.set('anio', $('v-anio').value.trim());
            d.set('uso', $('v-uso').value);
            if (esBici()) d.set('id_modelo', $('v-modelo').value);
            else { d.set('modelo', $('v-modelo').value); if (t === 'Auto') d.set('combustible', $('v-comb').value); }
        }
        d.set('cobertura', $('cobertura').value);
        d.set('localidad', $('localidad').value.trim());
        d.set('fecha_nacimiento', $('fnac').value);
        return d;
    }

    // Parámetros que se llevan a la contratación (los datos reales del cliente se usan allá)
    function continuar(d, cob) {
        var c = new URLSearchParams();
        ['tipo', 'marca', 'modelo', 'anio', 'uso', 'combustible', 'id_modelo', 'id_categoria', 'id_tipo_bien', 'marca_otra', 'suma_asegurada'].forEach(function (k) {
            var v = d.get(k); if (v) c.set(k, v);
        });
        c.set('cobertura', cob);
        return 'alta_poliza.php?' + c.toString();
    }

    function render(r, d) {
        var caja = $('resultado');
        if (!r.ok) { caja.innerHTML = '<div class="aviso-rojo">' + esc(r.motivo) + '</div>'; return; }
        var h = '<div class="tarjeta"><h3>' + esc(r.etiqueta_valor) + ' · ' + esc(r.titulo) + '</h3><div class="monto-grande">' + esc(r.valor_txt) + '</div>';
        if (r.fuente) h += '<div class="chica">Fuente: ' + esc(r.fuente) + '</div>';
        if (r.detalle_valor.length) h += '<table style="margin-top:6px;">' + r.detalle_valor.map(function (f) { return '<tr><td>' + esc(f[0]) + '</td><td>' + esc(f[1]) + '</td></tr>'; }).join('') + '</table>';
        h += '</div><div class="planes">';
        r.planes.forEach(function (p) {
            var det = '<div>Prima básica mensual ' + esc(p.base_txt) + '</div>' +
                p.recargos.map(function (x) { return '<div>+ ' + esc(x.pct) + '% ' + esc(x.concepto) + '</div>'; }).join('') +
                p.descuentos.map(function (x) { return '<div>− ' + esc(x.pct) + '% ' + esc(x.concepto) + '</div>'; }).join('');
            h += '<div class="plan' + (p.seleccionada ? ' sel' : '') + '"><h4>' + esc(p.cobertura) + (p.seleccionada ? ' ✔' : '') + '</h4>' +
                '<div class="monto-grande">' + esc(p.mensual_txt) + '</div><div class="chica">por mes (12 cuotas)</div>' +
                '<div class="anual">Pago anual: <strong>' + esc(p.anual_txt) + '</strong></div>' +
                '<div class="chica">' + esc(p.descuento) + '% de descuento · ahorrás ' + esc(p.ahorro_txt) + '</div>' +
                '<details><summary>¿Cómo se calculó?</summary>' + det + '</details>' +
                '<a class="btn-accion" href="' + esc(continuar(d, p.cobertura)) + '">CONTRATAR CON ESTA COBERTURA</a></div>';
        });
        h += '</div>';
        h += r.avisos.map(function (a) { return '<div class="aviso-amarillo">' + esc(a) + '</div>'; }).join('');
        caja.innerHTML = h;
        caja.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    $('form-cot').addEventListener('submit', function (e) {
        e.preventDefault();
        var d = datos();
        $('btn-cotizar').disabled = true;
        $('resultado').innerHTML = '<div class="tarjeta">Cotizando…</div>';
        fetch('cotizacion_api.php', { method: 'POST', body: d }).then(function (r) { return r.json(); })
            .then(function (r) { render(r, d); })
            .catch(function () { $('resultado').innerHTML = '<div class="aviso-rojo">No se pudo cotizar ahora. Probá de nuevo.</div>'; })
            .then(function () { $('btn-cotizar').disabled = false; });
    });

    var menuBtn = $('menu-btn'), dropdownMenu = $('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    ajustar();
})();
</script>
<script src="bienes_ayuda.js"></script>
</body>
</html>
