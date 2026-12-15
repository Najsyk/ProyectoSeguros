<?php
// Validación de la sesión contra la base de datos.
// La sesión guarda el rol con el que se inició sesión, pero lo que vale es lo que dice la base en cada pedido:
//  * si la cuenta se dio de baja (estado distinto de Activo), la sesión se cierra en el acto: ya no se puede seguir actuando con ese rol;
//  * si el rol de la cuenta cambió, los permisos siguen al rol actual de la base.
function validarSesionActual(mysqli $conn): bool {
    if (empty($_SESSION['id_usuario'])) return false;
    $st = $conn->prepare("SELECT estado, rol FROM usuarios WHERE id_usuario = ?");
    $st->bind_param("i", $_SESSION['id_usuario']);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u || $u['estado'] !== 'Activo') {
        $_SESSION = [];                       // cuenta dada de baja o inexistente
        return false;
    }
    if (($_SESSION['rol'] ?? '') !== $u['rol']) $_SESSION['rol'] = $u['rol'];
    return true;
}

// Texto en mayúsculas: marca y modelo ingresados a mano se guardan y se muestran siempre así
if (!function_exists('mayus')) {
    function mayus($s): string {
        return mb_strtoupper(trim((string)$s), 'UTF-8');
    }
}
?>
