<?php
include("admin_helper.php");
require_once __DIR__ . "/perfil_helper.php";
require_once __DIR__ . "/mailer.php";
requerirRol(['Cliente', 'Empleado', 'Administrador']);

$idUsuario = (int)$_SESSION['id_usuario'];
$rol = $_SESSION['rol'];
$campos = definicionCampos($rol);
$nacionalidades = listaNacionalidades($conn);
$localidades = $rol === 'Cliente' ? listaLocalidades($conn) : null;
$errores = [];

$perfil = cargarPerfil($conn, $idUsuario);
if (!$perfil['usuario']) { header("Location: logout.php"); exit; }
$u = $perfil['usuario'];
$extra = $perfil['extra'];

// ---------- Guardar ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();

    // DNI y fecha de nacimiento: una vez cargados no se modifican desde autogestión (hay que hablar con un asesor)
    $post = $_POST;
    $errores = [];
    $dniCargado = dniDe($idUsuario);
    if ($dniCargado !== '') {
        if (isset($post['dni']) && trim((string)$post['dni']) !== $dniCargado) $errores[] = "El DNI no se puede modificar desde tu perfil. Comunicate con un asesor.";
        unset($post['dni']);
    }
    $nacCargada = trim((string)($extra['fecha_nacimiento'] ?? ''));
    if ($nacCargada !== '') {
        if (isset($post['fecha_nacimiento']) && trim((string)$post['fecha_nacimiento']) !== $nacCargada) $errores[] = "La fecha de nacimiento no se puede modificar desde tu perfil. Comunicate con un asesor.";
        unset($post['fecha_nacimiento']);
    }

    // Cuenta: nombre, apellido, correo y DNI
    [$cuenta, $errCuenta] = validarCuenta($conn, $u, $post);
    $errores = array_merge($errores, $errCuenta);

    // Datos de la tabla del rol
    $cambios = [];
    foreach ($campos as $clave => $def) {
        if ($def[3] === 'nunca' || !array_key_exists($clave, $post)) continue;
        $actual = trim((string)($extra[$clave] ?? ''));
        $nuevo  = trim((string)$post[$clave]);
        if ($nuevo === '') {
            if ($actual !== '') $errores[] = "{$def[0]} no puede quedar vacío.";
            continue;
        }
        if ($nuevo === $actual) continue;
        [$ok, $v] = validarCampo($conn, $clave, $nuevo, $idUsuario);
        if ($ok) $cambios[$clave] = $v; else $errores[] = $v;
    }

    $idFinal = isset($cuenta['dni']) ? (int)$cuenta['dni'] : $idUsuario;
    $dniFinal = dniDe($idFinal);
    $tabla = $rol === 'Cliente' ? 'clientes' : ($rol === 'Empleado' ? 'empleados' : 'administradores');
    if ($rol !== 'Administrador' && !$perfil['existeFila'] && $dniFinal !== '') $cambios['dni'] = $dniFinal;   // al crear la ficha se guarda el DNI
    if (!$errores && $rol === 'Cliente' && !$perfil['existeFila'] && $dniFinal === '') {
        $errores[] = "Para crear tu ficha de cliente completá el DNI.";
    }

    if (!$errores && ($cuenta || $cambios)) {
        $tokenVerif = isset($cuenta['mail']) ? bin2hex(random_bytes(32)) : null;
        $conn->begin_transaction();
        try {
            $idNuevo = guardarCuenta($conn, $u, $cuenta, $tokenVerif ? hash('sha256', $tokenVerif) : null);

            if ($cambios && $campos) {
                $cols  = array_keys($cambios);   // vienen de la definición fija de campos, nunca del usuario
                $vals  = array_values($cambios);
                $tipos = str_repeat('s', count($vals));
                if ($perfil['existeFila']) {
                    $sets = implode(', ', array_map(fn($c) => "$c = ?", $cols));
                    $params = [...$vals, $idNuevo];
                    $st = $conn->prepare("UPDATE $tabla SET $sets WHERE id_usuario = ?");
                    $st->bind_param($tipos . 'i', ...$params);
                    $st->execute();
                } else {
                    $listaCols = implode(', ', $cols);
                    $marcas = implode(', ', array_fill(0, count($cols), '?'));
                    if ($rol === 'Empleado') {
                        $legajoTmp = 'TMP-' . bin2hex(random_bytes(6));
                        $params = [$idNuevo, $legajoTmp, ...$vals];
                        $st = $conn->prepare("INSERT INTO empleados (id_usuario, legajo, $listaCols) VALUES (?, ?, $marcas)");
                        $st->bind_param('is' . $tipos, ...$params);
                        $st->execute();
                        $legajo = 'LEG-' . str_pad((string)$conn->insert_id, 4, '0', STR_PAD_LEFT);
                        $st = $conn->prepare("UPDATE empleados SET legajo = ? WHERE id_usuario = ?");
                        $st->bind_param("si", $legajo, $idNuevo);
                        $st->execute();
                    } else {
                        $params = [$idNuevo, ...$vals];
                        $st = $conn->prepare("INSERT INTO $tabla (id_usuario, $listaCols) VALUES (?, $marcas)");   // clientes o administradores
                        $st->bind_param('i' . $tipos, ...$params);
                        $st->execute();
                    }
                }
            }
            $_SESSION['id_usuario'] = $idNuevo;   // para que la auditoría use el id nuevo
            auditarAdmin($conn, 'EDITAR_PERFIL', "Datos de perfil actualizados" . (isset($cuenta['dni']) ? " (DNI modificado)" : "") . (isset($cuenta['mail']) ? " (correo modificado)" : ""));
            $conn->commit();
            if (isset($cuenta['nombre'])) $_SESSION['nombre'] = $cuenta['nombre'];
            if (isset($cuenta['apellido'])) $_SESSION['apellido'] = $cuenta['apellido'];

            // Correo nuevo: se manda el enlace de confirmación a esa dirección
            $aviso = '';
            if ($tokenVerif) {
                $enlace = urlBase() . "/confirmar_mail.php?token=" . $tokenVerif;
                $envio = mailConfirmacion($cuenta['mail'], $cuenta['nombre'] ?? $u['nombre'], $enlace);
                if ($envio['enviado']) $aviso = '&mail=1';
                elseif (!empty(configMail()['mostrar_enlace_si_no_hay_smtp']) && empty(configMail()['smtp_activo'])) { $_SESSION['flash_enlace'] = $enlace; $aviso = '&mail=1'; }
                else $aviso = '&mail=0';
            }
            header("Location: mi_perfil.php?ok=1" . $aviso);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['id_usuario'] = $idUsuario;
            $errores[] = "No se pudieron guardar los datos. Si cambiaste el DNI, verificá que ya hayas aplicado las migraciones 6, 7 y 8 de la base de datos.";
        }
    } elseif (!$errores) {
        header("Location: mi_perfil.php");
        exit;
    }
}

