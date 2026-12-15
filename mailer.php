<?php
// Envío de correos por SMTP (sin librerías externas) y plantillas de los mails del sistema.

function configMail(): array {
    static $c = null;
    if ($c === null) $c = require __DIR__ . '/config_mail.php';
    return $c;
}

function urlBase(): string {
    $c = configMail();
    if (!empty($c['url_base'])) return rtrim($c['url_base'], '/');
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $proto . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
}

function limpiarCabecera(string $s): string {
    return trim(str_replace(["\r", "\n"], ' ', $s));
}

function esc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Devuelve ['enviado' => bool, 'modo' => 'smtp'|'log'|'error', 'error' => string]
function enviarMail(string $para, string $asunto, string $html): array {
    $c = configMail();
    $para = limpiarCabecera($para);
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        return ['enviado' => false, 'modo' => 'error', 'error' => 'Dirección de correo inválida'];
    }
    if (empty($c['smtp_activo'])) {
        registrarCorreo($para, $asunto, $html, 'SMTP desactivado (config_mail.php)');
        return ['enviado' => false, 'modo' => 'log', 'error' => 'SMTP desactivado'];
    }
    try {
        // Si la carpeta PHPMailer/ está en el proyecto se usa esa librería; si no, el envío SMTP propio de este archivo
        if (is_file(__DIR__ . '/PHPMailer/src/PHPMailer.php')) phpMailerEnviar($c, $para, $asunto, $html);
        else smtpEnviar($c, $para, $asunto, $html);
        return ['enviado' => true, 'modo' => 'smtp', 'error' => ''];
    } catch (Throwable $e) {
        registrarCorreo($para, $asunto, $html, 'ERROR: ' . $e->getMessage());
        return ['enviado' => false, 'modo' => 'error', 'error' => $e->getMessage()];
    }
}

// Envío con la librería PHPMailer (copiar su carpeta "src" en PHPMailer/src/)
function phpMailerEnviar(array $c, string $para, string $asunto, string $html): void {
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';
    $m = new \PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host = $c['host'];
    $m->SMTPAuth = true;
    $m->Username = $c['usuario'];
    $m->Password = $c['clave'];
    $m->Port = (int)$c['puerto'];
    $m->SMTPSecure = ((int)$c['puerto'] === 465) ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    if (empty($c['verificar_certificado'])) {
        $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
    }
    $m->CharSet = 'UTF-8';
    $m->setFrom($c['remitente'], $c['nombre_remitente'] ?? '');
    $m->addAddress($para);
    $m->isHTML(true);
    $m->Subject = $asunto;
    $m->Body = $html;
    $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $html))));
    $m->send();
}

function registrarCorreo(string $para, string $asunto, string $html, string $nota): void {
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    preg_match_all('/href="([^"]+)"/', $html, $m);
    $linea = "[" . date('Y-m-d H:i:s') . "] Para: $para | Asunto: $asunto | $nota\n";
    foreach (array_unique($m[1]) as $enlace) $linea .= "    Enlace: " . html_entity_decode($enlace) . "\n";
    @file_put_contents($dir . '/mail.log', $linea . "\n", FILE_APPEND);
}

