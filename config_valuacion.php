<?php
// Configuración de la consulta de vehículos (autos y motos).
// Cada valor se puede definir con una variable de entorno (recomendado para claves) o cambiando el valor por defecto de este archivo.
// En XAMPP/Apache se pueden definir con SetEnv en httpd.conf o en un .htaccess; en un servidor, en el panel o en el archivo del servicio.
//
// 1) VALOR DE REFERENCIA
//    Por defecto sale de las tablas del sistema: valor 0 km de cada modelo (que carga el administrador en "Valores de vehículos")
//    x depreciación por año de antigüedad. No depende de ninguna API externa.
//    Si contratás un proveedor de precios (por ejemplo una guía de precios de autos usados), podés activarlo acá. El sistema le hace un GET a
//    VALUACION_API_URL con ?tipo=Auto&marca=Toyota&modelo=Corolla&anio=2020 y espera un JSON con el valor en pesos: {"valor": 15000000}.
//    Si el proveedor tiene otro formato, hay que adaptar valorDesdeApiDetalle() en valuacion.php. Si no responde, se usa el catálogo del sistema.
//
// 2) CARACTERÍSTICAS DEL VEHÍCULO (marcas/modelos por año y decodificación del chasis/VIN)
//    API pública NHTSA vPIC (https://vpic.nhtsa.dot.gov/api): gratuita y sin clave. Cubre autos y motos del mercado de EE.UU./Canadá,
//    por lo que muchos modelos vendidos solo en Argentina pueden no aparecer. NO informa precios.

if (!function_exists('envConfig')) {
    function envConfig(string $clave, $porDefecto) {
        $v = getenv($clave);
        if ($v === false || $v === '') return $porDefecto;
        if (is_bool($porDefecto)) return in_array(strtolower($v), ['1', 'true', 'si', 'sí', 'on', 'yes'], true);
        if (is_int($porDefecto)) return (int)$v;
        return $v;
    }
}

return [
    // --- Proveedor de precios externo (opcional) ---
    'api_activa'    => envConfig('VALUACION_API_ACTIVA', false),
    'api_nombre'    => envConfig('VALUACION_API_NOMBRE', 'Proveedor de precios externo'),
    'api_url'       => envConfig('VALUACION_API_URL', ''),
    'api_token'     => envConfig('VALUACION_API_TOKEN', ''),      // se envía como "Authorization: Bearer ..."
    'timeout'       => envConfig('VALUACION_TIMEOUT', 8),         // segundos
    // En XAMPP para Windows, si curl no encuentra los certificados, configurá curl.cainfo en php.ini (mejor opción) o poné VALUACION_VERIFICAR_SSL=0 solo para pruebas.
    'verificar_ssl' => envConfig('VALUACION_VERIFICAR_SSL', true),

    // --- NHTSA vPIC: características de autos y motos ---
    'nhtsa_activa'  => envConfig('VEHICULOS_NHTSA_ACTIVA', true),
    'nhtsa_url'     => envConfig('VEHICULOS_NHTSA_URL', 'https://vpic.nhtsa.dot.gov/api/vehicles'),
    'cache_dias'    => envConfig('VEHICULOS_CACHE_DIAS', 30),     // las respuestas se guardan en la base para no repetir consultas
    'limite_consultas' => envConfig('VEHICULOS_LIMITE_CONSULTAS', 20),   // consultas externas por usuario cada 10 minutos
];
