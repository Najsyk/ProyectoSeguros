<?php
// Datos personales por rol, validaciones y cambios de cuenta (nombre, apellido, correo y DNI).
// El id de cada usuario es su DNI. Los ids menores a ID_DNI_MIN son anteriores a ese criterio (sin DNI cargado).
// Requiere $conn (conexion.php).

const ID_DNI_MIN = 1000000;

// Datos propios de cada rol, además de nombre, apellido, correo y DNI.
// clave => [etiqueta, tabla, tipo de input, edición, requerido]   edición: 'siempre' | 'nunca'
function definicionCampos(string $rol): array {
    if ($rol === 'Cliente') return [
        'fecha_nacimiento' => ['FECHA DE NACIMIENTO', 'clientes', 'date', 'siempre', true],
        'nacionalidad'     => ['NACIONALIDAD', 'clientes', 'select', 'siempre', true],
        'localidad'        => ['LOCALIDAD', 'clientes', 'text', 'siempre', true],
        'direccion'        => ['DIRECCIÓN', 'clientes', 'text', 'siempre', true],
        'celular'          => ['CELULAR', 'clientes', 'text', 'siempre', true],
    ];
    if ($rol === 'Empleado') return [
        'fecha_nacimiento' => ['FECHA DE NACIMIENTO', 'empleados', 'date', 'siempre', true],
        'celular'          => ['CELULAR', 'empleados', 'text', 'siempre', true],
        'nacionalidad'     => ['NACIONALIDAD', 'empleados', 'select', 'siempre', true],
        'legajo'           => ['LEGAJO', 'empleados', 'text', 'nunca', false],
    ];
    return [   // El administrador: nombre, apellido, correo, DNI y nacionalidad
        'nacionalidad'     => ['NACIONALIDAD', 'administradores', 'select', 'siempre', true],
    ];
}

function listaLocalidades(mysqli $conn): array {
    $r = $conn->query("SELECT DISTINCT nombre FROM zonas_localidades ORDER BY nombre");
    return array_column($r->fetch_all(MYSQLI_ASSOC), 'nombre');
}

function listaNacionalidades(mysqli $conn): array {
    $r = $conn->query("SELECT nombre FROM nacionalidades ORDER BY (nombre = 'Otra'), nombre");
    return array_column($r->fetch_all(MYSQLI_ASSOC), 'nombre');
}

function cargarPerfil(mysqli $conn, int $idUsuario): array {
    $st = $conn->prepare("SELECT id_usuario, nombre, apellido, mail, rol, estado, ultimo_acceso, mail_verificado FROM usuarios WHERE id_usuario = ?");
    $st->bind_param("i", $idUsuario);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    if (!$u) return ['usuario' => null, 'extra' => [], 'existeFila' => false];

    $st = null;
    if ($u['rol'] === 'Cliente') {
        $st = $conn->prepare("SELECT fecha_nacimiento, nacionalidad, localidad, direccion, celular FROM clientes WHERE id_usuario = ?");
    } elseif ($u['rol'] === 'Empleado') {
        $st = $conn->prepare("SELECT legajo, fecha_nacimiento, celular, nacionalidad FROM empleados WHERE id_usuario = ?");
    } else {
        $st = $conn->prepare("SELECT nacionalidad FROM administradores WHERE id_usuario = ?");
    }
    $extra = null;
    if ($st) {
        $st->bind_param("i", $idUsuario);
        $st->execute();
        $extra = $st->get_result()->fetch_assoc();
    }
    return ['usuario' => $u, 'extra' => $extra ?: [], 'existeFila' => (bool)$extra];
}

// DNI del usuario (su id) o '' si todavía no tiene uno válido
function dniDe(int $idUsuario): string {
    return ($idUsuario >= ID_DNI_MIN && $idUsuario <= 99999999) ? (string)$idUsuario : '';
}

