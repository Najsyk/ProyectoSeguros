<?php
include("admin_helper.php");
require_once __DIR__ . "/perfil_helper.php";
requerirRol(['Administrador']);
$nacs = listaNacionalidades($conn);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alta Empleado</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <!-- Header con botón volver y título -->
    <div class="header-top" style="justify-content: flex-start;">
        <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
        <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">ALTA EMPLEADOS</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="administrador.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Contenedor del formulario -->
    <div class="container alta-cliente-container">
        <form class="form-cliente" id="empleado-form" action="guardar_empleado.php" method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label for="nombre">NOMBRE</label>
                    <input type="text" id="nombre" name="nombre" required
                           pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+" 
                           title="Solo letras y espacios">
                </div>

                <div class="form-group">
                    <label for="apellido">APELLIDO</label>
                    <input type="text" id="apellido" name="apellido" required
                           pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+" 
                           title="Solo letras y espacios">
                </div>

                <div class="form-group">
                    <label for="dni">DNI</label>
                    <input type="text" id="dni" name="dni" required
                           pattern="[0-9]+" 
                           title="Solo números">
                </div>

                <div class="form-group">
                    <label for="fecha_nacimiento">FECHA NACIMIENTO</label>
                    <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" required>
                </div>

                <div class="form-group">
                    <label for="email">E-MAIL</label>
                    <input type="email" id="email" name="email" required>
                </div>

                <div class="form-group">
                    <label for="celular">CELULAR</label>
                    <input type="text" id="celular" name="celular" required pattern="[0-9]{8,15}" title="Entre 8 y 15 números" inputmode="numeric">
                </div>

                <div class="form-group">
                    <label for="nacionalidad">NACIONALIDAD</label>
                    <select id="nacionalidad" name="nacionalidad" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;">
                        <option value="" disabled selected>Seleccione...</option>
                        <?php foreach ($nacs as $n): ?><option value="<?= h($n) ?>"><?= h($n) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Botones -->
            <div class="form-action">
                <button type="submit" class="btn-submit">REGISTRAR</button>
                <button type="reset" class="btn-cancel">CANCELAR</button>
            </div>
        </form>
    </div>

    <script>
        // Menú desplegable
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        const formEmpleado = document.getElementById('empleado-form');

        menuBtn.addEventListener('click', function(event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle('active');
        });

        document.addEventListener('click', function(event) {
            if (!event.target.closest('.dropdown-menu') && !event.target.closest('#menu-btn')) {
                dropdownMenu.classList.remove('active');
            }
        });

        // Validación en tiempo real para Nombre y Apellido (solo letras y espacios)
        document.querySelector('#nombre').addEventListener('input', function() {
            this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, '');
        });

        document.querySelector('#apellido').addEventListener('input', function() {
            this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, '');
        });

        // Validación en tiempo real para DNI (solo números)
        document.querySelector('#celular').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
        document.querySelector('#dni').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });

        // Validación adicional para email
        formEmpleado.addEventListener('submit', function(event) {
            const emailInput = document.querySelector('#email').value;
            if (!emailInput.includes('@')) {
                alert('El correo electrónico debe contener un "@"');
                event.preventDefault();
            }
        });
    </script>
</body>
</html>
