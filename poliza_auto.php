<?php
include("admin_helper.php");
require_once __DIR__ . "/coberturas_helper.php";
requerirRol(['Cliente', 'Empleado']);
$prefill = prefillConsulta('Auto');   // datos de la consulta si el cliente toca «Editar datos»
if (!$prefill) $prefill = prefillDesdeGet(['marca', 'modelo', 'anio', 'uso', 'combustible', 'cobertura']);   // cotización hecha por el empleado
// Si la póliza la carga un empleado a nombre de un cliente, primero hay que autenticar al cliente (código enviado a su correo)
if (($_SESSION['rol'] ?? '') === 'Empleado' && preg_match('/^[0-9]{7,8}$/', $_GET['dni'] ?? '')) requerirAutenticacionCliente((int)$_GET['dni']);
$marcas = listaMarcas($conn, 'Auto');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PÓLIZA AUTO</title>
    <link rel="stylesheet" href="styles.css">
</head>

<body>
    <div class="header-top" style="justify-content: flex-start;">
        <a href="usuario_sin_poliza.php" class="btn-volver"
            style="height: 30px; width:100px; display: flex; align-items: center; justify-content: center; text-decoration: none; position: static; margin-right: auto;">VOLVER</a>
        <h1 class="page-title" style="margin: 0 auto; position: absolute; left: 50%; transform: translateX(-50%);">
            PÓLIZA PARA AUTO</h1>
        <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true">☰</button>
        <div class="dropdown-menu" id="dropdown-menu">
            <a href="mis_polizas.php">Mis pólizas</a>
            <a href="mi_perfil.php">Mi Perfil</a>
            <a href="logout.php">Cerrar Sesión</a>
        </div>
    </div>

    <!-- Contenedor centrado -->
    <div class="container alta-cliente-container" style="max-width: 500px !important; margin-top: 40px;">
        <form id="auto-form" data-tipo="Auto" action="guardar_poliza_auto.php" method="POST" novalidate>
            <div style="display: flex; flex-direction: column; gap: 15px;">

                <div class="form-group">
                    <label>DOMINIO</label>
                    <input type="text" name="dominio" placeholder="Ej: AB123CD (sin espacios)" required>
                </div>

                <div class="form-group">
                    <label>AÑO DE FABRICACIÓN</label>
                    <input type="number" name="anio" min="1980" max="<?= (int)date('Y') + 1 ?>" required>
                </div>

                <?php if (($_SESSION['rol'] ?? '') === 'Empleado'): ?>
                <!-- Chasis y motor: los carga el empleado en el alta. El cliente los informa recién al contratar (paso 2), después de ver la cotización -->
                <div class="form-group">
                    <label>N° CHASIS (hasta 17 caracteres)</label>
                    <input type="text" name="chasis" maxlength="17" data-mayus data-max="17" placeholder="Ingrese el número de chasis" autocomplete="off" required>
                </div>

                <div class="form-group">
                    <label>N° MOTOR (hasta 17 caracteres)</label>
                    <input type="text" name="motor" maxlength="17" data-mayus data-max="17" placeholder="Ingrese el número de motor" autocomplete="off" required>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>USO</label>
                    <select name="uso" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <option value="particular">PARTICULAR</option>
                        <option value="laboral">LABORAL</option>
                        <option value="plataformas-digitales">PLATAFORMAS DIGITALES</option>
                        <option value="servicio-publico">SERVICIO PÚBLICO</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>MARCA</label>
                    <select name="marca" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <?php foreach ($marcas as $m): ?><option value="<?= h($m) ?>"><?= h($m) ?></option><?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>MODELO</label>
                    <select name="modelo" id="modelo" required>
                        <option value="" disabled selected>Seleccione primero la marca</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>TIPO DE COMBUSTIBLE</label>
                    <select name="combustible" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <option value="nafta">NAFTA</option>
                        <option value="gasoil">GASOIL</option>
                        <option value="gnc">GNC</option>
                        <option value="otros">OTROS</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>COBERTURA</label>
                    <select name="cobertura" required>
                        <option value="" selected disabled>Seleccionar</option>
                        <option value="Responsabilidad civil">RESPONSABILIDAD CIVIL</option>
                        <option value="Terceros completo">TERCEROS COMPLETO</option>
                        <option value="Todo riesgo">TODO RIESGO</option>
                    </select>
                </div>

                <?php renderCoberturasInfo($conn, 'Auto'); ?>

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

    <script>
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        const form = document.getElementById('auto-form');

        menuBtn.addEventListener('click', function (event) {
            event.stopPropagation();
            dropdownMenu.classList.toggle('active');
        });

        document.addEventListener('click', function (event) {
            if (!event.target.closest('.header-top')) {
                dropdownMenu.classList.remove('active');
            }
        });

        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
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
    <script>
        // El modelo se elige de la lista de la marca; el valor lo calcula el sistema
        (function () {
            var marca = document.querySelector('select[name="marca"]');
            var modelo = document.getElementById('modelo');
            marca.addEventListener('change', function () {
                modelo.innerHTML = '';
                var o = document.createElement('option'); o.value = ''; o.textContent = 'Cargando...'; o.disabled = true; o.selected = true; modelo.appendChild(o);
                fetch('modelos.php?tipo=Auto&marca=' + encodeURIComponent(marca.value)).then(function (r) { return r.json(); }).then(function (lista) {
                    modelo.innerHTML = '';
                    var p = document.createElement('option'); p.value = ''; p.textContent = lista.length ? 'Seleccionar' : 'Sin modelos cargados para esta marca'; p.disabled = true; p.selected = true; modelo.appendChild(p);
                    lista.forEach(function (m) { var op = document.createElement('option'); op.value = m; op.textContent = m; modelo.appendChild(op); });
                    modelo.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        })();
    </script>
<script src="cotizador.js"></script>
    <?php if ($prefill): ?><script>window.PREFILL = <?= json_encode($prefill, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script><?php endif; ?>
    <script src="mayusculas.js"></script>
    <script src="prefill.js"></script>
    <script src="vehiculo_ayuda.js"></script>
    <script src="dominio.js"></script>
    <script src="duplicados.js"></script>
</body>

</html>
