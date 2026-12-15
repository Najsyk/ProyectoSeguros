// Formulario de póliza de bicicleta: marca -> modelos del catálogo -> tipo, rodado, material y precio de referencia.
(function () {
    var cont = document.getElementById('bici-campos');
    if (!cont) return;

    var $ = function (id) { return document.getElementById(id); };

    var marca = $('bici-marca'),
        modelo = $('bici-modelo'),
        texto = $('bici-modelo-texto'),
        anio = $('bici-anio'),
        tipo = $('bici-tipo'),
        rodado = $('bici-rodado'),
        material = $('bici-material'),
        valor = $('bici-valor');

    var catalogo = [];
    var preseleccion = cont.dataset.idModelo || '';

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t == null ? '' : t;
        return d.innerHTML;
    }

    function evento(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function bloquear(on) {
        [tipo, material].forEach(function (el) {
            el.style.pointerEvents = on ? 'none' : '';
            el.style.opacity = on ? '0.7' : '';
        });

        rodado.readOnly = on;
        rodado.style.opacity = on ? '0.7' : '';
    }

    function aplicar() {
        var id = modelo.value;
        var m = catalogo.filter(function (x) {
            return String(x.id_modelo) === id;
        })[0];

        if (m) {
            texto.style.display = 'none';
            texto.required = false;

            tipo.value = m.tipo;
            rodado.value = parseFloat(m.rodado);
            material.value = m.material;

            bloquear(true);

            if (!anio.value) {
                anio.value = m.anio_modelo;
            }

            valor.value = parseFloat(m.precio_referencia);
        } else {
            bloquear(false);

            var otro = id === 'otro';

            texto.style.display = otro ? 'block' : 'none';
            texto.required = otro;

            valor.value = '';
        }

        [tipo, rodado].forEach(evento);
    }

    function cargar() {
        modelo.innerHTML = '<option value="" disabled selected>Cargando...</option>';

        fetch('bicicletas_api.php?accion=modelos&marca=' + encodeURIComponent(marca.value))
            .then(function (r) {
                return r.json();
            })
            .then(function (r) {

                catalogo = r.modelos || [];

                var h = '<option value="" disabled>' +
                    (catalogo.length
                        ? 'Seleccionar modelo'
                        : 'Esta marca no tiene modelos cargados')
                    + '</option>';

                catalogo.forEach(function (m) {
                    h += '<option value="' + esc(m.id_modelo) + '">'
                        + esc(
                            m.modelo + ' · R' +
                            parseFloat(m.rodado) + ' · ' +
                            m.tipo + ' · ' +
                            m.material + ' · ' +
                            m.anio_modelo
                        )
                        + '</option>';
                });

                h += '<option value="otro">OTRO MODELO (no figura en la lista)</option>';

                modelo.innerHTML = h;

                var elegido =
                    preseleccion &&
                    catalogo.some(function (m) {
                        return String(m.id_modelo) === String(preseleccion);
                    })
                        ? String(preseleccion)
                        : (
                            preseleccion === '' &&
                            texto.value &&
                            marca.value
                                ? 'otro'
                                : (catalogo.length ? '' : 'otro')
                        );

                preseleccion = '';

                if (elegido) {
                    modelo.value = elegido;
                    aplicar();
                } else {
                    modelo.selectedIndex = 0;
                    texto.style.display = 'none';
                    bloquear(false);
                }
            })
            .catch(function () {
                modelo.innerHTML =
                    '<option value="otro" selected>OTRO MODELO (no se pudo cargar el catálogo)</option>';

                aplicar();
            });
    }

    marca.addEventListener('change', function () {
        preseleccion = '';
        texto.value = '';
        cargar();
    });

    modelo.addEventListener('change', aplicar);

    if (marca.value) {
        cargar();
    }
})();