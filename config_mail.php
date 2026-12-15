<?php
// Configuración del envío de correos. NO compartas este archivo: tiene tu contraseña de aplicación.
//
// Para Gmail:
//   1) Activá la verificación en 2 pasos en tu cuenta de Google.
//   2) Creá una "contraseña de aplicación" (myaccount.google.com/apppasswords): son 16 letras.
//   3) Completá 'usuario', 'remitente' y 'clave' y poné 'smtp_activo' => true.
return [
    'smtp_activo'      => 'true',                  // false = no envía: guarda los mails en logs/mail.log
    'host'             => 'smtp.gmail.com',
    'puerto'           => 587,                    // 587 (STARTTLS) o 465 (SSL)
    'usuario'          => 'agustin98alvarez@gmail.com',
    'clave'            => 'gwhj krlq vtxx eezs',
    'remitente'        => 'tu_cuenta@gmail.com',
    'nombre_remitente' => 'Seguros',

    // En XAMPP/Windows suele faltar el certificado raíz y la conexión falla con "certificate verify failed".
    // Dejalo en false para pruebas locales; en un servidor real ponelo en true.
    'verificar_certificado' => false,

    // Dirección pública del sitio para los enlaces de los mails (sin barra final).
    // Vacío = se toma de la dirección con la que abriste la página (ej: http://localhost/proyecto_seguros).
    // Si vas a abrir el mail desde otro dispositivo, poné acá la IP de tu PC, ej: http://192.168.0.15/proyecto_seguros
    'url_base'         => '',

    // Mientras 'smtp_activo' sea false, muestra en pantalla el enlace que iría en el mail (solo para desarrollo).
    'mostrar_enlace_si_no_hay_smtp' => true,
];
