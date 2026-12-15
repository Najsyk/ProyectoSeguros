document.addEventListener("DOMContentLoaded", () => {

    const form = document.querySelector("form");
    const email = document.querySelector("input[name='email']");
    const password = document.querySelector("input[name='password']");
    const confirmar = document.querySelector("input[name='confirmar']");

    if (form) {
        form.addEventListener("submit", (e) => {
            let valid = true;

            limpiarErrores();

            if (email && !validarEmail(email.value)) {
                mostrarError(email, "Ingresá un correo electrónico válido.");
                valid = false;
            }

            if (password && password.value.length < 6) {
                mostrarError(password, "La contraseña debe tener al menos 6 caracteres.");
                valid = false;
            }

            if (confirmar && confirmar.value !== password.value) {
                mostrarError(confirmar, "Las contraseñas no coinciden.");
                valid = false;
            }

            if (!valid) e.preventDefault();
        });
    }

    function validarEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }

    function mostrarError(input, mensaje) {
        input.classList.add("input-error");

        const error = document.createElement("div");
        error.classList.add("error");
        error.innerText = mensaje;

        input.parentNode.insertBefore(error, input.nextSibling);
    }

    function limpiarErrores() {
        document.querySelectorAll(".error").forEach(e => e.remove());
        document.querySelectorAll(".input-error").forEach(i => i.classList.remove("input-error"));
    }

    function eliminarError(input) {
        if (input.nextSibling && input.nextSibling.classList?.contains("error")) {
            input.nextSibling.remove();
        }
    }

    // VALIDACIÓN EN TIEMPO REAL

    if (email) {
        email.addEventListener("input", () => {
            if (validarEmail(email.value)) {
                email.classList.remove("input-error");
                eliminarError(email);
            } else {
                email.classList.add("input-error");
            }
        });
    }

    if (password) {
        password.addEventListener("input", () => {
            if (password.value.length >= 6) {
                password.classList.remove("input-error");
                eliminarError(password);
            } else {
                password.classList.add("input-error");
            }
        });
    }

    if (confirmar) {
        confirmar.addEventListener("input", () => {
            if (confirmar.value === password.value) {
                confirmar.classList.remove("input-error");
                eliminarError(confirmar);
            } else {
                confirmar.classList.add("input-error");
            }
        });
    }

});