<?php
include("admin_helper.php");
requerirRol(['Administrador']);

$dni = trim($_GET['dni'] ?? '');
$persona = null;
$mensaje = '';
if ($dni !== '') {
    if (!preg_match('/^[0-9]{7,8}$/', $dni)) {
        $mensaje = "Ingresá un DNI válido (7 u 8 números).";
    } else {
        $n = (int)$dni;
        $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado FROM usuarios WHERE id_usuario = ?");
        $st->bind_param("i", $n);
        $st->execute();
        $persona = $st->get_result()->fetch_assoc();
        if (!$persona) $mensaje = "No existe ninguna persona registrada con ese DNI.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pedir informe</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="administrador.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">PEDIR INFORME</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="administrador.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:560px !important; margin-top:40px;">

    <div class="perfil-titulo" style="margin-top:0;">INFORME DE UNA PERSONA</div>
    <?php if ($mensaje): ?><div class="aviso-error"><?= h($mensaje) ?></div><?php endif; ?>
    <form method="GET" action="pedir_informe.php" class="form-cliente">
        <div class="form-group">
            <label>DNI</label>
            <input type="text" name="dni" value="<?= h($dni) ?>" inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" placeholder="Ej: 35123456" required>
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

    <?php if ($persona): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;margin-top:15px;">
        <p><strong><?= h($persona['nombre'] . ' ' . $persona['apellido']) ?></strong> · <?= h($persona['rol']) ?> · <?= h($persona['estado']) ?></p>
        <p><?= h($persona['mail']) ?></p>
    </div>
    <div class="form-action" style="margin-top:12px;">
        <a class="btn-submit" style="text-decoration:none;text-align:center;" href="informe.php?tipo=persona&formato=pdf&dni=<?= h(urlencode($dni)) ?>">DESCARGAR PDF</a>
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="informe.php?tipo=persona&formato=csv&dni=<?= h(urlencode($dni)) ?>">DESCARGAR EXCEL</a>
    </div>
    <?php endif; ?>

    <div class="perfil-titulo">INFORMES TOTALES</div>
    <div style="display:flex;flex-direction:column;gap:12px;">
        <?php foreach ([['clientes&alcance=activos', 'CLIENTES ACTIVOS'], ['clientes&alcance=historico', 'HISTÓRICO DE CLIENTES'],
                  ['empleados&alcance=activos', 'EMPLEADOS ACTIVOS'], ['empleados&alcance=historico', 'HISTÓRICO DE EMPLEADOS'],
                  ['administradores&alcance=activos', 'ADMINISTRADORES ACTIVOS'], ['administradores&alcance=historico', 'HISTÓRICO DE ADMINISTRADORES'],
                  ['polizas&alcance=activos', 'PÓLIZAS ACTIVAS'], ['polizas&alcance=historico', 'HISTÓRICO DE PÓLIZAS'],
                  ['primas', 'VALORES DE PRIMAS VIGENTES']] as [$t, $nombre]): ?>
        <div style="display:flex;gap:10px;align-items:center;">
            <div style="flex:1;font-weight:bold;color:#1e5a8e;"><?= h($nombre) ?></div>
            <a class="btn-submit" style="flex:none;text-decoration:none;text-align:center;padding:10px 16px;font-size:12px;" href="informe.php?tipo=<?= $t ?>&formato=pdf">PDF</a>
            <a class="btn-cancel" style="flex:none;text-decoration:none;text-align:center;padding:10px 16px;font-size:12px;height:auto;" href="informe.php?tipo=<?= $t ?>&formato=csv">EXCEL</a>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="perfil-titulo">INFORME DE COTIZACIONES</div>
    <form method="GET" action="informe.php" class="form-cliente">
        <input type="hidden" name="tipo" value="cotizaciones">
        <?php filtroPeriodo($_GET); ?>
        <div class="form-action">
            <button type="submit" name="formato" value="pdf" class="btn-submit">DESCARGAR PDF</button>
            <button type="submit" name="formato" value="csv" class="btn-cancel">DESCARGAR EXCEL</button>
        </div>
    </form>

    <div class="form-action" style="margin-top:22px;">
        <a class="btn-cancel" style="text-decoration:none;text-align:center;line-height:26px;" href="registro_informes.php">VER REGISTRO DE INFORMES PEDIDOS</a>
    </div>

    <p style="font-size:12px;color:#1e5a8e;margin-top:14px;">"Excel" descarga un archivo .csv que se abre directamente en Excel. Los informes "histórico" incluyen también a las cuentas que ya se dieron de baja. El de clientes muestra desde qué fecha está dada de alta cada cuenta, con y sin póliza. Los valores de primas incluyen los valores de autos, motos y bicicletas. Cada informe pedido queda registrado.</p>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
    var dni = document.querySelector('input[name="dni"]');
    dni.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });
</script>
</body>
</html>
