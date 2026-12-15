<?php
include("admin_helper.php");
requerirRol(['Administrador']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modificar Primas</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="administrador.php" class="btn-volver"
            style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">MODIFICAR PRIMAS</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="administrador.php">Inicio</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Centrado horizontal y vertical -->
    <main style="min-height: calc(100vh - 100px); display: flex; align-items: center; justify-content: center; padding-bottom: 40px; box-sizing: border-box;">
        <div class="container alta-cliente-container" style="max-width: 500px !important; margin: 0 auto;">
            <div style="display: flex; flex-direction: column; gap: 15px;">
                <a class="btn-submit" style="display:flex;align-items:center;justify-content:center;height:55px;text-decoration:none;" href="modificar_prima.php?tipo=auto">AUTOS</a>
                <a class="btn-submit" style="display:flex;align-items:center;justify-content:center;height:55px;text-decoration:none;" href="modificar_prima.php?tipo=moto">MOTOS</a>
                <a class="btn-submit" style="display:flex;align-items:center;justify-content:center;height:55px;text-decoration:none;" href="modificar_prima.php?tipo=bici">BICICLETAS</a>
                <a class="btn-submit" style="display:flex;align-items:center;justify-content:center;height:55px;text-decoration:none;" href="modificar_prima.php?tipo=bienes">BIENES</a>
                <a class="btn-cancel" style="display:flex;align-items:center;justify-content:center;text-decoration:none;" href="modificar_zonas.php">COEFICIENTES POR LOCALIDAD</a>
            </div>
        </div>
    </main>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active');
        });
    </script>
</body>
</html>
