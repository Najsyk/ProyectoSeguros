// Agrega un botón "ojo" a todos los campos de contraseña para mostrarla u ocultarla.
(function () {
    function agregarOjo(input) {
        if (input.dataset.ojo) return;
        input.dataset.ojo = '1';

        var padre = input.parentNode;
        var cp = getComputedStyle(padre);
        var enFila = cp.display === 'flex' && cp.flexDirection.indexOf('row') === 0;
        var ci = getComputedStyle(input);

        var envoltorio = document.createElement('div');
        envoltorio.className = 'clave-wrap';
        envoltorio.style.margin = ci.margin;
        if (enFila) { envoltorio.style.flex = ci.flex; envoltorio.style.minWidth = '0'; }
        else { envoltorio.style.width = '100%'; }

        padre.insertBefore(envoltorio, input);
        envoltorio.appendChild(input);
        input.style.margin = '0';
        input.style.width = '100%';
        if (enFila) input.style.flex = '1 1 auto';

        var boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'clave-ojo';
        boton.title = 'Mostrar contraseña';
        boton.setAttribute('aria-label', 'Mostrar contraseña');
        boton.textContent = '👁';
        boton.addEventListener('click', function () {
            var visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            boton.textContent = visible ? '👁' : '🙈';
            boton.title = visible ? 'Mostrar contraseña' : 'Ocultar contraseña';
            boton.setAttribute('aria-label', boton.title);
        });
        envoltorio.appendChild(boton);
    }

    function iniciar() {
        document.querySelectorAll('input[type="password"]').forEach(agregarOjo);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
