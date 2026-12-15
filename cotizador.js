// Muestra una estimación de la prima mensual (y anual) mientras se completa el formulario de la póliza.
(function () {
    var form = document.querySelector('form[data-tipo]');
    if (!form) return;

    var caja = document.createElement('div');
    caja.className = 'aviso-faltantes';
    caja.style.cssText = 'border-left-color:#4facfe;background:#e8f4ff;color:#1e5a8e;text-align:center;';
    caja.textContent = 'Completá los datos para ver una estimación de la prima.';
    var botones = form.querySelector('.form-action') || form.querySelector('button[type="submit"]');
    botones.parentNode.insertBefore(caja, botones);

    var dniCliente = new URLSearchParams(location.search).get('dni') || '';
    var temporizador = null;

    function valorDe(nombre) {
        var el = form.querySelector('[name="' + nombre + '"]');
        return el ? el.value : '';
    }

    function consultar() {

        var cobertura = valorDe('cobertura');
        var uso = valorDe('uso');

        var pideUso = !!form.querySelector('[name="uso"]');   // los bienes personales no tienen «uso»
        if (!cobertura || (pideUso && !uso)) {
            caja.textContent = pideUso ? 'Completá cobertura y uso para ver una estimación de la prima.' : 'Completá la cobertura y la suma asegurada para ver una estimación de la prima.';
            return;
        }

        var datos = new URLSearchParams();
        datos.set('tipo', form.dataset.tipo);
        datos.set('valor', valorDe(form.dataset.campoValor || 'valor'));
        ['cobertura', 'uso', 'combustible', 'marca', 'modelo', 'anio'].forEach(function (n) { datos.set(n, valorDe(n)); });
        if (dniCliente) datos.set('dni_cliente', dniCliente);

        fetch('cotizar.php', { method: 'POST', body: datos })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r.ok) { caja.textContent = r.motivo || 'No se pudo estimar la prima.'; return; }
                caja.innerHTML = '';
                if (r.valor) {
                    var v = document.createElement('div');
                    v.style.fontSize = '13px';
                    v.textContent = 'Valor de referencia del vehículo: ' + r.valor;
                    caja.appendChild(v);
                    if (r.referencia) {
                        var f = document.createElement('div');
                        f.style.fontSize = '11px';
                        f.textContent = 'Fuente: ' + r.referencia.fuente + (r.referencia.fecha_dato ? ' (valor actualizado el ' + r.referencia.fecha_dato + ')' : '')
                            + ' · consultado el ' + r.referencia.fecha_consulta + '. No es una tasación oficial: se confirma al aprobar la póliza.';
                        caja.appendChild(f);
                        (r.referencia.avisos || []).forEach(function (t) {
                            var w = document.createElement('div'); w.style.cssText = 'font-size:11px;color:#a15c00;'; w.textContent = t; caja.appendChild(w);
                        });
                    }
                }
                // Cada valor en su propio renglón, para poder compararlos
                var a = document.createElement('div');
                a.innerHTML = '<strong>Prima mensual: ' + r.mensual + '</strong>';
                var b = document.createElement('div');
                b.innerHTML = '<strong>Prima anual: ' + r.anual + '</strong>';
                var c = document.createElement('div');
                c.style.fontSize = '12px';
                c.textContent = 'La anual se paga una sola vez por todo el año, con ' + r.descuento_anual + '% de descuento. Es una estimación: el valor final se confirma al aprobar la póliza.';
                caja.appendChild(a);
                caja.appendChild(b);
                caja.appendChild(c);
            })
            .catch(function () { caja.textContent = 'No se pudo calcular la estimación.'; });
    }

    function programar() { clearTimeout(temporizador); temporizador = setTimeout(consultar, 400); }
    form.addEventListener('input', programar);
    form.addEventListener('change', programar);
})();
