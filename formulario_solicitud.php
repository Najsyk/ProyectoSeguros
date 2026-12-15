<?php
// Formulario de solicitud del cliente. Al enviarlo se guarda en `solicitudes` y le llega al empleado como notificación en su panel.
include("admin_helper.php");
requerirRol(['Cliente']);

$tipos = ['Auto', 'Moto', 'Bicicleta', 'Bienes personales', 'Otro'];
$medios = ['Chat', 'Mail', 'Llamada', 'WhatsApp'];
$enviado = false;
$error = '';
$tipo = ''; $medio = 'Mail'; $texto = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $tipo  = $_POST['tipo_seguro'] ?? '';
    $medio = $_POST['medio_contacto'] ?? '';
    $texto = trim($_POST['mensaje'] ?? '');
    if (!in_array($tipo, $tipos, true)) $error = "Elegí sobre qué seguro querés consultar.";
    elseif (!in_array($medio, $medios, true)) $error = "Elegí cómo preferís que te contactemos.";
    elseif (mb_strlen($texto) < 10) $error = "Contanos un poco más de lo que necesitás (mínimo 10 caracteres).";
    elseif (mb_strlen($texto) > 1000) $error = "El mensaje puede tener hasta 1000 caracteres.";
    else {
        // Evita duplicados por doble clic: máximo una solicitud nueva por minuto
        $q = $conn->prepare("SELECT COUNT(*) FROM solicitudes WHERE id_usuario = ? AND fecha > DATE_SUB(NOW(), INTERVAL 1 MINUTE)");
        $q->bind_param("i", $_SESSION['id_usuario']);
        $q->execute();
        if ((int)$q->get_result()->fetch_row()[0] > 0) {
            $error = "Ya enviaste una solicitud hace instantes. Esperá un minuto para enviar otra.";
        } else {
            $st = $conn->prepare("INSERT INTO solicitudes (id_usuario, tipo_seguro, medio_contacto, mensaje) VALUES (?, ?, ?, ?)");
            $st->bind_param("isss", $_SESSION['id_usuario'], $tipo, $medio, $texto);
            $st->execute();
            auditarAdmin($conn, 'SOLICITUD_CLIENTE', "Solicitud de consulta sobre $tipo");
            $enviado = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Formulario de solicitud</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="header-top" style="justify-content: flex-start;">
    <a href="usuario_sin_poliza.php" class="btn-volver" style="height:30px;width:100px;display:flex;align-items:center;justify-content:center;text-decoration:none;position:static;margin-right:auto;">VOLVER</a>
    <h1 class="page-title" style="margin:0 auto;position:absolute;left:50%;transform:translateX(-50%);">CONSULTAS</h1>
    <button type="button" class="menu-hamburguesa" id="menu-btn" aria-label="Menú" aria-haspopup="true" style="margin: 0 0 0 auto;">☰</button>
    <div class="dropdown-menu" id="dropdown-menu">
        <a href="inicio.php">Inicio</a>
        <a href="mi_perfil.php">Mi Perfil</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<div class="container alta-cliente-container" style="max-width:500px !important; margin-top:40px;">
<?php if ($enviado): ?>
    <div class="aviso-ok">Recibimos tu solicitud. Un empleado la va a revisar y se va a comunicar con vos.</div>
    <div class="form-action"><button type="button" class="btn-submit" onclick="window.location.href='inicio.php'">VOLVER AL INICIO</button></div>
<?php else: ?>
    <?php if ($error): ?><div class="aviso-error"><?= h($error) ?></div><?php endif; ?>
    <form method="POST" action="formulario_solicitud.php" class="form-cliente">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <div class="form-group">
            <label>¿SOBRE QUÉ SEGURO QUERÉS CONSULTAR?</label>
            <select name="tipo_seguro" required>
                <option value="" disabled <?= $tipo === '' ? 'selected' : '' ?>>Seleccionar</option>
                <?php foreach ($tipos as $t): ?><option value="<?= h($t) ?>" <?= $tipo === $t ? 'selected' : '' ?>><?= h(mb_strtoupper($t)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>¿CÓMO PREFERÍS QUE TE CONTACTEMOS?</label>
            <select name="medio_contacto" required>
                <?php foreach ($medios as $m): ?><option value="<?= h($m) ?>" <?= $medio === $m ? 'selected' : '' ?>><?= h(mb_strtoupper($m)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>CONTANOS QUÉ NECESITÁS</label>
            <textarea name="mensaje" rows="5" maxlength="1000" required style="width:100%;box-sizing:border-box;border-radius:10px;border:none;padding:10px;font-family:inherit;"><?= h($texto) ?></textarea>
        </div>
        <button type="submit" class="btn-submit">ENVIAR SOLICITUD</button>
    </form>
<?php endif; ?>
</div>

<script>
    const menuBtn = document.getElementById('menu-btn');
    const dropdownMenu = document.getElementById('dropdown-menu');
    menuBtn.addEventListener('click', function (e) { e.stopPropagation(); dropdownMenu.classList.toggle('active'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.header-top')) dropdownMenu.classList.remove('active'); });
</script>
</body>
</html>
