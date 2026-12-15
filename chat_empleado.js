// Chat del empleado: lista de conversaciones con los clientes y ventana para responder.
document.addEventListener("DOMContentLoaded", () => {
    const CSRF = window.CHAT_CSRF;
    const $ = (id) => document.getElementById(id);

    const lista = $("chatLista"), listaVacio = $("chatListaVacio");
    const chatEstado = $("chatEstado"), chatEstadoTexto = $("chatEstadoTexto"), chatMensajes = $("chatMensajes"), chatForm = $("chatForm");
    const inputMensaje = $("inputMensaje"), btnCerrar = $("btnCerrarChat");
    const btnEnviar = chatForm.querySelector("button[type=submit]");

    let chatId = 0, ultimoId = 0, cerrado = false, pollMensajes = null;

    function post(datos) {
        datos.set("csrf", CSRF);
        return fetch("chat_backend.php", { method: "POST", body: datos }).then((r) => r.json());
    }

    function habilitar(si) {
        inputMensaje.disabled = !si; btnEnviar.disabled = !si;
    }

    // ---------- Lista de conversaciones ----------
    function cargarLista() {
        fetch("chat_backend.php?accion=listar_chats").then((r) => r.json()).then((data) => {
            if (data.error) return;
            lista.querySelectorAll(".chat-item").forEach((el) => el.remove());
            listaVacio.style.display = data.chats.length ? "none" : "block";

            data.chats.forEach((c) => {
                const item = document.createElement("div");
                item.className = "chat-item" + (c.estado === "cerrado" ? " cerrado" : "") + (parseInt(c.id, 10) === chatId ? " activo" : "");

                const fila = document.createElement("div");
                fila.className = "fila-superior";
                const nombre = document.createElement("span");
                nombre.className = "nombre";
                nombre.textContent = c.cliente_nombre;
                const tipo = document.createElement("span");
                tipo.className = "tipo " + c.tipo_cliente;
                tipo.textContent = c.tipo_cliente === "con_poliza" ? "CON PÓLIZA" : "SIN PÓLIZA";
                fila.appendChild(nombre);
                fila.appendChild(tipo);

                const preview = document.createElement("div");
                preview.className = "preview";
                preview.textContent = (c.ultimo_mensaje || "") + (c.estado === "cerrado" ? " (cerrada)" : "");

                item.appendChild(fila);
                item.appendChild(preview);
                if (parseInt(c.no_leidos, 10) > 0) {
                    const badge = document.createElement("span");
                    badge.className = "badge-no-leido";
                    badge.textContent = c.no_leidos + " sin leer";
                    item.appendChild(badge);
                }
                item.addEventListener("click", () => abrir(c));
                lista.appendChild(item);
            });
        }).catch(() => {});
    }

    // ---------- Conversación abierta ----------
    function abrir(c) {
        chatId = parseInt(c.id, 10);
        ultimoId = 0;
        cerrado = c.estado === "cerrado";
        chatMensajes.replaceChildren();
        chatEstado.classList.toggle("cerrado", cerrado);
        chatEstadoTexto.textContent = "Conversación con " + c.cliente_nombre + " (DNI " + c.dni + ")" + (cerrado ? " — cerrada" : "");
        habilitar(!cerrado);
        btnCerrar.disabled = cerrado;
        consultar();
        if (pollMensajes) clearInterval(pollMensajes);
        pollMensajes = setInterval(consultar, 3000);
        cargarLista();
    }

    function consultar() {
        if (!chatId) return;
        fetch(`chat_backend.php?accion=mensajes&chat_id=${chatId}&desde_id=${ultimoId}`).then((r) => r.json()).then((data) => {
            if (data.error) return;
            data.mensajes.forEach(pintar);
            if (data.mensajes.length > 0) {
                ultimoId = data.mensajes[data.mensajes.length - 1].id;
                chatMensajes.scrollTop = chatMensajes.scrollHeight;
            }
            if (data.estado === "cerrado" && !cerrado) {
                cerrado = true;
                chatEstado.classList.add("cerrado");
                chatEstadoTexto.textContent += " — cerrada";
                habilitar(false); btnCerrar.disabled = true;
            }
        }).catch(() => {});
    }

    function pintar(msg) {
        const burbuja = document.createElement("div");
        burbuja.classList.add("chat-burbuja");
        if (msg.autor_nombre === "Sistema") {
            burbuja.classList.add("sistema");
            burbuja.textContent = msg.mensaje;
        } else {
            burbuja.classList.add(msg.autor === "empleado" ? "propio" : "otro");
            const quien = document.createElement("span");
            quien.classList.add("autor");
            quien.textContent = msg.autor === "empleado" ? "Vos" : msg.autor_nombre;
            burbuja.appendChild(quien);
            burbuja.appendChild(document.createTextNode(msg.mensaje));
        }
        chatMensajes.appendChild(burbuja);
    }

    chatForm.addEventListener("submit", (e) => {
        e.preventDefault();
        const texto = inputMensaje.value.trim();
        if (texto === "" || !chatId || cerrado) return;
        const datos = new URLSearchParams();
        datos.set("accion", "enviar");
        datos.set("chat_id", chatId);
        datos.set("mensaje", texto);
        inputMensaje.value = "";
        post(datos).then((r) => { if (r.error) alert(r.error); consultar(); cargarLista(); });
    });

    btnCerrar.addEventListener("click", () => {
        if (!chatId || cerrado) return;
        if (!confirm("¿Cerrar esta conversación? El cliente no va a poder seguir escribiendo en ella.")) return;
        const datos = new URLSearchParams();
        datos.set("accion", "cerrar");
        datos.set("chat_id", chatId);
        post(datos).then(() => { consultar(); cargarLista(); });
    });

    cargarLista();
    setInterval(cargarLista, 5000);
});
