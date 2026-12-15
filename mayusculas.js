// Campos que se escriben siempre en MAYÚSCULAS (chasis, motor, marca y modelo ingresados a mano):
//   <input data-mayus>            convierte a mayúsculas mientras se escribe
//   <input data-mayus data-max="17">  además impide escribir más de 17 caracteres
// (el servidor vuelve a convertir y validar: esto es solo la ayuda en pantalla)
(function () {
    function aplicar(el) {
        var v = el.value.toUpperCase();
        if (el.value === v) return;
        var ini = el.selectionStart, fin = el.selectionEnd;
        el.value = v;
        try { el.setSelectionRange(ini, fin); } catch (e) { /* algunos tipos de campo no lo permiten */ }
    }
    function enlazar() {
        document.querySelectorAll('[data-mayus]').forEach(function (el) {
            el.style.textTransform = 'uppercase';
            var max = parseInt(el.getAttribute('data-max'), 10);
            if (max > 0) { el.maxLength = max; if (el.value.length > max) el.value = el.value.slice(0, max); }
            el.addEventListener('input', function () { aplicar(el); });
            aplicar(el);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enlazar); else enlazar();
})();
