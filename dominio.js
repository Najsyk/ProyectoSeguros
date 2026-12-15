// Campo Dominio / Patente: no admite espacios (ni símbolos) y se escribe siempre en mayúsculas.
// El servidor vuelve a validar (polizas_helper.php -> dominioDesdePost): esto es solo la ayuda en pantalla.
(function () {
    var MSG = 'El dominio no puede contener espacios. Ingresalo sin espacios (por ejemplo: AB123CD).';

    document.querySelectorAll('input[name="dominio"]').forEach(function (campo) {
        var aviso = document.createElement('div');
        aviso.setAttribute('role', 'alert');
        aviso.style.cssText = 'display:none;color:#c0392b;font-size:12px;font-weight:bold;text-align:center;margin-top:5px;';
        (campo.closest('.form-group') || campo.parentNode).appendChild(aviso);
        var t = null;

        function mostrar() {
            aviso.textContent = MSG;
            aviso.style.display = 'block';
            clearTimeout(t);
            t = setTimeout(function () { aviso.style.display = 'none'; }, 4500);
        }

        campo.setAttribute('autocomplete', 'off');
        campo.setAttribute('autocapitalize', 'characters');
        campo.setAttribute('pattern', '[A-Za-z0-9]+');
        campo.setAttribute('title', 'Solo letras y números, sin espacios');

        campo.addEventListener('keydown', function (e) {
            if (e.key === ' ' || e.code === 'Space') { e.preventDefault(); mostrar(); }
        });
        campo.addEventListener('paste', function (e) {
            var texto = (e.clipboardData || window.clipboardData).getData('text') || '';
            if (/\s/.test(texto)) mostrar();
        });
        campo.addEventListener('input', function () {
            var v = campo.value;
            if (/\s/.test(v)) mostrar();
            var limpio = v.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (limpio !== v) campo.value = limpio;
        });
    });
})();
