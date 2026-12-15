<?php
include("admin_helper.php");
require_once __DIR__ . "/perfil_helper.php";
require_once __DIR__ . "/mailer.php";
requerirRol(['Empleado', 'Administrador']);   // el empleado edita clientes y el administrador, empleados

$esAdmin = ($_SESSION['rol'] === 'Administrador');
$rolesPermitidos = $esAdmin ? ['Empleado'] : ['Cliente'];

$q = trim($_GET['q'] ?? $_POST['q'] ?? '');
$usuario = null;
$mensaje = '';
$esError = false;
$errores = [];
$enlaceDev = null;

if ($q !== '') {
    if (preg_match('/^[0-9]{7,8}$/', $q)) {
        $n = (int)$q;
        $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado, ultimo_acceso FROM usuarios WHERE id_usuario = ?");
        $st->bind_param("i", $n);
    } else {
        $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado, ultimo_acceso FROM usuarios WHERE mail = ?");
        $st->bind_param("s", $q);
    }
    $st->execute();
    $usuario = $st->get_result()->fetch_assoc();

    if (!$usuario) {
        $mensaje = "No se encontró ninguna cuenta con ese DNI o correo."; $esError = true;
    } elseif (!in_array($usuario['rol'], $rolesPermitidos, true)) {
        $mensaje = "No tenés permiso para editar cuentas de tipo " . $usuario['rol'] . "."; $esError = true; $usuario = null;
    } elseif ($usuario['estado'] !== 'Activo') {
        $mensaje = "Esa cuenta no está activa: no se pueden realizar acciones con ella."; $esError = true; $usuario = null;
    } elseif ($usuario['rol'] === 'Cliente') {
        // Un empleado no puede modificar la cuenta de un cliente sin autenticarlo (código enviado a su correo registrado)
        requerirAutenticacionCliente((int)$usuario['id_usuario'], 'editar_usuario.php?q=' . urlencode((string)$usuario['id_usuario']));
    }
}

if ($usuario && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    [$cambios, $errores] = validarCuenta($conn, $usuario, $_POST);

    if (!$errores && !$cambios) {
        $mensaje = "No hay cambios para guardar.";
    } elseif (!$errores) {
        $nuncaIngreso = empty($usuario['ultimo_acceso']);
        $tokenVerif = (isset($cambios['mail']) && !$nuncaIngreso) ? bin2hex(random_bytes(32)) : null;
        $tokenInvit = (isset($cambios['mail']) && $nuncaIngreso) ? bin2hex(random_bytes(32)) : null;
        $conn->begin_transaction();
        try {
            $idNuevo = guardarCuenta($conn, $usuario, $cambios, $tokenVerif ? hash('sha256', $tokenVerif) : null);
            if ($tokenInvit) {   // todavía no había elegido su contraseña: se le manda de nuevo la invitación
                $hash = hash('sha256', $tokenInvit);
                $up = $conn->prepare("UPDATE usuarios SET token_recuperacion = ?, token_expira = DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE id_usuario = ?");
                $up->bind_param("si", $hash, $idNuevo);
                $up->execute();
            }
            auditarAdmin($conn, 'EDITAR_USUARIO', "Cuenta {$usuario['id_usuario']} modificada" . (isset($cambios['dni']) ? " (nuevo DNI $idNuevo)" : "") . (isset($cambios['mail']) ? " (correo modificado)" : ""));
            $conn->commit();

            $mensaje = "Cambios guardados.";
            if ($tokenVerif || $tokenInvit) {
                $nombre = $cambios['nombre'] ?? $usuario['nombre'];
                if ($tokenInvit) {
                    $enlace = urlBase() . "/reset.php?token=" . $tokenInvit;
                    $envio = mailInvitacion($cambios['mail'], $nombre, $enlace, $usuario['rol'] === 'Empleado' ? 'empleado' : 'cliente');
                } else {
                    $enlace = urlBase() . "/confirmar_mail.php?token=" . $tokenVerif;
                    $envio = mailConfirmacion($cambios['mail'], $nombre, $enlace);
                }
                if ($envio['enviado']) $mensaje .= " Se envió un mail a " . $cambios['mail'] . ".";
                else { $mensaje .= " No se pudo enviar el mail al correo nuevo; entregale este enlace:"; $enlaceDev = $enlace; }
            }
            $q = (string)$idNuevo;
            $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado, ultimo_acceso FROM usuarios WHERE id_usuario = ?");
            $st->bind_param("i", $idNuevo);
            $st->execute();
            $usuario = $st->get_result()->fetch_assoc();
        } catch (Throwable $e) {
            $conn->rollback();
            $errores[] = "No se pudieron guardar los cambios. Si cambiaste el DNI, verificá que ya hayas aplicado las migraciones 6, 7 y 8 de la base de datos.";
        }
    }
}

$volver = $esAdmin ? 'administrador.php' : 'empleado.php';
$dniActual = $usuario ? dniDe((int)$usuario['id_usuario']) : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar usuario</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="<?= $volver ?>" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">EDITAR USUARIO</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="<?= $volver ?>">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:520px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>
    <?php if ($enlaceDev): ?><div class="info-box" style="display:block;border-left-color:#f39c12;"><p style="word-break:break-all;"><a href="<?= h($enlaceDev) ?>"><?= h($enlaceDev) ?></a></p></div><?php endif; ?>
    <?php if ($errores): ?><div class="aviso-error"><?php foreach ($errores as $e): ?><div><?= h($e) ?></div><?php endforeach; ?></div><?php endif; ?>

    <form method="GET" action="editar_usuario.php" class="form-cliente">
        <div class="form-group">
            <label>DNI O CORREO DE LA PERSONA</label>
            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Ej: 35123456" required>
        </div>
        <button type="submit" class="btn-submit">BUSCAR</button>
    </form>

<?php if ($usuario): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;margin-top:15px;">
        <p><strong><?= h($usuario['rol']) ?></strong> · <?= h($usuario['nombre'] . ' ' . $usuario['apellido']) ?></p>
        <?php if ($usuario['ultimo_acceso'] === null): ?><p style="font-size:12px;">Todavía no ingresó al sistema: si cambiás el correo se le vuelve a enviar la invitación para elegir su contraseña.</p><?php endif; ?>
    </div>

    <form method="POST" action="editar_usuario.php" class="form-cliente" style="margin-top:15px;">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="q" value="<?= h($q) ?>">
        <div class="form-group"><label>NOMBRE</label><input type="text" name="nombre" value="<?= h($_POST['nombre'] ?? $usuario['nombre']) ?>" required></div>
        <div class="form-group"><label>APELLIDO</label><input type="text" name="apellido" value="<?= h($_POST['apellido'] ?? $usuario['apellido']) ?>" required></div>
        <div class="form-group"><label>CORREO ELECTRÓNICO</label><input type="email" name="mail" value="<?= h($_POST['mail'] ?? $usuario['mail']) ?>" required></div>
        <div class="form-group"><label>DNI</label><input type="text" name="dni" value="<?= h($_POST['dni'] ?? $dniActual) ?>" inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" required></div>
        <div class="form-action">
            <button type="submit" class="btn-submit">GUARDAR CAMBIOS</button>
            <button type="button" class="btn-cancel" onclick="window.location.href='<?= $volver ?>'">CANCELAR</button>
        </div>
    </form>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
    var dni = document.querySelector('input[name="dni"]');
    if (dni) dni.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });
</script>
</body>
</html>
