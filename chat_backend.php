<?php
// API del chat entre clientes y empleados. El administrador no participa.
include("admin_helper.php");
header("Content-Type: application/json; charset=utf-8");
requerirRol(['Cliente', 'Empleado'], true);

$esEmpleado = ($_SESSION['rol'] === 'Empleado');
$idUsuario  = (int)$_SESSION['id_usuario'];
$miNombre   = trim($_SESSION['nombre'] . ' ' . $_SESSION['apellido']);
$accion     = $_POST['accion'] ?? $_GET['accion'] ?? '';

function responder($data, int $codigo = 200): void {
    http_response_code($codigo);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function textoLimpio(string $valor, int $maxLen = 2000): string {
    return mb_substr(trim(strip_tags($valor)), 0, $maxLen);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    responder(["error" => "Solicitud inválida."], 403);
}

// Un cliente solo accede a sus propias conversaciones; un empleado, a todas
function chatAccesible(mysqli $conn, int $chatId, bool $esEmpleado, int $idUsuario): ?array {
    if ($chatId <= 0) return null;
    $sql = "SELECT id, id_usuario, estado, cliente_nombre FROM chats WHERE id = ?" . ($esEmpleado ? "" : " AND id_usuario = ?");
    $st = $conn->prepare($sql);
    if ($esEmpleado) $st->bind_param("i", $chatId); else $st->bind_param("ii", $chatId, $idUsuario);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: null;
}

function mensajeSistema(mysqli $conn, int $chatId, string $texto): void {
    $st = $conn->prepare("INSERT INTO mensajes (chat_id, autor, autor_nombre, mensaje, leido_por_empleado, leido_por_cliente) VALUES (?, 'empleado', 'Sistema', ?, 0, 1)");
    $st->bind_param("is", $chatId, $texto);
    $st->execute();
}

switch ($accion) {

    // Última conversación del cliente (para retomarla al abrir la pantalla)
    case 'estado': {
        if ($esEmpleado) responder(["error" => "Solo para clientes."], 403);
        $st = $conn->prepare("SELECT id, estado FROM chats WHERE id_usuario = ? ORDER BY id DESC LIMIT 1");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        responder(["chat" => $st->get_result()->fetch_assoc() ?: null]);
    }

    case 'iniciar': {
        if ($esEmpleado) responder(["error" => "Solo los clientes inician una conversación."], 403);

        $st = $conn->prepare("SELECT id FROM chats WHERE id_usuario = ? AND estado = 'abierto' ORDER BY id DESC LIMIT 1");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        if ($abierto = $st->get_result()->fetch_assoc()) responder(["chat_id" => (int)$abierto['id']]);

        $st = $conn->prepare("SELECT COUNT(*) AS n FROM polizas p JOIN clientes c ON c.id_cliente = p.id_cliente WHERE c.id_usuario = ? AND p.estado = 'Activa'");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        $tipo = ((int)$st->get_result()->fetch_assoc()['n'] > 0) ? 'con_poliza' : 'sin_poliza';

        $st = $conn->prepare("SELECT mail FROM usuarios WHERE id_usuario = ?");
        $st->bind_param("i", $idUsuario);
        $st->execute();
        $mail = $st->get_result()->fetch_assoc()['mail'] ?? '';

        $st = $conn->prepare("INSERT INTO chats (id_usuario, cliente_nombre, cliente_email, tipo_cliente) VALUES (?, ?, ?, ?)");
        $st->bind_param("isss", $idUsuario, $miNombre, $mail, $tipo);
        $st->execute();
        $nuevoId = (int)$conn->insert_id;

        mensajeSistema($conn, $nuevoId, $tipo === 'con_poliza'
            ? "Cliente con póliza activa inició la conversación."
            : "Cliente sin póliza (consulta) inició la conversación.");
        responder(["chat_id" => $nuevoId]);
    }

    case 'enviar': {
        $chatId  = (int)($_POST['chat_id'] ?? 0);
        $mensaje = textoLimpio($_POST['mensaje'] ?? '');
        $chat = chatAccesible($conn, $chatId, $esEmpleado, $idUsuario);
        if (!$chat) responder(["error" => "Conversación no encontrada."], 404);
        if ($mensaje === '') responder(["error" => "Escribí un mensaje."], 400);
        if ($chat['estado'] !== 'abierto') responder(["error" => "La conversación está cerrada."], 409);

        $autor = $esEmpleado ? 'empleado' : 'cliente';
        $leidoEmp = $esEmpleado ? 1 : 0;
        $leidoCli = $esEmpleado ? 0 : 1;
        $st = $conn->prepare("INSERT INTO mensajes (chat_id, autor, autor_nombre, mensaje, leido_por_empleado, leido_por_cliente) VALUES (?, ?, ?, ?, ?, ?)");
        $st->bind_param("isssii", $chatId, $autor, $miNombre, $mensaje, $leidoEmp, $leidoCli);
        $st->execute();
        $idMsg = (int)$conn->insert_id;

        if ($esEmpleado) {
            $st = $conn->prepare("UPDATE chats SET empleado_nombre = ?, actualizado_en = NOW() WHERE id = ?");
            $st->bind_param("si", $miNombre, $chatId);
        } else {
            $st = $conn->prepare("UPDATE chats SET actualizado_en = NOW() WHERE id = ?");
            $st->bind_param("i", $chatId);
        }
        $st->execute();
        responder(["ok" => true, "mensaje_id" => $idMsg]);
    }

    case 'mensajes': {
        $chatId  = (int)($_GET['chat_id'] ?? 0);
        $desdeId = (int)($_GET['desde_id'] ?? 0);
        $chat = chatAccesible($conn, $chatId, $esEmpleado, $idUsuario);
        if (!$chat) responder(["error" => "Conversación no encontrada."], 404);

        $st = $conn->prepare("SELECT id, autor, autor_nombre, mensaje, creado_en FROM mensajes WHERE chat_id = ? AND id > ? ORDER BY id ASC");
        $st->bind_param("ii", $chatId, $desdeId);
        $st->execute();
        $mensajes = $st->get_result()->fetch_all(MYSQLI_ASSOC);

        $leer = $esEmpleado
            ? "UPDATE mensajes SET leido_por_empleado = 1 WHERE chat_id = ? AND autor = 'cliente'"
            : "UPDATE mensajes SET leido_por_cliente = 1 WHERE chat_id = ? AND autor = 'empleado'";
        $st = $conn->prepare($leer);
        $st->bind_param("i", $chatId);
        $st->execute();

        responder(["mensajes" => $mensajes, "estado" => $chat['estado']]);
    }

    case 'listar_chats': {
        if (!$esEmpleado) responder(["error" => "Solo para empleados."], 403);
        $res = $conn->query("SELECT c.id, c.id_usuario AS dni, c.cliente_nombre, c.tipo_cliente, c.estado, c.empleado_nombre, c.actualizado_en,
                                    (SELECT m.mensaje FROM mensajes m WHERE m.chat_id = c.id ORDER BY m.id DESC LIMIT 1) AS ultimo_mensaje,
                                    (SELECT COUNT(*) FROM mensajes m WHERE m.chat_id = c.id AND m.autor = 'cliente' AND m.leido_por_empleado = 0) AS no_leidos
                             FROM chats c
                             ORDER BY (c.estado = 'abierto') DESC, c.actualizado_en DESC
                             LIMIT 100");
        responder(["chats" => $res->fetch_all(MYSQLI_ASSOC)]);
    }

    case 'cerrar': {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        $chat = chatAccesible($conn, $chatId, $esEmpleado, $idUsuario);
        if (!$chat) responder(["error" => "Conversación no encontrada."], 404);
        if ($chat['estado'] === 'abierto') {
            $st = $conn->prepare("UPDATE chats SET estado = 'cerrado' WHERE id = ?");
            $st->bind_param("i", $chatId);
            $st->execute();
            mensajeSistema($conn, $chatId, 'La conversación fue cerrada.');
        }
        responder(["ok" => true]);
    }

    default:
        responder(["error" => "Acción no reconocida."], 400);
}