// Devuelve clave => etiqueta de los datos obligatorios que todavía no están cargados (o no son válidos)
function camposFaltantes(string $rol, array $extra, int $idUsuario = 0, ?array $nacionalidades = null, ?array $localidades = null): array {
    $faltan = [];
    if ($idUsuario > 0 && dniDe($idUsuario) === '') $faltan['dni'] = 'DNI';
    foreach (definicionCampos($rol) as $clave => $def) {
        $valor = trim((string)($extra[$clave] ?? ''));
        if ($def[4] && $valor === '') { $faltan[$clave] = $def[0]; continue; }
        if ($clave === 'nacionalidad' && $nacionalidades !== null && $valor !== '' && !in_array($valor, $nacionalidades, true)) {
            $faltan[$clave] = $def[0];   // texto libre anterior a la lista: se pide elegir de nuevo
        }
        if ($clave === 'localidad' && $localidades !== null && $valor !== '' && !in_array($valor, $localidades, true)) {
            $faltan[$clave] = $def[0];
        }
    }
    return $faltan;
}

// Devuelve [true, valorNormalizado] o [false, mensajeDeError]
function validarCampo(mysqli $conn, string $clave, string $valor, int $idUsuario): array {
    switch ($clave) {
        case 'nombre':
        case 'apellido':
            if (!preg_match("/^[\p{L}\s'\-]+$/u", $valor) || mb_strlen($valor) > 100) {
                return [false, ($clave === 'nombre' ? 'El nombre' : 'El apellido') . " solo admite letras y espacios"];
            }
            return [true, $valor];

        case 'mail':
            if (!filter_var($valor, FILTER_VALIDATE_EMAIL) || mb_strlen($valor) > 150) return [false, "Correo electrónico inválido"];
            $st = $conn->prepare("SELECT COUNT(*) AS n FROM usuarios WHERE mail = ? AND id_usuario <> ?");
            $st->bind_param("si", $valor, $idUsuario);
            $st->execute();
            if ((int)$st->get_result()->fetch_assoc()['n'] > 0) return [false, "Ya existe una cuenta con ese correo"];
            return [true, $valor];

        case 'dni':
            if (!preg_match('/^[0-9]{7,8}$/', $valor)) return [false, "DNI inválido (7 u 8 números)"];
            $n = (int)$valor;
            $st = $conn->prepare("SELECT (SELECT COUNT(*) FROM usuarios WHERE id_usuario = ? AND id_usuario <> ?) AS u,
                                         (SELECT COUNT(*) FROM clientes WHERE dni = ? AND id_usuario <> ?) AS c,
                                         (SELECT COUNT(*) FROM empleados WHERE dni = ? AND id_usuario <> ?) AS e");
            $st->bind_param("iisisi", $n, $idUsuario, $valor, $idUsuario, $valor, $idUsuario);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            if ($r['u'] + $r['c'] + $r['e'] > 0) return [false, "Ya hay otra persona registrada con ese DNI"];
            return [true, $valor];

        case 'fecha_nacimiento':
            $d = DateTime::createFromFormat('Y-m-d', $valor);
            if (!$d || $d->format('Y-m-d') !== $valor || $d > new DateTime()) return [false, "Fecha de nacimiento inválida"];
            $edad = $d->diff(new DateTime())->y;
            if ($edad < 18) return [false, "Tenés que ser mayor de 18 años"];
            if ($edad > 110) return [false, "Fecha de nacimiento inválida"];
            return [true, $valor];

        case 'celular':
            if (!preg_match('/^[0-9]{8,15}$/', $valor)) return [false, "Celular inválido (entre 8 y 15 números)"];
            return [true, $valor];

        case 'direccion':
            if (mb_strlen($valor) > 255) return [false, "La dirección es demasiado larga"];
            return [true, $valor];

        case 'nacionalidad':
            if (!in_array($valor, listaNacionalidades($conn), true)) return [false, "Elegí una nacionalidad de la lista"];
            return [true, $valor];

        case 'localidad':
            if (mb_strlen($valor) > 100) return [false, "La localidad es demasiado larga"];
            $st = $conn->prepare("SELECT nombre FROM zonas_localidades WHERE nombre = ? LIMIT 1");
            $st->bind_param("s", $valor);
            $st->execute();
            if ($f = $st->get_result()->fetch_assoc()) return [true, $f['nombre']];   // escritura oficial
            return [false, "Elegí una localidad de la lista"];
    }
    return [false, "Ese dato no se puede modificar"];
}

// Compara lo enviado con los datos actuales de la cuenta. Devuelve [cambios, errores].
// $usuario: fila de usuarios. $post: datos enviados (nombre, apellido, mail, dni).
function validarCuenta(mysqli $conn, array $usuario, array $post): array {
    $id = (int)$usuario['id_usuario'];
    $cambios = [];
    $errores = [];
    $actuales = ['nombre' => $usuario['nombre'], 'apellido' => $usuario['apellido'], 'mail' => $usuario['mail'], 'dni' => dniDe($id)];
    $etiquetas = ['nombre' => 'El nombre', 'apellido' => 'El apellido', 'mail' => 'El correo', 'dni' => 'El DNI'];

    foreach ($actuales as $clave => $actual) {
        if (!array_key_exists($clave, $post)) continue;
        $nuevo = trim((string)$post[$clave]);
        if ($nuevo === '') {
            if ($actual !== '' || $clave !== 'dni') $errores[] = $etiquetas[$clave] . " no puede quedar vacío.";
            continue;
        }
        if ($nuevo === $actual) continue;
        [$ok, $valor] = validarCampo($conn, $clave, $nuevo, $id);
        if ($ok) $cambios[$clave] = $valor; else $errores[] = $valor;
    }
    return [$cambios, $errores];
}

// Aplica los cambios de cuenta (dentro de la transacción del que llama). Devuelve el id final del usuario.
// El DNI es el id: al cambiarlo se actualiza el id y, en cascada, todos sus datos relacionados.
// Si cambia el correo queda sin confirmar; $tokenVerificacion (hash) es el token del mail de confirmación.
function guardarCuenta(mysqli $conn, array $usuario, array $cambios, ?string $tokenVerificacion = null): int {
    $id = (int)$usuario['id_usuario'];

    if (isset($cambios['dni'])) {
        $nuevo = (int)$cambios['dni'];
        $st = $conn->prepare("UPDATE usuarios SET id_usuario = ? WHERE id_usuario = ?");
        $st->bind_param("ii", $nuevo, $id);
        $st->execute();
        $id = $nuevo;
        foreach (['clientes', 'empleados'] as $tabla) {   // la tabla del rol guarda también el DNI
            $st = $conn->prepare("UPDATE $tabla SET dni = ? WHERE id_usuario = ?");
            $st->bind_param("si", $cambios['dni'], $id);
            $st->execute();
        }
    }

    $sets = [];
    $vals = [];
    foreach (['nombre', 'apellido', 'mail'] as $c) {
        if (isset($cambios[$c])) { $sets[] = "$c = ?"; $vals[] = $cambios[$c]; }
    }
    $tipos = str_repeat('s', count($vals));
    if (isset($cambios['mail'])) {
        $sets[] = "mail_verificado = 0";
        if ($tokenVerificacion !== null) {
            $sets[] = "token_verificacion = ?";
            $sets[] = "token_verificacion_expira = DATE_ADD(NOW(), INTERVAL 48 HOUR)";
            $vals[] = $tokenVerificacion;
            $tipos .= 's';
        }
    }
    if ($sets) {
        $vals[] = $id;
        $st = $conn->prepare("UPDATE usuarios SET " . implode(', ', $sets) . " WHERE id_usuario = ?");
        $st->bind_param($tipos . 'i', ...$vals);
        $st->execute();
    }
    return $id;
}
?>
