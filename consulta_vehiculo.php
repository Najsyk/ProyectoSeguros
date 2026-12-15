<?php
// Consulta de autos, motos y bicicletas: valor de referencia (con fuente y fecha), valor estimado de la cuota mensual y características.
// Cotización inicial: solo se piden tipo, marca, modelo y año. El chasis y el motor se piden recién al contratar.
// Disponible para cliente, empleado y administrador. Es solo lectura: no crea ni modifica pólizas.
include("admin_helper.php");
requerirRol(['Cliente', 'Empleado', 'Administrador']);
$rol = $_SESSION['rol'];
if ($rol === 'Empleado') { header('Location: cotizacion_empleado.php'); exit; }   // el empleado cotiza sin DNI ni chasis

$tipoInicial = in_array($_GET['tipo'] ?? '', ['Auto', 'Moto', 'Bicicleta'], true) ? $_GET['tipo'] : 'Auto';
$marcasIniciales = array_values(array_filter(listaMarcas($conn, $tipoInicial), fn($m) => mb_strtoupper($m) !== 'OTRA'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Consultar vehículo</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);font-size:18px;">CONSULTAR VEHÍCULO</h1>
</div>

<div class="container alta-cliente-container" style="max-width:560px !important; margin-top:40px;">
    <p style="font-size:13px;color:#1e5a8e;text-align:center;">
        Consultá un auto, una moto o una bicicleta: con solo el <strong>tipo, la marca, el modelo y el año</strong> te mostramos su valor de referencia y la cuota mensual estimada.
        <?php if ($rol === 'Cliente'): ?>El chasis y el motor se piden recién cuando decidas contratar.<?php endif; ?>
    </p>

    <form id="form-consulta" class="form-cliente" autocomplete="off" novalidate>
        <div class="form-group"><label>TIPO DE VEHÍCULO</label>
            <select id="tipo">
                <option value="Auto" <?= $tipoInicial === 'Auto' ? 'selected' : '' ?>>AUTO</option>
                <option value="Moto" <?= $tipoInicial === 'Moto' ? 'selected' : '' ?>>MOTO</option>
                <option value="Bicicleta" <?= $tipoInicial === 'Bicicleta' ? 'selected' : '' ?>>BICICLETA</option>
            </select></div>
        <div class="form-group"><label>MARCA</label>
            <select id="marca"><option value="" disabled selected>Seleccionar</option>
                <?php foreach ($marcasIniciales as $m): ?><option value="<?= h($m) ?>"><?= h($m) ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label>MODELO</label>
            <select id="modelo"><option value="" disabled selected>Seleccione primero la marca</option></select></div>
        <div class="form-group"><label>AÑO</label>
            <input type="number" id="anio" min="1980" max="<?= (int)date('Y') + 1 ?>" placeholder="Ej: 2021"></div>
        <div class="form-group" id="grupo-vin"><label>CHASIS / VIN (opcional, 17 caracteres: trae versión y características)</label>
            <input type="text" id="vin" maxlength="17" data-mayus data-max="17" placeholder="Ej: 1HGCM82633A004352"></div>
        <?php if ($rol === 'Empleado'): ?>
        <div class="form-group"><label>DNI DEL CLIENTE (opcional, para estimar su cuota)</label>
            <input type="text" id="dni" inputmode="numeric" maxlength="8" placeholder="Ej: 35123456"></div>
        <?php endif; ?>
        <button type="submit" class="btn-submit" id="btn-consultar">CONSULTAR</button>
    </form>

    <div id="resultado"></div>
</div>

<script src="mayusculas.js"></script>
<script>
(function () {
    var ROL = <?= json_encode($rol) ?>;
    var $ = function (id) { return document.getElementById(id); };
    var BICIS = [];                                    // modelos de bicicleta de la marca elegida (catálogo)
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function json(url, opciones) { return fetch(url, opciones).then(function (r) { return r.json(); }); }
    function esBici() { return $('tipo').value === 'Bicicleta'; }

    function ajustarTipo() { $('grupo-vin').style.display = esBici() ? 'none' : ''; $('anio').placeholder = esBici() ? 'Año de fabricación' : 'Ej: 2021'; }
    function cargarMarcas() {
        ajustarTipo(); BICIS = [];
        $('marca').innerHTML = '<option value="" disabled selected>Seleccionar</option>';
        $('modelo').innerHTML = '<option value="" disabled selected>Seleccione primero la marca</option>';
        json('vehiculo_api.php?accion=marcas&tipo=' + $('tipo').value).then(function (r) {
            (r.marcas || []).forEach(function (m) { var o = document.createElement('option'); o.value = m; o.textContent = m; $('marca').appendChild(o); });
        });
    }
    $('tipo').addEventListener('change', cargarMarcas);
    ajustarTipo();

    $('marca').addEventListener('change', function () {
        $('modelo').innerHTML = '<option value="" disabled selected>Cargando...</option>';
        var armar = function (items, vacio) {
            $('modelo').innerHTML = '<option value="" disabled selected>' + (items.length ? 'Seleccionar' : vacio) + '</option>';
            items.forEach(function (it) { var o = document.createElement('option'); o.value = it.valor; o.textContent = it.texto; $('modelo').appendChild(o); });
        };
        if (esBici()) {                                // bicicletas: el catálogo tiene tipo, rodado, material y precio de referencia por modelo
            json('bicicletas_api.php?accion=modelos&marca=' + encodeURIComponent($('marca').value)).then(function (r) {
                BICIS = r.modelos || [];
                armar(BICIS.map(function (m) { return { valor: m.id_modelo, texto: m.modelo + ' · R' + parseFloat(m.rodado) + ' · ' + m.tipo }; }), 'Esta marca no tiene modelos cargados');
            });
        } else {
            json('modelos.php?tipo=' + $('tipo').value + '&marca=' + encodeURIComponent($('marca').value)).then(function (lista) {
                armar(lista.map(function (m) { return { valor: m, texto: m }; }), 'Esta marca no tiene modelos cargados');
            });
        }
    });

    function tarjetaValor(r) {
        if (!r.ok) {
            var ayuda = ROL === 'Cliente' ? '<br><a href="formulario_solicitud.php">Enviá una solicitud</a> y un asesor se comunica con vos.'
                      : ROL === 'Administrador' ? '<br><a href="modificar_valores.php">Cargá el valor de este modelo</a> en «Valores de vehículos».'
                      : '<br>Pedile al administrador que cargue el valor de este modelo en «Valores de vehículos».';
            return '<div class="tarjeta"><h3>VALOR DEL VEHÍCULO</h3><div class="aviso-rojo">' + esc(r.motivo) + ayuda + '</div></div>';
        }
        var c = r.calculo, filas = '';
        if (c) filas = '<table><tr><td>Valor 0 km del modelo</td><td>' + esc(c.valor_0km) + '</td></tr>'
            + '<tr><td>Antigüedad</td><td>' + esc(c.anios) + ' año(s)</td></tr>'
            + '<tr><td>Valor resultante</td><td>' + esc(c.factor) + ' del 0 km</td></tr></table>';
        if (r.bici) filas = '<table><tr><td>Tipo</td><td>' + esc(r.bici.tipo) + '</td></tr><tr><td>Rodado</td><td>' + esc(r.bici.rodado) + '</td></tr>'
            + '<tr><td>Material del cuadro</td><td>' + esc(r.bici.material) + '</td></tr><tr><td>Año del modelo</td><td>' + esc(r.bici.anio_modelo) + '</td></tr></table>';
        var avisos = (r.avisos || []).map(function (a) { return '<div class="aviso-amarillo">' + esc(a) + '</div>'; }).join('');
        return '<div class="tarjeta"><h3>VALOR DEL VEHÍCULO</h3><div class="monto-grande">' + esc(r.valor_txt) + '</div>'
            + '<div class="chica">Fuente: ' + esc(r.fuente) + (r.fecha_dato ? ' · valor actualizado el ' + esc(r.fecha_dato) : '') + ' · consultado el ' + esc(r.fecha_consulta) + '</div>'
            + filas + avisos + '<div class="aviso-amarillo">' + esc(r.aclaracion) + '</div></div>';
    }

    function tarjetaCuota(q) {
        if (!q) return '';
        if (!q.ok) return '<div class="tarjeta"><h3>CUOTA ESTIMADA</h3><div class="aviso-amarillo">' + esc(q.motivo || 'No se pudo estimar la cuota.') + '</div></div>';
        return '<div class="tarjeta"><h3>CUOTA MENSUAL ESTIMADA</h3><div class="monto-grande">' + esc(q.mensual) + '</div>'
            + '<div class="chica">Pagando todo el año: ' + esc(q.anual) + ' (' + esc(q.descuento_anual) + '% de descuento).</div>'
            + '<div class="aviso-amarillo">Estimación con los datos básicos: se ajusta con la cobertura, el uso y los demás datos que se completan al contratar.</div></div>';
    }

    function accion(ok, p) {
        if (!ok) return '';
        if (ROL === 'Cliente') {
            var qs = 'marca=' + encodeURIComponent(p.marca) + '&anio=' + encodeURIComponent(p.anio)
                   + (p.tipo === 'Bicicleta' ? '&id_modelo=' + encodeURIComponent(p.modelo) : '&modelo=' + encodeURIComponent(p.modelo));
            var pagina = p.tipo === 'Auto' ? 'poliza_auto.php' : p.tipo === 'Moto' ? 'poliza_moto.php' : 'poliza_bicicleta.php';
            return '<div class="form-action" style="margin-top:14px;"><a class="btn-submit" style="text-decoration:none;text-align:center;" href="' + pagina + '?' + qs + '">CONTRATAR ESTE SEGURO</a></div>';
        }
        if (ROL === 'Empleado') return '<div class="tarjeta"><div class="chica">Para dar el alta, buscá al cliente en <a href="alta_poliza.php">Alta póliza</a>: al elegir el tipo de vehículo cargás estos mismos datos.</div></div>';
        return '';
    }

    $('form-consulta').addEventListener('submit', function (e) {
        e.preventDefault();
        var p = { tipo: $('tipo').value, marca: $('marca').value, modelo: $('modelo').value, anio: $('anio').value.trim(), vin: esBici() ? '' : $('vin').value.trim().toUpperCase() };
        var caja = $('resultado');
        if (!p.marca || !p.modelo || !p.anio) { caja.innerHTML = '<div class="aviso-rojo">Elegí marca, modelo y año.</div>'; return; }
        if (p.vin && !/^[A-HJ-NPR-Z0-9]{17}$/.test(p.vin)) { caja.innerHTML = '<div class="aviso-rojo">El VIN debe tener 17 letras y números (sin I, O ni Q).</div>'; return; }
        $('btn-consultar').disabled = true; caja.innerHTML = '<div class="tarjeta">Consultando…</div>';
        var seguro = function (promesa) { return promesa.catch(function () { return { ok: false, motivo: 'No se pudo consultar ahora. Podés continuar igual.' }; }); };

        // Valor de referencia
        var valor;
        var base = 'tipo=' + p.tipo + '&marca=' + encodeURIComponent(p.marca) + '&modelo=' + encodeURIComponent(p.modelo) + '&anio=' + encodeURIComponent(p.anio);
        if (esBici()) {
            var m = BICIS.filter(function (x) { return String(x.id_modelo) === String(p.modelo); })[0];
            valor = Promise.resolve(m ? { ok: true, valor: m.precio_referencia, valor_txt: m.precio_txt, fuente: m.fuente + ' (catálogo de bicicletas)', fecha_consulta: new Date().toLocaleDateString('es-AR'), fecha_dato: m.fecha,
                bici: { tipo: m.tipo, rodado: m.rodado, material: m.material, anio_modelo: m.anio_modelo }, avisos: [],
                aclaracion: 'Precio de referencia del modelo (valor ilustrativo cargado por la administración). No es una tasación ni una cotización.' } : { ok: false, motivo: 'Elegí un modelo de la lista.' });
        } else {
            valor = seguro(json('vehiculo_api.php?accion=referencia&' + base));
        }

        // Cuota mensual estimada: solo con tipo, marca, modelo y año (el cliente no necesita ingresar chasis ni motor)
        var estimar = function (v) {
            if (!v.ok || ROL === 'Administrador') return Promise.resolve(null);
            var d = new URLSearchParams();
            d.set('tipo', p.tipo);
            if (esBici()) d.set('valor', v.valor); else { d.set('marca', p.marca); d.set('modelo', p.modelo); d.set('anio', p.anio); }
            if (ROL === 'Empleado') {
                var dni = $('dni') ? $('dni').value.trim() : '';
                if (!/^[0-9]{7,8}$/.test(dni)) return Promise.resolve({ ok: false, motivo: 'Ingresá el DNI del cliente para estimar su cuota.' });
                d.set('dni_cliente', dni);
            }
            return seguro(json('cotizar.php', { method: 'POST', body: d }));
        };

        valor.then(function (v) {
        return Promise.all([
            Promise.resolve(v),
            estimar(v)
        ]);
        }).then(function (res) {
            $('btn-consultar').disabled = false;

            caja.innerHTML =
                tarjetaValor(res[0]) +
                tarjetaCuota(res[1]) +
                accion(res[0].ok, p);
        });
        });
})();
</script>
</body>
</html>
