// Ayudas para los formularios de póliza de auto y moto:
//  1) Si se llega desde "Consultar vehículo", precarga marca, modelo, año y chasis.
//  2) Botón "Completar desde el chasis (VIN)": consulta las características en la base externa (NHTSA vPIC) a través del servidor
//     (vehiculo_api.php) y, si encuentra datos, ofrece completar el año y el combustible. No informa precios.
(function () {
    var form = document.querySelector('form[data-tipo]');
    if (!form || (form.dataset.tipo !== 'Auto' && form.dataset.tipo !== 'Moto')) return;
    var campo = function (n) { return form.querySelector('[name="' + n + '"]'); };

    // ---------- 1) Precarga ----------
    // Datos de precarga: los de la consulta (si el cliente tocó «Editar datos») o los que llegan por la URL desde «Consultar vehículo»
    var url = new URLSearchParams(location.search);
    var p = { get: function (k) { return (window.PREFILL && typeof window.PREFILL[k] === 'string') ? window.PREFILL[k] : url.get(k); } };
    var marca = campo('marca'), modelo = campo('modelo');
    function elegir(select, valor) {
        for (var i = 0; i < select.options.length; i++) if (select.options[i].value === valor) { select.selectedIndex = i; return true; }
        return false;
    }
    if (p.get('anio') && campo('anio')) campo('anio').value = p.get('anio');
    if (p.get('chasis') && campo('chasis')) campo('chasis').value = p.get('chasis');
    if (p.get('marca') && marca && elegir(marca, p.get('marca'))) {
        marca.dispatchEvent(new Event('change', { bubbles: true }));          // carga los modelos de la marca
        var intentos = 0, espera = setInterval(function () {                   // espera a que lleguen los modelos
            intentos++;
            if (modelo.options.length > 1 || intentos > 40) {
                clearInterval(espera);
                if (p.get('modelo') && elegir(modelo, p.get('modelo'))) modelo.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }, 100);
    }

    // ---------- 2) Chasis / VIN ----------
    var chasis = campo('chasis');
    if (!chasis) return;
    var grupo = chasis.closest('.form-group') || chasis.parentNode;
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'btn-cancel';
    btn.style.cssText = 'margin-top:6px;padding:8px 14px;font-size:12px;height:auto;width:auto;';
    btn.textContent = 'COMPLETAR DESDE EL CHASIS (VIN)';
    var caja = document.createElement('div');
    caja.style.cssText = 'display:none;margin-top:8px;padding:10px;border-radius:10px;background:#e8f4ff;color:#1e5a8e;font-size:12px;';
    grupo.appendChild(btn); grupo.appendChild(caja);

    function mostrar(html) { caja.style.display = 'block'; caja.innerHTML = html; }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }

    btn.addEventListener('click', function () {
        var vin = chasis.value.trim().toUpperCase();
        if (!/^[A-HJ-NPR-Z0-9]{17}$/.test(vin)) { mostrar('Ingresá un chasis de 17 caracteres (letras y números, sin I, O ni Q) para consultarlo.'); return; }
        btn.disabled = true; mostrar('Consultando…');
        fetch('vehiculo_api.php?accion=vin&vin=' + encodeURIComponent(vin))
            .then(function (r) { return r.json(); })
            .then(function (r) {
                btn.disabled = false;
                if (!r.ok) { mostrar(esc(r.motivo || 'No se pudo consultar.') + '<br>Podés continuar completando los datos a mano.'); return; }
                var filas = Object.keys(r.datos).map(function (k) { return '<div><strong>' + esc(k) + ':</strong> ' + esc(r.datos[k]) + '</div>'; }).join('');
                var avisos = (r.avisos || []).concat(r.aviso ? [r.aviso] : []).map(function (a) { return '<div style="color:#a15c00;">' + esc(a) + '</div>'; }).join('');
                mostrar(filas + avisos + '<div style="margin-top:6px;font-size:11px;">Fuente: ' + esc(r.fuente) + ' · consultado el ' + esc(r.fecha) + '. Datos orientativos: verificá marca, modelo y año antes de continuar.</div>');
                var anio = campo('anio');
                if (anio && r.anio && !anio.value) { anio.value = r.anio; anio.dispatchEvent(new Event('change', { bubbles: true })); }
                var comb = campo('combustible');
                if (comb && r.combustible_sugerido && elegir(comb, r.combustible_sugerido)) comb.dispatchEvent(new Event('change', { bubbles: true }));
            })
            .catch(function () { btn.disabled = false; mostrar('No se pudo consultar la base externa ahora. Podés continuar completando los datos a mano.'); });
    });
})();
