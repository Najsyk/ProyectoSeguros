<?php
// Conexión a la base de datos `seguros` (XAMPP: MariaDB 10.4, usuario root sin contraseña, puerto 3306).
// Si tu MySQL usa otros datos, cambiá los valores de abajo o definí las variables de entorno DB_HOST, DB_USER, DB_PASS, DB_NAME y DB_PORT.
$host   = getenv('DB_HOST') ?: "127.0.0.1";
$user   = getenv('DB_USER') ?: "root";
$pass   = getenv('DB_PASS') !== false ? getenv('DB_PASS') : "";
$db     = getenv('DB_NAME') ?: "seguros";
$puerto = (int)(getenv('DB_PORT') ?: 3306);

try {
    $conn = new mysqli($host, $user, $pass, $db, $puerto);
} catch (mysqli_sql_exception $e) {
    http_response_code(503);
    die("<div style='font-family:Arial;max-width:560px;margin:60px auto;padding:20px;border-radius:12px;background:#ffe0e0;color:#a11;'>"
      . "<h3 style='margin-top:0'>No se pudo conectar con la base de datos</h3>"
      . "<p>Abrí el <strong>XAMPP Control Panel</strong> y verificá que <strong>MySQL</strong> esté iniciado (en verde) y que la base <strong>" . htmlspecialchars($db) . "</strong> esté creada e importada (carpeta sql/).</p>"
      . "<p style='font-size:12px'>Detalle técnico: " . htmlspecialchars($e->getMessage()) . "</p></div>");
}
$conn->set_charset("utf8mb4");
?>
