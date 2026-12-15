<?php
// Configuración de Mercado Pago (Checkout Pro). NO compartas este archivo: tiene tu Access Token.
//
// Mientras desarrollás usá las credenciales de PRUEBA de tu cuenta de Mercado Pago Developers
// (con ellas no se cobra dinero real) y las tarjetas de prueba que da Mercado Pago.
return [
    'access_token' => 'APP_USR-154352687471516-100915-f1ca21ce58797def891bc58be6b43b10-3753440072',

    // En XAMPP/Windows suele faltar el certificado raíz y la conexión falla con "SSL certificate problem".
    // Dejalo en false para pruebas locales; en un servidor real ponelo en true.
    'verificar_ssl' => false,

    // Dirección del sitio para volver desde Mercado Pago (sin barra final). Vacío = se toma de la dirección actual.
    'url_base' => 'https://linguini-rosy-egging.ngrok-free.dev/proyecto-seguros',

    // Solo si el sitio es público (https): Mercado Pago avisa los pagos a esta dirección (mp_webhook.php).
    // En localhost dejalo vacío: el pago se confirma igual cuando el cliente vuelve al sitio.
    'notification_url' => 'https://linguini-rosy-egging.ngrok-free.dev/mp_webhook.php',
];
