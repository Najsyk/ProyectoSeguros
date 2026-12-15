// Chat del cliente con los empleados. La identidad y los permisos los controla el servidor (sesión).
document.addEventListener("DOMContentLoaded", () => {
    const CSRF = window.CHAT_CSRF;
    const $ = (id) => document.getElementById(id);

    const chatInicio = $("chatInicio"), chatVentana = $("chatVentana"), chatMensajes = $("chatMensajes");
    const chatEstado = $("chatEstado"), chatForm = $("chatForm"), inputMensaje = $("inputMensaje");
    const btnIniciar = $("btnIniciarChat"), btnNuevo = $("btnNuevoChat"), avisoInicio = $("chatAvisoInicio");
    const btnEnviar = chatForm.querySelector("button[type=submit]");

    let chatId = 0, ultimoId = 0, intervalo = null, cerrado = false;

    function post(datos) {
        datos.set("csrf", CSRF);
        return fetch("chat_backend.php", { method: "POST", body: datos }).then((r) => r.json());
    }

    function iniciar() {
        avisoInicio.textContent = "";
        const datos = new URLSearchParams();
        datos.set("accion", "iniciar");
        post(datos).then((r) => {
            if (r.error) { avisoInicio.textContent = r.error; return; }
            arrancar(r.chat_id);
        }).catch(() => { avisoInicio.textContent = "No se pudo conectar con el servidor."; });
    }

    function arrancar(id) {
        chatId = id; ultimoId = 0; cerrado = false;
        chatMensajes.replaceChildren();
        chatEstado.textContent = "Conectado con un asesor";
        chatEstado.classList.remove("cerrado");
        inputMensaje.disabled = false; btnEnviar.disabled = false;
        btnNuevo.style.display = "none";
        chatInicio.style.display = "none";
        chatVentana.style.display = "flex";
        consultar();
        if (intervalo) clearInterval(intervalo);
        intervalo = setInterval(consultar, 3000);
    }

    function consultar() {
        if (!chatId) return;
        fetch(`chat_backend.php?accion=mensajes&chat_id=${chatId}&desde_id=${ultimoId}`)
            .then((r) => r.json())
            .then((data) => {
                if (data.error) return;
                data.mensajes.forEach(pintar);
                if (data.mensajes.length > 0) {
                    ultimoId = data.mensajes[data.mensajes.length - 1].id;
                    chatMensajes.scrollTop = chatMensajes.scrollHeight;
                }
                if (data.estado === "cerrado" && !cerrado) {
                    cerrado = true;
                    chatEstado.textContent = "La conversación fue cerrada por el asesor";
                    chatEstado.classList.add("cerrado");
                    inputMensaje.disabled = true; btnEnviar.disabled = true;
                    btnNuevo.style.display = "block";
                    clearInterval(intervalo);
                }
            })
            .catch(() => {});
    }

    function pintar(msg) {
        const burbuja = document.createElement("div");
        burbuja.classList.add("chat-burbuja");
        if (msg.autor_nombre === "Sistema") {
            burbuja.classList.add("sistema");
            burbuja.textContent = msg.mensaje;
        } else {
            burbuja.classList.add(msg.autor === "cliente" ? "propio" : "otro");
            const quien = document.createElement("span");
            quien.classList.add("autor");
            quien.textContent = msg.autor === "cliente" ? "Vos" : msg.autor_nombre;
            burbuja.appendChild(quien);
            burbuja.appendChild(document.createTextNode(msg.mensaje));
        }
        chatMensajes.appendChild(burbuja);
    }

    btnIniciar.addEventListener("click", iniciar);
    btnNuevo.addEventListener("click", iniciar);

    chatForm.addEventListener("submit", (e) => {
        e.preventDefault();
        const texto = inputMensaje.value.trim();
        if (texto === "" || cerrado) return;
        const datos = new URLSearchParams();
        datos.set("accion", "enviar");
        datos.set("chat_id", chatId);
        datos.set("mensaje", texto);
        inputMensaje.value = "";
        post(datos).then((r) => { if (r.error) alert(r.error); consultar(); });
    });

    // Al abrir la pantalla: retoma la conversación abierta, si la hay
    fetch("chat_backend.php?accion=estado").then((r) => r.json()).then((data) => {
        if (data.chat && data.chat.estado === "abierto") arrancar(parseInt(data.chat.id, 10));
        else if (data.chat) avisoInicio.textContent = "Tu conversación anterior fue cerrada. Podés iniciar una nueva.";
    }).catch(() => {});
});
