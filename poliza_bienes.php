<?php
include("admin_helper.php");
require_once __DIR__ . "/coberturas_helper.php";
requerirRol(['Cliente', 'Empleado']);
$prefill = prefillConsulta('Bienes personales');   // datos de la consulta si el cliente toca «Editar datos»
if (!$prefill) $prefill = prefillDesdeGet(['id_categoria', 'id_tipo_bien', 'marca', 'marca_otra', 'id_modelo', 'modelo', 'suma_asegurada', 'cobertura']);   // cotización hecha por el empleado
$esEmpleado = ($_SESSION['rol'] ?? '') === 'Empleado';
// Si la póliza la carga un empleado a nombre de un cliente, primero hay que autenticar al cliente (código enviado a su correo)
if ($esEmpleado && preg_match('/^[0-9]{7,8}$/', $_GET['dni'] ?? '')) requerirAutenticacionCliente((int)$_GET['dni']);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PÓLIZA BIENES PERSONALES</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="usuario_sin_poliza.php" class="btn-volver"
            style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">
            PÓLIZA BIENES PERSONALES</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="mis_polizas.php">Mis pólizas</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Contenedor centrado -->
    <div class="container alta-cliente-container" style="max-width: 500px !important; margin-top: 40px;">
        <form id="bienes-form" data-tipo="Bienes personales" data-campo-valor="suma_asegurada" action="guardar_poliza_bienes.php" method="POST" enctype="multipart/form-data" novalidate>
            <div style="display: flex; flex-direction: column; gap: 15px;">
               
                <?php $b = $prefill ? ['id_categoria' => $prefill['id_categoria'] ?? '', 'id_tipo_bien' => $prefill['id_tipo_bien'] ?? '', 'marca' => $prefill['marca'] ?? '',
                                       'marca_otra' => $prefill['marca_otra'] ?? '', 'id_modelo' => $prefill['id_modelo'] ?? '', 'modelo' => $prefill['modelo'] ?? ''] : [];
                      include __DIR__ . '/bien_campos.php'; ?>

                <div class="form-group">
                    <label>COBERTURA</label>
                    <select name="cobertura" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <?php foreach (COBERTURAS_BIENES as $c): ?><option value="<?= h($c) ?>"><?= h(mb_strtoupper($c)) ?></option><?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>COLOR</label>
                    <input type="text" name="color" required>
                </div>

                <div class="form-group">
                    <label>SUMA ASEGURADA <br> (pesos)</label>
                    <input type="number" name="suma_asegurada" min="1" step="0.01" required>
                </div>                

                <?php renderCoberturasInfo($conn, 'Bienes personales'); ?>

                <?php if ($esEmpleado): ?>
                <!-- Serie, factura e imágenes: el empleado los carga en el alta. El cliente los informa recién al contratar, después de ver la cotización -->
                <div class="form-group">
                    <label>N° SERIE <br> (opcional, puede estar incompleto)</label>
                    <input type="text" name="serie" maxlength="100" data-mayus data-max="100" placeholder="Si no lo tenés completo, ingresá lo que figure" autocomplete="off">
                </div>

                <div class="form-group">
                    <label>FACTURA DE COMPRA - TASACIÓN</label>
                    <input type="file" name="factura" accept="image/*,.pdf" required>
                </div>

                <div class="form-group">
                    <label>IMÁGENES</label>
                    <input type="file" name="imagenes[]" accept="image/*" multiple required>
                </div>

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
                    <button type="submit" class="btn-submit"><?= $esEmpleado ? 'ENVIAR' : 'CONSULTAR PÓLIZA' ?></button>
                    <button type="reset" class="btn-cancel">CANCELAR</button>
                </div>
            </div>
        </form>
    </div>

    <div class="social-links">
        <a class="social-link" href="<?= $esEmpleado ? 'chat_empleado.php' : 'chat_cliente.php' ?>" title="Chat" aria-label="Chat con un asesor"><img src="img/chat.svg" alt="Chat"></a>
        <button class="social-link"><img src="img/whatsapp.svg" alt="WhatsApp"></button>
        <button class="social-link"><img src="img/instagram.svg" alt="Instagram"></button>
    </div>

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        const formBienes = document.getElementById('bienes-form');

        menuBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle('active');
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('.header-top')) {
                dropdownMenu.classList.remove('active');
            }
        });

        formBienes.addEventListener('submit', function (event) {
            if (!formBienes.checkValidity()) {
                event.preventDefault();
                formBienes.reportValidity();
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
<script src="bienes_ayuda.js"></script>
<script src="duplicados.js"></script>
</body>

</html>
