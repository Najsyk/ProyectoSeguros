<?php
include("admin_helper.php");
requerirRol(['Empleado']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alta póliza</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .tipos button:disabled { opacity: .45; cursor: not-allowed; transform: none; }
    </style>
</head>
<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="inicio.php" class="btn-volver" style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">ALTA PÓLIZA</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="inicio.php">Panel empleado</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container" style="max-width: 500px !important; margin-top: 40px;">
        <div class="form-group">
            <label>DNI DEL CLIENTE</label>
            <input type="text" id="dni" inputmode="numeric" maxlength="8" placeholder="Ej: 35123456">
        </div>
        <button type="button" class="btn-submit" id="buscar">BUSCAR CLIENTE</button>

        <div id="info" class="info-box" style="border-left-color:#4facfe;"></div>

        <p style="color:#fff;font-weight:bold;text-align:center;margin:20px 0 10px;">TIPO DE PÓLIZA</p>
        <div class="tipos" style="display:flex;flex-direction:column;gap:12px;">
            <button type="button" class="btn-submit" data-destino="poliza_auto.php" data-tipo="Auto" disabled>AUTO</button>
            <button type="button" class="btn-submit" data-destino="poliza_moto.php" data-tipo="Moto" disabled>MOTO</button>
            <button type="button" class="btn-submit" data-destino="poliza_bicicleta.php" data-tipo="Bicicleta" disabled>BICICLETA</button>
            <button type="button" class="btn-submit" data-destino="poliza_bienes.php" data-tipo="Bienes personales" disabled>BIENES PERSONALES</button>
        </div>

        <p style="text-align:center;margin-top:20px;"><a href="alta_cliente.php" style="color:#1e5a8e;font-weight:bold;">¿El cliente no existe? Darlo de alta</a></p>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

        const dniInput = document.getElementById('dni');
        const info = document.getElementById('info');
        const botones = document.querySelectorAll('.tipos button');
        let dniValido = '';

        dniInput.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });

        function texto(el, html) { el.replaceChildren(); html.forEach(function (t) { const p = document.createElement('p'); p.innerHTML = t; el.appendChild(p); }); }
        function esc(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

        async function buscar() {
            botones.forEach(function (b) { b.disabled = true; });
            dniValido = '';
            const dni = dniInput.value.trim();
            if (!/^[0-9]{7,8}$/.test(dni)) { alert('Ingresá un DNI válido (7 u 8 números).'); return; }
            try {
                const r = await fetch('buscar_cliente.php?dni=' + encodeURIComponent(dni));
                const c = await r.json();
                info.style.display = 'block';
                if (!c.ok) {
                    info.style.borderLeftColor = '#ff4d4d';
                    texto(info, ['<strong>' + esc(c.mensaje) + '</strong>']);
                    return;
                }
                info.style.borderLeftColor = '#4facfe';
                texto(info, [
                    '<strong>Cliente:</strong> ' + esc(c.nombre + ' ' + c.apellido),
                    '<strong>Localidad:</strong> ' + esc(c.localidad || '—'),
                    '<strong>Pólizas vigentes:</strong> ' + esc(c.polizas)
                ]);
                dniValido = dni;
                botones.forEach(function (b) { b.disabled = false; });
            } catch (e) {
                alert('No se pudo consultar. ¿Iniciaste sesión como empleado?');
            }
        }

        document.getElementById('buscar').addEventListener('click', buscar);
        // Si se llega desde una cotización (cotizacion_empleado.php), se conservan sus datos y solo queda el tipo cotizado
        const extra = new URLSearchParams(location.search);
        extra.delete('dni');
        const tipoSel = extra.get('tipo');
        extra.delete('tipo');
        const resto = extra.toString();
        if (tipoSel) botones.forEach(function (b) {
            if (b.dataset.tipo !== tipoSel) b.style.display = 'none';
            else b.textContent = 'CONTINUAR CON LA CONTRATACIÓN';
        });
        botones.forEach(function (b) {
            b.addEventListener('click', function () {
                if (dniValido) window.location.href = b.dataset.destino + '?dni=' + encodeURIComponent(dniValido) + (resto ? '&' + resto : '');
            });
        });

        // Llegada desde "alta de cliente": ?dni=XXXXXXXX
        const dniUrl = new URLSearchParams(location.search).get('dni');
        if (dniUrl) { dniInput.value = dniUrl; buscar(); }
    </script>
</body>
</html>
