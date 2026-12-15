<?php
include("conexion.php");
require_once __DIR__ . "/mailer.php";

$mail = trim($_GET['mail'] ?? '');
$enlaceDev = null;

if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
    // Solo cuentas sin confirmar y, como mucho, un reenvío por hora
    $stmt = $conn->prepare("SELECT id_usuario, nombre FROM usuarios
                            WHERE mail = ? AND mail_verificado = 0 AND estado = 'Activo'
                              AND (token_verificacion_expira IS NULL OR token_verificacion_expira < DATE_ADD(NOW(), INTERVAL 47 HOUR))");
    $stmt->bind_param("s", $mail);
    $stmt->execute();
    if ($u = $stmt->get_result()->fetch_assoc()) {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $up = $conn->prepare("UPDATE usuarios SET token_verificacion = ?, token_verificacion_expira = DATE_ADD(NOW(), INTERVAL 48 HOUR) WHERE id_usuario = ?");
        $up->bind_param("si", $hash, $u['id_usuario']);
        $up->execute();

        $enlace = urlBase() . "/confirmar_mail.php?token=" . $token;
        $envio = mailConfirmacion($mail, $u['nombre'], $enlace);
        if (!$envio['enviado'] && !empty(configMail()['mostrar_enlace_si_no_hay_smtp']) && empty(configMail()['smtp_activo'])) {
            $enlaceDev = $enlace;
        }
    }
}

if ($enlaceDev) {
    paginaAviso('Confirmación de cuenta', 'Generamos un nuevo enlace de confirmación.', $enlaceDev);
} else {
    header("Location: index.html?msg=reenviado");
}
exit;
?>