function smtpEnviar(array $c, string $para, string $asunto, string $html): void {
    $esSsl = ((int)$c['puerto'] === 465);
    $verificar = !empty($c['verificar_certificado']);
    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => $verificar, 'verify_peer_name' => $verificar, 'allow_self_signed' => !$verificar,
    ]]);
    $fp = @stream_socket_client(($esSsl ? 'ssl' : 'tcp') . "://{$c['host']}:{$c['puerto']}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("No se pudo conectar a {$c['host']}:{$c['puerto']} ($errstr)");
    stream_set_timeout($fp, 15);

    $leer = function () use ($fp): string {
        $resp = '';
        while (($l = fgets($fp, 515)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        return $resp;
    };
    $cmd = function (string $linea, array $esperados) use ($fp, $leer): string {
        fwrite($fp, $linea . "\r\n");
        $r = $leer();
        if (!in_array((int)substr($r, 0, 3), $esperados, true)) throw new RuntimeException('SMTP: ' . trim($r));
        return $r;
    };

    try {
        $r = $leer();
        if ((int)substr($r, 0, 3) !== 220) throw new RuntimeException('SMTP: ' . trim($r));
        $cmd('EHLO localhost', [250]);
        if (!$esSsl) {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo establecer la conexión segura (TLS)');
            }
            $cmd('EHLO localhost', [250]);
        }
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($c['usuario']), [334]);
        $cmd(base64_encode($c['clave']), [235]);

        $desde = limpiarCabecera($c['remitente']);
        $nombre = limpiarCabecera($c['nombre_remitente'] ?? '');
        $from = $nombre !== '' ? '=?UTF-8?B?' . base64_encode($nombre) . '?= <' . $desde . '>' : $desde;
        $dominio = substr(strrchr($desde, '@'), 1) ?: 'localhost';

        $cmd("MAIL FROM:<$desde>", [250]);
        $cmd("RCPT TO:<$para>", [250, 251]);
        $cmd('DATA', [354]);

        $cabeceras = [
            'Date: ' . date('r'),
            'From: ' . $from,
            'To: <' . $para . '>',
            'Subject: =?UTF-8?B?' . base64_encode(limpiarCabecera($asunto)) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $dominio . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $mensaje = implode("\r\n", $cabeceras) . "\r\n\r\n" . chunk_split(base64_encode($html), 76, "\r\n");
        $cmd($mensaje . '.', [250]);
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

// ---------- Plantilla común de los mails ----------
// Todos los mails del sistema usan la misma estructura: encabezado con el nombre del sistema y el título, saludo, párrafos,
// recuadro destacado (opcional), botón con enlace (opcional), nota al pie y aviso de mensaje automático.
// Cada párrafo es un texto, o un par [etiqueta, texto] que se muestra como «Etiqueta: texto».
function plantillaMailGeneral(string $titulo, string $saludo, array $parrafos, ?string $botonTexto = null, ?string $enlace = null, string $pie = '', ?string $destacado = null): string {
    $sistema = configMail()['nombre_remitente'] ?? 'Seguros';
    $cuerpo = '';
    foreach ($parrafos as $p) {
        $cuerpo .= '<p style="margin:0 0 14px;">' . (is_array($p) ? '<strong>' . esc($p[0]) . ':</strong> ' . esc($p[1]) : esc($p)) . '</p>';
    }
    $recuadro = $destacado !== null
        ? '<p style="margin:22px 0;padding:16px;background:#eaf3fb;border-radius:10px;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;color:#1e5a8e;">' . esc($destacado) . '</p>' : '';
    $boton = ($botonTexto !== null && $enlace !== null)
        ? '<p style="text-align:center;margin:26px 0;"><a href="' . esc($enlace) . '" style="background:#4facfe;color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 28px;border-radius:10px;display:inline-block;">' . esc($botonTexto) . '</a></p>'
          . '<p style="font-size:12px;color:#777;margin:0 0 14px;">Si el botón no funciona, copiá y pegá este enlace en tu navegador:<br><span style="word-break:break-all;">' . esc($enlace) . '</span></p>' : '';
    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . esc($titulo) . '</title></head>'
        . '<body style="margin:0;padding:24px;background:#eaf3fb;font-family:Arial,Helvetica,sans-serif;color:#333;">'
        . '<div style="max-width:540px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.12);">'
        . '<div style="background:#1e5a8e;color:#ffffff;padding:18px 24px;">'
        . '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.8;">' . esc($sistema) . '</div>'
        . '<div style="font-size:20px;font-weight:bold;margin-top:4px;">' . esc($titulo) . '</div></div>'
        . '<div style="padding:24px;line-height:1.5;font-size:15px;">'
        . '<p style="margin:0 0 14px;">' . esc($saludo) . '</p>' . $cuerpo . $recuadro . $boton
        . ($pie !== '' ? '<p style="font-size:12px;color:#777;margin:0;">' . esc($pie) . '</p>' : '')
        . '</div>'
        . '<div style="background:#f4f7fc;padding:12px 24px;font-size:11px;color:#888;text-align:center;">Este es un mensaje automático de ' . esc($sistema) . '. Por favor, no respondas a este correo.</div>'
        . '</div></body></html>';
}

// Versión anterior (un solo párrafo y botón obligatorio): se mantiene para no romper llamadas existentes
function plantillaMail(string $titulo, string $saludo, string $texto, string $botonTexto, string $enlace, string $pie): string {
    return plantillaMailGeneral($titulo, $saludo, [$texto], $botonTexto, $enlace, $pie);
}

function mailConfirmacion(string $para, string $nombre, string $enlace): array {
    return enviarMail($para, 'Confirmá tu cuenta', plantillaMailGeneral('Confirmá tu cuenta', "Hola $nombre,",
        ['Gracias por registrarte. Para activar tu cuenta, confirmá tu correo electrónico con el siguiente botón.', 'El enlace vence en 48 horas.'],
        'CONFIRMAR MI CUENTA', $enlace, 'Si no creaste esta cuenta, ignorá este mensaje.'));
}

function mailRecuperacion(string $para, string $nombre, string $enlace): array {
    return enviarMail($para, 'Cambiá tu contraseña', plantillaMailGeneral('Cambio de contraseña', "Hola $nombre,",
        ['Recibimos un pedido para cambiar tu contraseña. Usá el siguiente botón para elegir una nueva.', 'El enlace vence en 1 hora y solo se puede usar una vez.'],
        'CAMBIAR MI CONTRASEÑA', $enlace, 'Si no lo pediste vos, ignorá este mensaje: tu contraseña no cambia.'));
}

function mailInvitacion(string $para, string $nombre, string $enlace, string $tipo): array {
    $quien = $tipo === 'empleado' ? 'empleado del sistema' : ($tipo === 'administrador' ? 'administrador del sistema' : 'cliente');
    return enviarMail($para, 'Tu cuenta fue creada: elegí tu contraseña', plantillaMailGeneral('Tu cuenta fue creada', "Hola $nombre,",
        ["Te dimos de alta como $quien. Para empezar a usar tu cuenta, elegí tu contraseña con el siguiente botón.", 'El enlace vence en 7 días.'],
        'ELEGIR MI CONTRASEÑA', $enlace, 'Si creés que se trata de un error, ignorá este mensaje.'));
}

// Aviso al titular cuando un empleado dio de baja su póliza
function mailAvisoBaja(string $para, string $nombre, string $numero, string $empleado, string $motivo, string $hasta = ''): array {
    $parrafos = ["Un empleado ($empleado) registró la baja de tu póliza $numero.", ['Motivo', $motivo]];
    if ($hasta !== '') $parrafos[] = 'Tu póliza mantiene su cobertura hasta el ' . date('d/m/Y', strtotime($hasta)) . '. No se van a realizar más cobros ni se renueva.';
    $parrafos[] = 'Si no pediste esta baja, comunicate con nosotros de inmediato.';
    return enviarMail($para, "Se registró la baja de tu póliza $numero",
        plantillaMailGeneral('Se registró la baja de tu póliza', "Hola $nombre,", $parrafos));
}

// Código para que un empleado compruebe la identidad del cliente antes de modificar su cuenta o sus pólizas
function mailCodigoCliente(string $para, string $nombre, string $codigo, string $empleado): array {
    return enviarMail($para, "Tu código de verificación: $codigo", plantillaMailGeneral('Tu código de verificación', "Hola $nombre,",
        ["Un empleado ($empleado) quiere hacer cambios en tu cuenta o en tus pólizas. Para confirmar que sos vos, decile este código:"],
        null, null, 'El código vence en 10 minutos. Si no estás haciendo ningún trámite, ignorá este mensaje y no compartas el código.', $codigo));
}

// Aviso al titular cuando un empleado rechazó su solicitud de póliza (incluye el motivo que escribió el empleado)
function mailPolizaRechazada(string $para, string $nombre, string $numero, string $motivo): array {
    return enviarMail($para, "Tu solicitud $numero fue rechazada", plantillaMailGeneral('Tu solicitud fue rechazada', "Hola $nombre,",
        ["Revisamos tu solicitud de póliza $numero y no pudimos aprobarla.", ['Motivo', $motivo],
         'Podés iniciar una nueva consulta con los datos corregidos, o escribirnos por el chat si tenés dudas.']));
}

// ---------- Página simple de aviso (para scripts públicos) ----------
function paginaAviso(string $titulo, string $mensaje, ?string $enlaceDev = null, string $volverHref = 'index.html', string $volverTexto = 'VOLVER AL LOGIN', bool $error = false): void {
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= esc($titulo) ?></title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="container alta-cliente-container" style="max-width:520px !important; margin-top:80px;">
    <h2 style="text-align:center;margin-top:0;"><?= esc($titulo) ?></h2>
    <p style="text-align:center;font-weight:bold;color:<?= $error ? '#a11' : '#1e5a8e' ?>;"><?= esc($mensaje) ?></p>
    <?php if ($enlaceDev): ?>
    <div class="info-box" style="display:block;border-left-color:#f39c12;">
        <p><strong>Modo desarrollo:</strong> el correo no está configurado, por eso el enlace se muestra acá. Cuando actives el envío en <code>config_mail.php</code> esto desaparece.</p>
        <p style="word-break:break-all;"><a href="<?= esc($enlaceDev) ?>"><?= esc($enlaceDev) ?></a></p>
    </div>
    <?php endif; ?>
    <div class="form-action">
        <button class="btn-submit" onclick="window.location.href='<?= esc($volverHref) ?>'"><?= esc($volverTexto) ?></button>
    </div>
</div>
</body>
</html>
    <?php
}
?>

