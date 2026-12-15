<?php
include("admin_helper.php");
requerirAdmin();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Administrador</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-end;">
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="position: relative; right: 0; transform: none; margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu" style="top: 50px; right: 30px;">
            <a href="administrador.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <div class="container alta-cliente-container" style="max-width: 900px !important;">
        <h1 class="page-title" style="margin-bottom: 40px; max-width: 360px; margin-left: auto; margin-right: auto;">PANEL ADMINISTRADOR</h1>

        <div class="panel-columnas">

            <div class="desplegable">
                <button type="button" class="desplegable-toggle">EMPLEADOS</button>
                <div class="desplegable-opciones">
                    <a class="opcion" href="alta_empleado.php">ALTA EMPLEADO</a>
                    <a class="opcion" href="baja_empleado.php">BAJA EMPLEADO</a>
                </div>
            </div>

            <div class="desplegable">
                <button type="button" class="desplegable-toggle">ADMINISTRADORES</button>
                <div class="desplegable-opciones">
                    <a class="opcion" href="alta_administrador.php">ALTA ADMINISTRADOR</a>
                    <a class="opcion" href="baja_administrador.php">BAJA ADMINISTRADOR</a>
                </div>
            </div>

            <div class="desplegable">
                <button type="button" class="desplegable-toggle">MODIFICAR PRIMAS</button>
                <div class="desplegable-opciones">
                    <a class="opcion" href="modificar_prima.php?tipo=auto">AUTO</a>
                    <a class="opcion" href="modificar_prima.php?tipo=moto">MOTO</a>
                    <a class="opcion" href="modificar_prima.php?tipo=bici">BICI</a>
                    <a class="opcion" href="modificar_prima.php?tipo=bienes">BIENES</a>
                    <a class="opcion" href="modificar_zonas.php">COEFICIENTES POR LOCALIDAD</a>
                    <a class="opcion" href="modificar_valores.php">MARCAS Y MODELOS (VEHÍCULOS Y BIENES)</a>
                </div>
            </div>

            <a class="desplegable-toggle sin-flecha" href="pedir_informe.php">PEDIR INFORME</a>

        </div>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active');
        });

        document.querySelectorAll('button.desplegable-toggle:not(.sin-flecha)').forEach(function (b) {
            b.addEventListener('click', function () { b.parentElement.classList.toggle('abierto'); });
        });
    </script>
</body>
</html>