$faltan = camposFaltantes($rol, $extra, $idUsuario, $nacionalidades, $localidades);
$abrirEdicion = (bool)($faltan || $errores);
$dniActual = dniDe($idUsuario);
$flashEnlace = $_SESSION['flash_enlace'] ?? null;
unset($_SESSION['flash_enlace']);
$notaBloqueo = '🔒 Este dato no se puede modificar desde tu perfil. Para cambiarlo, comunicate con un asesor' . ($rol === 'Cliente' ? ' por el <a href="chat_cliente.php">chat</a>' : '') . '.';

function valorCampo(string $clave, $porDefecto, bool $repoblar): string {
    if ($repoblar && isset($_POST[$clave])) return trim((string)$_POST[$clave]);
    return (string)$porDefecto;
}

function renderCampo(string $etiqueta, string $nombre, string $valor, string $tipo, string $edicion, bool $falta, bool $editableAhora, string $extraAttr = '', array $opciones = [], string $nota = ''): void { ?>
        <div class="form-group <?= $falta ? 'campo-faltante' : '' ?>">
            <label><?= h($etiqueta) ?></label>
            <?php if ($edicion === 'nunca'): ?>
                <input type="text" value="<?= h($valor) ?>" readonly <?= $nota !== '' ? 'class="bloqueado" title="Este dato no se puede modificar" style="cursor:not-allowed;"' : '' ?>>
                <?php if ($nota !== ''): ?><div class="nota-bloqueo" style="display:none;color:#1e5a8e;font-size:12px;font-weight:bold;text-align:center;margin-top:5px;"><?= $nota ?></div><?php endif; ?>
            <?php elseif ($tipo === 'select'): ?>
                <select name="<?= h($nombre) ?>" data-edicion="<?= h($edicion) ?>" <?= $editableAhora ? '' : 'disabled' ?>
                        style="width:100%;padding:12px;border-radius:10px;border:none;background:#fff;color:#333;font-weight:500;text-align:center;">
                    <option value="">Seleccione...</option>
                    <?php foreach ($opciones as $o): ?><option value="<?= h($o) ?>" <?= $o === $valor ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?>
                </select>
            <?php else: ?>
                <input type="<?= h($tipo) ?>" name="<?= h($nombre) ?>" value="<?= h($valor) ?>" data-edicion="<?= h($edicion) ?>"
                       <?= $extraAttr ?> <?= $editableAhora ? '' : 'readonly' ?>>
            <?php endif; ?>
            <?php if ($falta): ?><div class="aviso-campo">⚠ Falta completar este dato</div><?php endif; ?>
        </div>
<?php }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mi perfil</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="inicio.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">MI PERFIL</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="inicio.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:560px !important; margin-top:40px;">

    <?php if (isset($_GET['ok'])): ?><div class="aviso-ok">Datos guardados correctamente.</div><?php endif; ?>
    <?php if (($_GET['mail'] ?? '') === '1'): ?>
    <div class="aviso-faltantes" style="border-left-color:#f39c12;">
        Cambiaste tu correo. Te enviamos un enlace de confirmación a la dirección nueva: hasta confirmarla no vas a poder volver a iniciar sesión.
        <?php if ($flashEnlace): ?><br><strong>Modo desarrollo:</strong> <a href="<?= h($flashEnlace) ?>" style="color:#1e5a8e;word-break:break-all;"><?= h($flashEnlace) ?></a><?php endif; ?>
    </div>
    <?php elseif (($_GET['mail'] ?? '') === '0'): ?>
    <div class="aviso-error">Guardamos tu correo nuevo, pero no pudimos enviar el mail de confirmación. Pedí el reenvío desde la pantalla de ingreso.</div>
    <?php endif; ?>

    <?php if ($errores): ?>
    <div class="aviso-error"><strong>No se guardaron los cambios:</strong>
        <ul style="margin:6px 0 0 18px;padding:0;"><?php foreach ($errores as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <?php if ($faltan): ?>
    <div class="aviso-faltantes">
        <strong>Faltan datos por completar</strong><br>
        <?= isset($_GET['completar']) ? 'Antes de seguir necesitamos que completes: ' : 'Completá: ' ?><strong><?= h(implode(', ', $faltan)) ?></strong>.
        <?php if ($rol === 'Cliente'): ?><br>Los usamos para tus pólizas y para calcular la prima.<?php endif; ?>
        <?php if (isset($_GET['completar'])): ?><br><a href="inicio.php" style="color:#1e5a8e;font-weight:bold;">Completar más tarde</a><?php endif; ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="mi_perfil.php" class="form-cliente" id="form-perfil">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

        <div class="perfil-titulo">DATOS DE LA CUENTA</div>
        <?php
        renderCampo('NOMBRE', 'nombre', valorCampo('nombre', $u['nombre'], (bool)$errores), 'text', 'siempre', false, $abrirEdicion);
        renderCampo('APELLIDO', 'apellido', valorCampo('apellido', $u['apellido'], (bool)$errores), 'text', 'siempre', false, $abrirEdicion);
        renderCampo('CORREO ELECTRÓNICO', 'mail', valorCampo('mail', $u['mail'], (bool)$errores), 'email', 'siempre', false, $abrirEdicion);
        renderCampo('ÚLTIMO ACCESO', 'acceso', $u['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($u['ultimo_acceso'])) : '—', 'text', 'nunca', false, false);
        ?>

        <div class="perfil-titulo">DATOS PERSONALES</div>
        <?php
        $dniBloqueado = ($dniActual !== '');   // con DNI cargado se muestra solo de lectura; sin DNI se puede completar
        renderCampo('DNI', 'dni', valorCampo('dni', $dniActual, (bool)$errores && !$dniBloqueado), 'text', $dniBloqueado ? 'nunca' : 'siempre', $dniActual === '', $dniActual === '' || $abrirEdicion, 'inputmode="numeric" maxlength="8"', [], $dniBloqueado ? $notaBloqueo : '');
        foreach ($campos as $clave => $def) {
            [$etiqueta, , $tipo, $edicion, $requerido] = $def;
            $valor = valorCampo($clave, $extra[$clave] ?? '', (bool)$errores);
            $actual = trim((string)($extra[$clave] ?? ''));
            $falta = ($requerido && $actual === '') || ($clave === 'nacionalidad' && $actual !== '' && !in_array($actual, $nacionalidades, true))
                 || ($clave === 'localidad' && $actual !== '' && !in_array($actual, $localidades ?? [], true));
            if ($clave === 'nacionalidad' && !in_array($valor, $nacionalidades, true)) $valor = '';
            if ($edicion === 'nunca' && $valor === '') $valor = 'Se asigna al completar tus datos';
            $attr = $clave === 'localidad' ? 'list="lista-localidades" autocomplete="off"' : ($clave === 'celular' ? 'inputmode="numeric"' : '');
            $nota = '';
            if ($clave === 'fecha_nacimiento' && $actual !== '') {   // una vez cargada, la fecha de nacimiento es solo de lectura
                $edicion = 'nunca'; $falta = false; $nota = $notaBloqueo;
                $valor = date('d/m/Y', strtotime($actual));
            }
            renderCampo($etiqueta, $clave, $valor, $tipo, $edicion, $falta, $falta || $abrirEdicion, $attr, $clave === 'nacionalidad' ? $nacionalidades : [], $nota);
            if ($clave === 'localidad') echo '<datalist id="lista-localidades"></datalist>';
        }
        ?>

        <div class="form-action" id="acciones" style="<?= $abrirEdicion ? '' : 'display:none;' ?>">
            <button type="submit" class="btn-submit">GUARDAR</button>
            <button type="button" class="btn-cancel" onclick="window.location.href='mi_perfil.php'">CANCELAR</button>
        </div>
        <?php if (!$abrirEdicion): ?>
        <div class="form-action" id="boton-editar"><button type="button" class="btn-submit" id="btn-editar">EDITAR DATOS</button></div>
        <?php endif; ?>
    </form>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });

    ['dni', 'celular'].forEach(function (n) {
        var el = document.querySelector('input[name="' + n + '"]');
        if (el) el.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });
    });
    var nac = document.querySelector('input[name="fecha_nacimiento"]');
    if (nac) { var lim = new Date(); lim.setFullYear(lim.getFullYear() - 18); nac.max = lim.toISOString().split('T')[0]; }

    var btn = document.getElementById('btn-editar');
    if (btn) btn.addEventListener('click', function () {
        document.querySelectorAll('[data-edicion="siempre"]').forEach(function (i) { i.removeAttribute('readonly'); i.removeAttribute('disabled'); });
        document.getElementById('acciones').style.display = 'flex';
        document.getElementById('boton-editar').style.display = 'none';
    });
    // los campos deshabilitados no se envían: se habilitan justo antes de enviar
    document.getElementById('form-perfil').addEventListener('submit', function () {
        document.querySelectorAll('select[disabled]').forEach(function (s) { s.removeAttribute('disabled'); });
    });

    // Campos de solo lectura (DNI, fecha de nacimiento): al intentar tocarlos se explica cómo modificarlos
    document.querySelectorAll('input.bloqueado').forEach(function (i) {
        function mostrar() { var n = i.closest('.form-group').querySelector('.nota-bloqueo'); if (n) n.style.display = 'block'; }
        i.addEventListener('click', mostrar);
        i.addEventListener('focus', mostrar);
    });

    var dl = document.getElementById('lista-localidades');
    if (dl) fetch('localidades.php').then(function (r) { return r.json(); }).then(function (lista) {
        lista.forEach(function (n) { var o = document.createElement('option'); o.value = n; dl.appendChild(o); });
    }).catch(function () {});
</script>
</body>
</html>
