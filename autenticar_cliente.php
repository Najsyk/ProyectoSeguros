<?php
// Autenticación del cliente por el empleado: antes de modificar la cuenta o las pólizas de un cliente, el sistema envía un código de 6 dígitos
// al correo REGISTRADO del cliente y el empleado lo ingresa. Así se comprueba que quien hace el trámite es el titular.
include("admin_helper.php");
require_once __DIR__ . "/mailer.php";
requerirRol(['Empleado']);

const AUTH_CODIGO_MINUTOS = 10;   // vigencia del código
const AUTH_MAX_INTENTOS = 5;      // intentos permitidos por código
const AUTH_ESPERA_REENVIO = 30;   // segundos entre un envío y el siguiente

$dni = trim($_GET['dni'] ?? $_POST['dni'] ?? '');
$volver = trim($_GET['volver'] ?? $_POST['volver'] ?? '');
// Solo se vuelve a pantallas propias del sistema (archivo.php?parametros)
if (!preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.\-+]*)?$/', $volver)) $volver = 'empleado.php';

$mensaje = '';
$esError = false;
$codigoDev = null;   // solo si el envío de mails no está configurado (modo desarrollo)

if (!preg_match('/^[0-9]{7,8}$/', $dni)) {
    $cliente = null;
    $mensaje = "DNI inválido."; $esError = true;
} else {
    $n = (int)$dni;
    $st = $conn->prepare("SELECT u.nombre, u.apellido, u.mail, u.estado FROM usuarios u WHERE u.id_usuario = ? AND u.rol = 'Cliente'");
    $st->bind_param("i", $n);
    $st->execute();
    $cliente = $st->get_result()->fetch_assoc();
    if (!$cliente) { $mensaje = "No existe un cliente con ese DNI."; $esError = true; }
    elseif ($cliente['estado'] !== 'Activo') { $mensaje = "Esa cuenta no está activa: no se pueden realizar acciones con ella."; $esError = true; $cliente = null; }
}

if ($cliente && clienteAutenticado((int)$dni)) {   // ya estaba autenticado
    header("Location: " . $volver);
    exit;
}

function enmascararMail(string $m): string {
    [$u, $d] = array_pad(explode('@', $m, 2), 2, '');
    return mb_substr($u, 0, 2) . str_repeat('*', max(2, mb_strlen($u) - 2)) . '@' . $d;
}

$cod = $_SESSION['auth_cod'][$dni] ?? null;   // código pendiente: ['hash','exp','intentos','envio']

