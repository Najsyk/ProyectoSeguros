// Formulario de bienes personales: categoría -> tipo de bien -> marca -> modelo (catálogo), con precio de referencia.
// Suma asegurada:
//   * Si el modelo está en el catálogo, la suma asegurada se completa con el precio de referencia y queda BLOQUEADA.
//     Para cambiarla hay que tocar «EDITAR VALOR» (y se puede volver al valor de referencia).
//   * Si el bien no figura en el catálogo (otra marca u otro modelo), el cliente escribe marca, modelo y el valor a asegurar.
// El servidor vuelve a validar todo.
(function () {
    var cont = document.getElementById('bien-campos');
    if (!cont) return;
    var $ = function (id) { return document.getElementById(id); };
    var categoria = $('bien-categoria'), tipo = $('bien-tipo'), marca = $('bien-marca'), marcaOtra = $('bien-marca-otra'),
        modelo = $('bien-modelo'), modeloTxt = $('bien-modelo-texto'), ref = $('bien-ref');
    var suma = document.querySelector('[name="suma_asegurada"]');
    var pre = { tipo: cont.dataset.idTipo || '', marca: cont.dataset.marca || '', id: cont.dataset.idModelo || '', modelo: cont.dataset.modelo || '' };
    var catalogo = [];

    // ---------- Suma asegurada: bloqueada con valor de referencia, editable con botón o si el bien no está en el catálogo ----------
    var modeloActual = null;                       // id del modelo del catálogo cuyo valor está cargado (null = ninguno)
    var editando = false;                          // el cliente pidió modificar el valor de referencia
    var valorInicial = suma ? suma.value : '';     // valor precargado (al volver a editar una consulta)
    var btnEditar = null, nota = null;

    if (suma) {
        var grupo = suma.closest('.form-group') || suma.parentNode;
        btnEditar = document.createElement('button');
        btnEditar.type = 'button';
        btnEditar.className = 'btn-cancel';
        btnEditar.style.cssText = 'display:none;flex:none;width:auto;height:auto;margin:0;padding:8px 10px;font-size:11px;white-space:nowrap;';
        btnEditar.title = 'Modificar el valor de referencia';
        nota = document.createElement('div');
        nota.style.cssText = 'display:none;margin-top:8px;padding:8px 10px;border-radius:10px;background:#e8f4ff;color:#1e5a8e;font-size:12px;text-align:center;';
        var fila = document.createElement('div');                 // campo + botón chico en la misma fila
        fila.style.cssText = 'display:flex;gap:8px;align-items:center;width:100%;';
        suma.parentNode.insertBefore(fila, suma);
        fila.appendChild(suma);
        fila.appendChild(btnEditar);
        suma.style.flex = '1 1 auto'; suma.style.minWidth = '0'; suma.style.width = 'auto';
        grupo.appendChild(nota);
        btnEditar.addEventListener('click', function () {
            editando = !editando;
            var m = modeloElegido();
            if (!editando && m) setSuma(String(parseFloat(m.precio_referencia)));   // vuelve al valor de referencia
            actualizarSuma();
            if (editando) suma.focus();
        });
    }

    function setSuma(v) {
        suma.value = v;
        suma.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function modeloElegido() {
        return catalogo.filter(function (x) { return String(x.id_modelo) === modelo.value; })[0];
    }

    function actualizarSuma() {
        if (!suma) return;
        var m = modeloElegido();
        if (m) {
            var valorRef = parseFloat(m.precio_referencia);
            if (String(m.id_modelo) !== modeloActual) {            // se eligió otro modelo del catálogo
                modeloActual = String(m.id_modelo);
                // Si se vuelve a editar una consulta con un valor distinto al de referencia, se respeta y queda editable
                editando = valorInicial !== '' && Math.abs(parseFloat(valorInicial) - valorRef) > 0.009;
                valorInicial = '';
            }
            if (!editando) setSuma(String(valorRef));
            suma.readOnly = !editando;
            suma.style.cursor = editando ? '' : 'not-allowed';
            btnEditar.style.display = 'block';
            btnEditar.textContent = editando ? 'RESTABLECER' : 'EDITAR VALOR';
            nota.style.display = 'block';
            nota.textContent = editando
                ? 'Estás modificando el valor de referencia. Un empleado lo revisa con la factura antes de aprobar.'
                : 'Si el valor de tu bien es distinto, tocá «EDITAR VALOR».';
        } else {
            if (modeloActual !== null) {                           // se dejó un modelo del catálogo: ese valor ya no corresponde
                modeloActual = null;
                editando = false;
                setSuma('');
            }
            valorInicial = '';
            suma.readOnly = false;
            suma.style.cursor = '';
            btnEditar.style.display = 'none';
            var manual = marca.value === '__otra__' || modelo.value === 'otro';
            nota.style.display = manual ? 'block' : 'none';
            nota.textContent = 'Este bien no figura en el catálogo: completá la marca, el modelo y el valor a asegurar. Un empleado lo revisa con la factura antes de aprobar.';
        }
    }

    // ---------- Catálogo ----------
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function json(url) { return fetch(url).then(function (r) { return r.json(); }); }
    function opciones(select, placeholder, items) {
        var h = '<option value="" disabled selected>' + esc(placeholder) + '</option>';
        items.forEach(function (it) { h += '<option value="' + esc(it.v) + '">' + esc(it.t) + '</option>'; });
        select.innerHTML = h;
    }
    function mostrarOtraMarca(si) { marcaOtra.style.display = si ? 'block' : 'none'; marcaOtra.required = si; if (!si) marcaOtra.value = ''; }
    function mostrarOtroModelo(si) { modeloTxt.style.display = si ? 'block' : 'none'; modeloTxt.required = si; if (!si) modeloTxt.value = ''; }

    function cargarTipos() {
        tipo.innerHTML = '<option value="" disabled selected>Cargando...</option>';
        json('bienes_api.php?accion=tipos&categoria=' + encodeURIComponent(categoria.value)).then(function (r) {
            var lista = r.tipos || [];
            opciones(tipo, lista.length ? 'Seleccionar tipo de bien' : 'Esta categoría no tiene tipos cargados', lista.map(function (t) { return { v: t.id_tipo, t: t.nombre }; }));
            if (pre.tipo && lista.some(function (t) { return String(t.id_tipo) === String(pre.tipo); })) { tipo.value = String(pre.tipo); }
            pre.tipo = '';
            cargarMarcas();
        }).catch(function () { tipo.innerHTML = '<option value="" disabled selected>No se pudo cargar la lista. Recargá la página.</option>'; });
    }

    function cargarMarcas() {
        mostrarOtraMarca(false); mostrarOtroModelo(false); ref.style.display = 'none'; catalogo = [];
        opciones(modelo, 'Seleccione primero la marca', []);
        actualizarSuma();
        if (!tipo.value) { opciones(marca, 'Seleccione primero el tipo de bien', []); return; }
        json('bienes_api.php?accion=marcas&tipo=' + encodeURIComponent(tipo.value)).then(function (r) {
            var lista = r.marcas || [];
            var items = lista.map(function (m) { return { v: m, t: m }; });
            items.push({ v: '__otra__', t: 'OTRA MARCA (no figura en la lista)' });
            opciones(marca, 'Seleccionar marca', items);
            var elegida = '';
            if (pre.marca && items.some(function (i) { return i.v === pre.marca; })) elegida = pre.marca;
            else if (!lista.length) elegida = '__otra__';
            pre.marca = '';
            if (elegida) { marca.value = elegida; cambioMarca(); }
        }).catch(function () { opciones(marca, 'No se pudo cargar. Recargá la página.', []); });
    }

    function cambioMarca() {
        catalogo = []; ref.style.display = 'none';
        if (marca.value === '__otra__') {
            mostrarOtraMarca(true);
            modelo.innerHTML = '<option value="otro" selected>OTRO MODELO (escribilo abajo)</option>';
            aplicar();
            return;
        }
        mostrarOtraMarca(false);
        opciones(modelo, 'Cargando...', []);
        actualizarSuma();
        json('bienes_api.php?accion=modelos&tipo=' + encodeURIComponent(tipo.value) + '&marca=' + encodeURIComponent(marca.value)).then(function (r) {
            catalogo = r.modelos || [];
            var items = catalogo.map(function (m) { return { v: m.id_modelo, t: m.modelo + ' · ' + m.precio_txt }; });
            items.push({ v: 'otro', t: 'OTRO MODELO (no figura en la lista)' });
            opciones(modelo, 'Seleccionar modelo', items);
            if (pre.id && catalogo.some(function (m) { return String(m.id_modelo) === String(pre.id); })) modelo.value = String(pre.id);
            else if (pre.modelo) modelo.value = 'otro';
            pre.id = '';
            aplicar();
        }).catch(function () { modelo.innerHTML = '<option value="otro" selected>OTRO MODELO (no se pudo cargar el catálogo)</option>'; aplicar(); });
    }

    function aplicar() {
        var m = modeloElegido();
        if (m) {
            mostrarOtroModelo(false);
            ref.style.display = 'block';
            ref.textContent = 'Precio de referencia: ' + m.precio_txt + ' (actualizado el ' + m.fecha + '). Es orientativo, no es una tasación.';
        } else {
            ref.style.display = 'none';
            var otro = modelo.value === 'otro';
            mostrarOtroModelo(otro);
            if (otro && pre.modelo && !modeloTxt.value) modeloTxt.value = pre.modelo;
            pre.modelo = '';
        }
        actualizarSuma();
    }

    categoria.addEventListener('change', function () { pre.tipo = pre.marca = pre.id = pre.modelo = ''; cargarTipos(); });
    tipo.addEventListener('change', function () { pre.marca = pre.id = pre.modelo = ''; cargarMarcas(); });
    marca.addEventListener('change', function () { pre.id = pre.modelo = ''; cambioMarca(); });
    modelo.addEventListener('change', aplicar);
    if (categoria.value) cargarTipos();
})();
