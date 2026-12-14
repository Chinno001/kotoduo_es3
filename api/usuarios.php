<?php
// api/usuarios.php
// Administración de usuarios y consulta de roles (solo ADMIN)

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'list';
$pdo = getPDO();

$admin = requireRole(['ADMIN']);

$areasValidas = ['TODAS', 'SUBLIMACION', 'BORDADO', 'LETREROS', 'DISENO'];

// LISTAR USUARIOS Y ROLES
if ($method === 'GET' && $action === 'list') {
    $stmtUsers = $pdo->query(
        "SELECT u.id_usuario, u.nombre_completo, u.email, u.id_rol,
                r.codigo_rol, r.nombre_rol, u.area_asignada, u.activo,
                u.intentos_fallidos, u.bloqueado_hasta, u.creado_en
         FROM usuarios u
         INNER JOIN roles r ON u.id_rol = r.id_rol
         ORDER BY u.id_usuario ASC"
    );

    $stmtRoles = $pdo->query(
        "SELECT id_rol, codigo_rol, nombre_rol, descripcion
         FROM roles
         ORDER BY id_rol ASC"
    );

    jsonResponse([
        'ok' => true,
        'usuarios' => $stmtUsers->fetchAll(),
        'roles' => $stmtRoles->fetchAll(),
    ]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

verifyCsrfToken();
$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// CREAR USUARIO
if ($action === 'create') {
    $nombre = trim($input['nombre_completo'] ?? '');
    $email = strtolower(trim($input['email'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $idRol = (int)($input['id_rol'] ?? 0);
    $area = strtoupper(trim($input['area_asignada'] ?? 'TODAS'));
    $activo = isset($input['activo']) ? ((int)$input['activo'] === 1 ? 1 : 0) : 1;

    if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['ok' => false, 'error' => 'Ingrese un nombre válido y un correo electrónico correcto.'], 400);
    }

    if (strlen($password) < 8) {
        jsonResponse(['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'], 400);
    }

    if (!in_array($area, $areasValidas, true)) {
        jsonResponse(['ok' => false, 'error' => 'Área asignada inválida.'], 400);
    }

    $stmtRol = $pdo->prepare("SELECT id_rol, codigo_rol FROM roles WHERE id_rol = :id LIMIT 1");
    $stmtRol->execute([':id' => $idRol]);
    $rol = $stmtRol->fetch();
    if (!$rol) {
        jsonResponse(['ok' => false, 'error' => 'El rol seleccionado no existe.'], 400);
    }

    $stmtDup = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE email = :email LIMIT 1");
    $stmtDup->execute([':email' => $email]);
    if ($stmtDup->fetch()) {
        jsonResponse(['ok' => false, 'error' => 'Ya existe un usuario registrado con ese correo.'], 409);
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    $ins = $pdo->prepare(
        "INSERT INTO usuarios (nombre_completo, email, password_hash, id_rol, area_asignada, activo)
         VALUES (:nombre, :email, :hash, :id_rol, :area, :activo)"
    );
    $ins->execute([
        ':nombre' => $nombre,
        ':email'  => $email,
        ':hash'   => $hash,
        ':id_rol' => $idRol,
        ':area'   => $area,
        ':activo' => $activo,
    ]);

    $nuevoId = (string)$pdo->lastInsertId();
    registrarAuditoria(
        (int)$admin['id_usuario'],
        'CREAR_USUARIO',
        'usuarios',
        $nuevoId,
        "Usuario creado: {$email} con rol {$rol['codigo_rol']} y área {$area}."
    );

    jsonResponse(['ok' => true, 'message' => "Usuario {$email} creado correctamente."]);
}

// EDITAR USUARIO
if ($action === 'update') {
    $idUsuario = (int)($input['id_usuario'] ?? 0);
    $nombre = trim($input['nombre_completo'] ?? '');
    $email = strtolower(trim($input['email'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $idRol = (int)($input['id_rol'] ?? 0);
    $area = strtoupper(trim($input['area_asignada'] ?? 'TODAS'));
    $activo = ((int)($input['activo'] ?? 1) === 1) ? 1 : 0;
    $desbloquear = !empty($input['desbloquear']);

    if ($idUsuario <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Usuario inválido.'], 400);
    }

    $stmtActual = $pdo->prepare("SELECT id_usuario, email FROM usuarios WHERE id_usuario = :id LIMIT 1");
    $stmtActual->execute([':id' => $idUsuario]);
    $actual = $stmtActual->fetch();
    if (!$actual) {
        jsonResponse(['ok' => false, 'error' => 'Usuario no encontrado.'], 404);
    }

    if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['ok' => false, 'error' => 'Ingrese un nombre válido y un correo electrónico correcto.'], 400);
    }

    if (!in_array($area, $areasValidas, true)) {
        jsonResponse(['ok' => false, 'error' => 'Área asignada inválida.'], 400);
    }

    $stmtRol = $pdo->prepare("SELECT id_rol, codigo_rol FROM roles WHERE id_rol = :id LIMIT 1");
    $stmtRol->execute([':id' => $idRol]);
    $rol = $stmtRol->fetch();
    if (!$rol) {
        jsonResponse(['ok' => false, 'error' => 'El rol seleccionado no existe.'], 400);
    }

    if ($idUsuario === (int)$admin['id_usuario'] && $activo === 0) {
        jsonResponse(['ok' => false, 'error' => 'No puedes desactivar tu propia cuenta mientras tienes sesión activa.'], 409);
    }

    $stmtDup = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE email = :email AND id_usuario <> :id LIMIT 1");
    $stmtDup->execute([':email' => $email, ':id' => $idUsuario]);
    if ($stmtDup->fetch()) {
        jsonResponse(['ok' => false, 'error' => 'Otro usuario ya utiliza ese correo electrónico.'], 409);
    }

    $fields = [
        'nombre_completo = :nombre',
        'email = :email',
        'id_rol = :id_rol',
        'area_asignada = :area',
        'activo = :activo',
    ];
    $params = [
        ':nombre' => $nombre,
        ':email'  => $email,
        ':id_rol' => $idRol,
        ':area'   => $area,
        ':activo' => $activo,
        ':id'     => $idUsuario,
    ];

    if ($password !== '') {
        if (strlen($password) < 8) {
            jsonResponse(['ok' => false, 'error' => 'La nueva contraseña debe tener al menos 8 caracteres.'], 400);
        }
        $fields[] = 'password_hash = :hash';
        $params[':hash'] = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    if ($desbloquear) {
        $fields[] = 'intentos_fallidos = 0';
        $fields[] = 'bloqueado_hasta = NULL';
    }

    $sql = "UPDATE usuarios SET " . implode(', ', $fields) . " WHERE id_usuario = :id";
    $pdo->prepare($sql)->execute($params);

    registrarAuditoria(
        (int)$admin['id_usuario'],
        'EDITAR_USUARIO',
        'usuarios',
        (string)$idUsuario,
        "Usuario actualizado: {$email} (rol {$rol['codigo_rol']}, área {$area}, activo={$activo})."
    );

    jsonResponse(['ok' => true, 'message' => "Usuario {$email} actualizado."]);
}

// ELIMINAR USUARIO
if ($action === 'delete') {
    $idUsuario = (int)($input['id_usuario'] ?? 0);

    if ($idUsuario <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Usuario inválido.'], 400);
    }

    if ($idUsuario === (int)$admin['id_usuario']) {
        jsonResponse(['ok' => false, 'error' => 'No puedes eliminar tu propio usuario en sesión.'], 409);
    }

    $stmtUser = $pdo->prepare("SELECT id_usuario, email FROM usuarios WHERE id_usuario = :id LIMIT 1");
    $stmtUser->execute([':id' => $idUsuario]);
    $target = $stmtUser->fetch();
    if (!$target) {
        jsonResponse(['ok' => false, 'error' => 'Usuario no encontrado.'], 404);
    }

    try {
        $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = :id")->execute([':id' => $idUsuario]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            jsonResponse([
                'ok' => false,
                'error' => 'No se puede eliminar porque tiene registros asociados (órdenes o alertas). Desactívalo en su lugar para mantener la trazabilidad.'
            ], 409);
        }
        throw $e;
    }

    registrarAuditoria(
        (int)$admin['id_usuario'],
        'ELIMINAR_USUARIO',
        'usuarios',
        (string)$idUsuario,
        "Usuario eliminado: {$target['email']}."
    );

    jsonResponse(['ok' => true, 'message' => "Usuario {$target['email']} eliminado."]);
}

jsonResponse(['ok' => false, 'error' => 'Acción inválida.'], 400);