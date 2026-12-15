// Avisa en pantalla si la patente, el chasis o el motor ya figuran en una póliza vigente (activa o pendiente).
// La consulta la responde verificar_duplicado.php. El servidor vuelve a controlarlo al guardar: esto es solo la ayuda en pantalla.
(function () {
    var CAMPOS = { dominio: 'patente', chasis: 'chasis', motor: 'motor', serie: 'serie' };

    Object.keys(CAMPOS).forEach(function (nombre) {
        document.querySelectorAll('input[name="' + nombre + '"]').forEach(function (campo) {
            var tipo = CAMPOS[nombre];
            var aviso = document.createElement('div');
            aviso.setAttribute('role', 'alert');
            aviso.style.cssText = 'display:none;color:#c0392b;font-size:12px;font-weight:bold;text-align:center;margin-top:5px;';
            (campo.closest('.form-group') || campo.parentNode).appendChild(aviso);
            var timer = null;

            function limpiar() {
                campo.setCustomValidity('');
                aviso.style.display = 'none';
                campo.classList.remove('input-error');
            }

            function verificar() {
                var v = campo.value.trim().toUpperCase();
                if (v.length < 4) { limpiar(); return; }
                fetch('verificar_duplicado.php?campo=' + tipo + '&valor=' + encodeURIComponent(v))
                    .then(function (r) { return r.json(); })
                    .then(function (r) {
                        if (campo.value.trim().toUpperCase() !== v) return;   // el valor cambió mientras se consultaba
                        if (r.ok && r.existe) {
                            campo.setCustomValidity(r.mensaje);
                            aviso.textContent = r.mensaje;
                            aviso.style.display = 'block';
                            campo.classList.add('input-error');
                        } else {
                            limpiar();
                        }
                    })
                    .catch(function () { /* sin conexión: lo controla el servidor al guardar */ });
            }

            campo.addEventListener('input', function () {
                campo.setCustomValidity('');
                clearTimeout(timer);
                timer = setTimeout(verificar, 450);
            });
            campo.addEventListener('blur', verificar);
            if (campo.value) verificar();
        });
    });
})();
