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
<title>Alta administrador</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">ALTA ADMINISTRADOR</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:520px !important; margin-top:40px;">
    <form method="POST" action="guardar_administrador.php" class="form-cliente">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <div class="form-group"><label>NOMBRE</label><input type="text" name="nombre" id="nombre" required pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+" title="Solo letras y espacios"></div>
        <div class="form-group"><label>APELLIDO</label><input type="text" name="apellido" id="apellido" required pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+" title="Solo letras y espacios"></div>
        <div class="form-group"><label>DNI</label><input type="text" name="dni" id="dni" required inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" title="7 u 8 números"></div>
        <div class="form-group"><label>E-MAIL</label><input type="email" name="email" required></div>
        <div class="form-group"><label>NACIONALIDAD</label>
            <select name="nacionalidad" required style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align-last:center;">
                <option value="" disabled selected>Seleccione...</option>
                <?php foreach ($nacs as $n): ?><option value="<?= h($n) ?>"><?= h($n) ?></option><?php endforeach; ?>
            </select></div>
        <p style="font-size:12px;text-align:center;">Le enviamos un mail para que elija su contraseña.</p>
        <div class="form-action">
            <button type="submit" class="btn-submit">REGISTRAR</button>
            <button type="reset" class="btn-cancel">CANCELAR</button>
        </div>
    </form>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
    ['nombre', 'apellido'].forEach(function (id) { document.getElementById(id).addEventListener('input', function () { this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, ''); }); });
    document.getElementById('dni').addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });
</script>
</body>
</html>
