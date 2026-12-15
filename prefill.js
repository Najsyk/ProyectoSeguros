// Precarga el formulario con los datos de la consulta cuando el cliente toca «Editar datos» en el resumen (window.PREFILL lo arma el servidor).
// La marca y el modelo de autos y motos los completa vehiculo_ayuda.js (dependen de la lista de modelos de la marca).
(function () {
    var P = window.PREFILL;
    var form = document.querySelector('form[data-tipo]');
    if (!P || !form) return;
    var vehiculo = form.dataset.tipo === 'Auto' || form.dataset.tipo === 'Moto';
    var omitir = ['csrf', 'id_categoria', 'id_tipo_bien'].concat(vehiculo || form.dataset.tipo === 'Bienes personales' ? ['marca', 'modelo', 'id_modelo', 'marca_otra'] : []);
    // En la bicicleta los campos propios ya salen precargados desde el servidor (dependen del catálogo de modelos)
    if (form.dataset.tipo === 'Bicicleta') omitir = omitir.concat(['marca', 'id_modelo', 'modelo', 'anio', 'tipo', 'rodado', 'material', 'valor', 'serie', 'observaciones', 'uso']);
    Object.keys(P).forEach(function (k) {
        if (omitir.indexOf(k) >= 0 || typeof P[k] !== 'string') return;
        var el = form.querySelector('[name="' + k + '"]');
        if (!el || el.type === 'file') return;
        el.value = P[k];
        el.dispatchEvent(new Event('input', { bubbles: true }));
    });
})();