if ($cliente && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'enviar') {
        if ($cod && ($cod['envio'] ?? 0) > time() - AUTH_ESPERA_REENVIO) {
            $mensaje = "Ya se envió un código hace instantes. Esperá unos segundos para pedir otro."; $esError = true;
        } else {
            $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $_SESSION['auth_cod'][$dni] = $cod = [
                'hash' => hash_hmac('sha256', $codigo, session_id()),
                'exp' => time() + AUTH_CODIGO_MINUTOS * 60, 'intentos' => 0, 'envio' => time(),
            ];
            $envio = mailCodigoCliente($cliente['mail'], $cliente['nombre'], $codigo, $_SESSION['nombre'] . ' ' . $_SESSION['apellido']);
            auditarAdmin($conn, 'CODIGO_CLIENTE', "Código de verificación enviado al cliente DNI $dni");
            if ($envio['enviado']) {
                $mensaje = "Enviamos un código de 6 dígitos a " . enmascararMail($cliente['mail']) . ". Pedíselo al cliente.";
            } elseif ($envio['modo'] === 'log' && !empty(configMail()['mostrar_enlace_si_no_hay_smtp'])) {
                $codigoDev = $codigo;   // desarrollo: el envío de mails está desactivado
                $mensaje = "El envío de mails no está configurado (config_mail.php).";
            } else {
                unset($_SESSION['auth_cod'][$dni]); $cod = null;
                $mensaje = "No se pudo enviar el código al correo del cliente. Intentá de nuevo en un momento."; $esError = true;
            }
        }
    } elseif ($accion === 'verificar') {
        $ingresado = preg_replace('/\D/', '', $_POST['codigo'] ?? '');
        if (!$cod) {
            $mensaje = "Primero pedí el código."; $esError = true;
        } elseif ($cod['exp'] < time()) {
            unset($_SESSION['auth_cod'][$dni]); $cod = null;
            $mensaje = "El código venció. Pedí uno nuevo."; $esError = true;
        } elseif ($cod['intentos'] >= AUTH_MAX_INTENTOS) {
            unset($_SESSION['auth_cod'][$dni]); $cod = null;
            $mensaje = "Superaste los intentos permitidos. Pedí un código nuevo."; $esError = true;
        } elseif (!hash_equals($cod['hash'], hash_hmac('sha256', $ingresado, session_id()))) {
            $_SESSION['auth_cod'][$dni]['intentos']++;
            $cod['intentos']++;
            $mensaje = "Código incorrecto. Te quedan " . max(0, AUTH_MAX_INTENTOS - $cod['intentos']) . " intento(s)."; $esError = true;
        } else {
            unset($_SESSION['auth_cod'][$dni]);
            $_SESSION['auth_cliente'][(int)$dni] = time() + AUTH_CLIENTE_MINUTOS * 60;
            auditarAdmin($conn, 'AUTENTICAR_CLIENTE', "Identidad del cliente DNI $dni verificada con código enviado a su correo");
            header("Location: " . $volver);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Autenticar cliente</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="empleado.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">AUTENTICAR CLIENTE</h1>
</div>

<div class="container alta-cliente-container" style="max-width:500px !important; margin-top:40px;">
    <?php if ($mensaje): ?><div class="<?= $esError ? 'aviso-error' : 'aviso-ok' ?>"><?= h($mensaje) ?></div><?php endif; ?>
    <?php if ($codigoDev !== null): ?>
        <div class="aviso-faltantes">Modo desarrollo: el código es <strong><?= h($codigoDev) ?></strong> (también quedó registrado en logs/mail.log). En producción solo llega al correo del cliente.</div>
    <?php endif; ?>

<?php if ($cliente): ?>
    <div class="info-box" style="display:block;border-left-color:#4facfe;">
        <p><strong>Cliente:</strong> <?= h($cliente['nombre'] . ' ' . $cliente['apellido']) ?> (DNI <?= h($dni) ?>)</p>
        <p style="font-size:13px;">Para modificar su cuenta o sus pólizas hay que comprobar que es el titular. Le enviamos un código de 6 dígitos a su correo registrado (<strong><?= h(enmascararMail($cliente['mail'])) ?></strong>): pedíselo y escribilo acá. Vale <?= AUTH_CLIENTE_MINUTOS ?> minutos para este cliente.</p>
    </div>

    <form method="POST" action="autenticar_cliente.php" class="form-action" style="margin-top:12px;">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="dni" value="<?= h($dni) ?>">
        <input type="hidden" name="volver" value="<?= h($volver) ?>">
        <button type="submit" name="accion" value="enviar" class="<?= $cod ? 'btn-cancel' : 'btn-submit' ?>"><?= $cod ? 'REENVIAR CÓDIGO' : 'ENVIAR CÓDIGO AL CORREO DEL CLIENTE' ?></button>
    </form>

    <?php if ($cod): ?>
    <form method="POST" action="autenticar_cliente.php" class="form-cliente" style="margin-top:15px;" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="dni" value="<?= h($dni) ?>">
        <input type="hidden" name="volver" value="<?= h($volver) ?>">
        <div class="form-group">
            <label>CÓDIGO QUE RECIBIÓ EL CLIENTE</label>
            <input type="text" name="codigo" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="6 dígitos" required autofocus>
        </div>
        <button type="submit" name="accion" value="verificar" class="btn-submit">VERIFICAR Y CONTINUAR</button>
    </form>
    <?php endif; ?>
<?php else: ?>
    <div class="form-action"><button type="button" class="btn-cancel" onclick="window.location.href='empleado.php'">VOLVER AL PANEL</button></div>
<?php endif; ?>
</div>
</body>
</html>
