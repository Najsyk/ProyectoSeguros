// Reduce el peso de las fotos antes de enviarlas (evita el error por archivos pesados)
// y avisa si un archivo (por ejemplo un PDF) supera el máximo permitido.
(function () {
    var MAX_LADO = 1600;                     // píxeles del lado mayor
    var CALIDAD = 0.8;                       // calidad JPEG
    var MAX_BYTES = 4.5 * 1024 * 1024;       // el servidor acepta hasta 5 MB por archivo

    function mb(n) { return (n / 1048576).toFixed(2).replace('.', ',') + ' MB'; }

    function comprimir(archivo) {
        if (!archivo.type || archivo.type.indexOf('image/') !== 0 || archivo.type === 'image/gif') {
            return Promise.resolve(archivo);
        }
        return new Promise(function (resolve) {
            var img = new Image();
            var url = URL.createObjectURL(archivo);
            img.onload = function () {
                URL.revokeObjectURL(url);
                var escala = Math.min(1, MAX_LADO / Math.max(img.width, img.height));
                if (escala === 1 && archivo.size <= 1.2 * 1048576) { resolve(archivo); return; }
                var c = document.createElement('canvas');
                c.width = Math.round(img.width * escala);
                c.height = Math.round(img.height * escala);
                var ctx = c.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, c.width, c.height);
                ctx.drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (blob) {
                    if (!blob || blob.size >= archivo.size) { resolve(archivo); return; }
                    var nombre = archivo.name.replace(/\.[^.]+$/, '') + '.jpg';
                    resolve(new File([blob], nombre, { type: 'image/jpeg' }));
                }, 'image/jpeg', CALIDAD);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(archivo); };
            img.src = url;
        });
    }

    function preparar(input) {
        var info = document.createElement('div');
        info.className = 'peso-archivos';
        var lista = document.createElement('div');                 // archivos cargados, cada uno con su botón para eliminarlo
        lista.style.cssText = 'margin-top:6px;display:flex;flex-direction:column;gap:4px;';
        input.parentNode.appendChild(lista);
        input.parentNode.appendChild(info);
        var archivos = [];                                         // archivos listos para enviar

        function sincronizar() {                                   // deja en el campo solo los archivos que quedan
            var dt = new DataTransfer();
            archivos.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
        }

        function dibujar() {
            lista.innerHTML = '';
            archivos.forEach(function (f, i) {
                var fila = document.createElement('div');
                fila.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;color:#333;border-radius:8px;padding:5px 8px;font-size:12px;';
                var nombre = document.createElement('span');
                nombre.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
                nombre.textContent = f.name + ' (' + mb(f.size) + ')';
                var quitar = document.createElement('button');
                quitar.type = 'button';
                quitar.textContent = 'ELIMINAR';
                quitar.title = 'Quitar este archivo para poder elegir otro';
                quitar.style.cssText = 'flex:none;margin:0;width:auto;height:auto;padding:4px 10px;font-size:11px;border-radius:8px;border:none;background:#ff4d4d;color:#fff;cursor:pointer;';
                quitar.addEventListener('click', function () {
                    archivos.splice(i, 1);
                    sincronizar();
                    dibujar();
                });
                fila.appendChild(nombre);
                fila.appendChild(quitar);
                lista.appendChild(fila);
            });
            var total = archivos.reduce(function (s, f) { return s + f.size; }, 0);
            info.textContent = archivos.length ? archivos.length + ' archivo(s) listo(s) · ' + mb(total) : '';
        }

        input.addEventListener('change', async function () {
            var originales = Array.prototype.slice.call(input.files);
            if (!originales.length) { archivos = []; dibujar(); return; }
            info.textContent = 'Preparando archivos…';

            var validos = [], rechazados = [];
            for (var i = 0; i < originales.length; i++) {
                var f = await comprimir(originales[i]);
                if (f.size > MAX_BYTES) rechazados.push(originales[i].name + ' (' + mb(f.size) + ')');
                else validos.push(f);
            }
            if (rechazados.length) {
                alert('Estos archivos superan el máximo de 4,5 MB y no se van a subir:\n\n' + rechazados.join('\n') +
                      '\n\nProbá con una foto más liviana o un PDF más chico.');
            }
            archivos = validos;
            sincronizar();
            dibujar();
        });
    }

    function iniciar() { document.querySelectorAll('input[type="file"]').forEach(preparar); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
