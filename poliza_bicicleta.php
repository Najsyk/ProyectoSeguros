<?php
include("admin_helper.php");
require_once __DIR__ . "/coberturas_helper.php";
requerirRol(['Cliente', 'Empleado']);
$prefill = prefillConsulta('Bicicleta');   // datos de la consulta si el cliente toca «Editar datos»
if (!$prefill && isset($_GET['marca'], $_GET['id_modelo'])) {   // o los datos elegidos en «Consultar vehículo»
    $prefill = ['marca' => (string)$_GET['marca'], 'id_modelo' => (string)(int)$_GET['id_modelo'], 'anio' => (string)(int)($_GET['anio'] ?? 0)];
    if (in_array($_GET['uso'] ?? '', ['particular', 'comercial'], true)) $prefill['uso'] = $_GET['uso'];
    if (in_array($_GET['cobertura'] ?? '', ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'], true)) $prefill['cobertura'] = $_GET['cobertura'];
}
$archivosPrevios = $prefill ? ($_SESSION['consulta']['d']['archivos'] ?? []) : [];
// Si la póliza la carga un empleado a nombre de un cliente, primero hay que autenticar al cliente (código enviado a su correo)
if (($_SESSION['rol'] ?? '') === 'Empleado' && preg_match('/^[0-9]{7,8}$/', $_GET['dni'] ?? '')) requerirAutenticacionCliente((int)$_GET['dni']);
$marcas = listaMarcas($conn, 'Bicicleta');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PÓLIZA BICICLETA</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="usuario_sin_poliza.php" class="btn-volver"
            style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">
            PÓLIZA PARA BICICLETA</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="mis_polizas.php">Mis pólizas</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Contenedor centrado -->
    <div class="container alta-cliente-container" style="max-width: 500px !important; margin-top: 40px;">
        <form id="bici-form" data-tipo="Bicicleta" action="guardar_poliza_bici.php" method="POST" enctype="multipart/form-data" novalidate>
            <div style="display: flex; flex-direction: column; gap: 15px;">

                <?php $b = $prefill ?: []; include __DIR__ . '/bici_campos.php'; ?>

                <?php renderCoberturasInfo($conn, 'Bicicleta'); ?>

                <?php if (($_SESSION['rol'] ?? '') === 'Empleado'): ?>
                <!-- El cliente elige la forma de pago en el resumen de la consulta, viendo la prima mensual y la anual -->
                <div class="form-group">
                    <label>FORMA DE PAGO</label>
                    <select name="frecuencia_pago" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <option value="Mensual">MENSUAL</option>
                        <option value="Anual">ANUAL</option>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-action">
                    <button type="submit" class="btn-submit"><?= ($_SESSION['rol'] ?? '') === 'Empleado' ? 'ENVIAR' : 'CONSULTAR PÓLIZA' ?></button>
                    <button type="reset" class="btn-cancel">CANCELAR</button>
                </div>
            </div>
        </form>
    </div>

    <div class="social-links">
        <a class="social-link" href="<?= $_SESSION['rol'] === 'Empleado' ? 'chat_empleado.php' : 'chat_cliente.php' ?>" title="Chat" aria-label="Chat con un asesor"><img src="img/chat.svg" alt="Chat"></a>
        <button class="social-link"><img src="img/whatsapp.svg" alt="WhatsApp"></button>
        <button class="social-link"><img src="img/instagram.svg" alt="Instagram"></button>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        const formBici = document.getElementById('bici-form');

        menuBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle('active');
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('.header-top')) {
                dropdownMenu.classList.remove('active');
            }
        });

        // Validación adicional para campo VALOR ACTUAL (solo números)
        const valorInput = document.querySelector('input[name="valor"]');
        valorInput.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9.]/g, '');
        });

        // Simulación de envío exitoso
        formBici.addEventListener('submit', function (event) {
            if (!formBici.checkValidity()) {
                event.preventDefault();
                formBici.reportValidity();
            }
        });

        // Alta hecha por un empleado: llega con ?dni=XXXXXXXX desde alta_poliza.php
        (function () {
            const dniCliente = new URLSearchParams(location.search).get('dni');
            if (!dniCliente) return;
            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.name = 'dni_cliente';
            oculto.value = dniCliente;
            document.querySelector('form').appendChild(oculto);
            document.querySelector('.btn-volver').href = 'alta_poliza.php?dni=' + encodeURIComponent(dniCliente);
        })();
    </script>
<script src="subida.js"></script>
<script src="cotizador.js"></script>
<?php if ($prefill): ?><script>window.PREFILL = <?= json_encode($prefill, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script><?php endif; ?>
<script src="mayusculas.js"></script>
<script src="prefill.js"></script>
<script src="bicicleta_ayuda.js"></script>
</body>

</html>
