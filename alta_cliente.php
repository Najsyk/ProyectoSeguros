<?php
include("admin_helper.php");
require_once __DIR__ . "/perfil_helper.php";
requerirRol(['Empleado']);
$nacs = listaNacionalidades($conn);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alta Cliente</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
        <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">ALTA CLIENTE</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="inicio.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container">
        <form class="form-cliente" action="guardar_cliente.php" method="POST" id="form-alta">
            <div class="form-row">
                <div class="form-group">
                    <label>NOMBRE</label>
                    <input type="text" name="nombre" placeholder="Ingrese su nombre" pattern="[a-zA-ZáéíóúñÁÉÍÓÚÑ\s]+" title="Solo se permiten letras y espacios" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>APELLIDO</label>
                    <input type="text" name="apellido" placeholder="Ingrese su apellido" pattern="[a-zA-ZáéíóúñÁÉÍÓÚÑ\s]+" title="Solo se permiten letras y espacios" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>DNI</label>
                    <input type="text" name="dni" placeholder="Ingrese su DNI" pattern="[0-9]+" title="Solo se permiten números" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>FECHA NACIMIENTO</label>
                    <input type="date" name="fecha_nacimiento" id="fecha_nacimiento" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>E-MAIL</label>
                    <input type="email" name="email" placeholder="Ingrese su correo" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>DIRECCIÓN</label>
                    <input type="text" name="direccion" placeholder="Calle y número" maxlength="255" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>CELULAR</label>
                    <input type="tel" name="celular" placeholder="Solo números" pattern="[0-9]{8,15}" title="Entre 8 y 15 números" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>NACIONALIDAD</label>
                    <select name="nacionalidad" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;">
                        <option value="" disabled selected>Seleccione...</option>
                        <?php foreach ($nacs as $n): ?><option value="<?= h($n) ?>"><?= h($n) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>LOCALIDAD</label>
                    <input type="text" name="localidad" list="lista-localidades" placeholder="Localidad / barrio" autocomplete="off" maxlength="100" required>
                    <datalist id="lista-localidades"></datalist>
                </div>
            </div>

            <div class="form-action">
                <button type="submit" class="btn-submit" id="btn-registrar">REGISTRAR</button>
                <button type="reset" class="btn-cancel" onclick="window.location.href = 'inicio.php';">CANCELAR</button>
            </div>
        </form>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');

        menuBtn.addEventListener('click', function() {
            dropdownMenu.classList.toggle('active');
            menuBtn.setAttribute('aria-expanded', dropdownMenu.classList.contains('active'));
        });

        document.addEventListener('click', function(event) {
            if (!event.target.closest('.header-top')) {
                dropdownMenu.classList.remove('active');
            }
        });

        // Restricción para campos de nombre y apellido
        const nombreInput = document.querySelector('input[name="nombre"]');
        const apellidoInput = document.querySelector('input[name="apellido"]');
        const dniInput = document.querySelector('input[name="dni"]');

        // Filtrar solo letras y espacios
        function filtrarLetras(input) {
            input.addEventListener('input', function() {
                let valor = this.value;
                let nuevoValor = valor.replace(/[^a-zA-ZáéíóúñÁÉÍÓÚÑ\s]/g, '');
                if (valor !== nuevoValor) {
                    this.value = nuevoValor;
                }
            });
        }

        // Filtrar solo números
        function filtrarNumeros(input) {
            input.addEventListener('input', function() {
                let valor = this.value;
                let nuevoValor = valor.replace(/[^0-9]/g, '');
                if (valor !== nuevoValor) {
                    this.value = nuevoValor;
                }
            });
        }

        filtrarLetras(nombreInput);
        filtrarLetras(apellidoInput);
        filtrarNumeros(dniInput);

        // Establecer la fecha máxima (hoy) dinámicamente
        const fechaNacimientoInput = document.getElementById('fecha_nacimiento');
        const hoy = new Date();
        const fechaMaxima = hoy.toISOString().split('T')[0];
        fechaNacimientoInput.max = fechaMaxima;

        filtrarNumeros(document.querySelector('input[name="celular"]'));

        // Sugerencias de localidad (las mismas que usa el cálculo de prima)
        fetch('localidades.php')
            .then(function (r) { return r.json(); })
            .then(function (lista) {
                const dl = document.getElementById('lista-localidades');
                lista.forEach(function (n) { const o = document.createElement('option'); o.value = n; dl.appendChild(o); });
            })
            .catch(function () {});
    </script>
<script>
    // El alta envía un mail y puede tardar unos segundos: se evita registrar dos veces por un doble clic
    document.getElementById('form-alta').addEventListener('submit', function () {
        var b = document.getElementById('btn-registrar');
        b.disabled = true; b.textContent = 'REGISTRANDO...';
    });
</script>
</body>
</html>
