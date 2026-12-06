<?php
// includes/security.php
// Patrones de seguridad (Criterio 3.1.3.5): Sesiones seguras, CSRF, RBAC, XSS y Auditoría

declare(strict_types=1);

function initSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');
        if ($isHttps) {
            ini_set('session.cookie_secure', '1');
        }
        session_start();
    }

    // Expiración automática por inactividad (30 minutos = 1800 segundos)
    $timeout = 1800;
    if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > $timeout)) {
        destroySecureSession();
        jsonResponse(['ok' => false, 'error' => 'Sesión expirada por inactividad. Vuelva a iniciar sesión.'], 401);
    }
    $_SESSION['LAST_ACTIVITY'] = time();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function destroySecureSession(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

function requireAuth(): array {
    initSecureSession();
    if (empty($_SESSION['user'])) {
        jsonResponse(['ok' => false, 'error' => 'No autenticado. Inicie sesión primero.'], 401);
    }
    return $_SESSION['user'];
}

function requireRole(array $allowedRoles): array {
    $user = requireAuth();
    if (!in_array($user['codigo_rol'], $allowedRoles, true)) {
        registrarAuditoria(
            (int)$user['id_usuario'],
            'ACCESO_DENEGADO_RBAC',
            'sistema',
            null,
            "Intento no autorizado con rol {$user['codigo_rol']} en endpoint protegido."
        );
        jsonResponse([
            'ok' => false,
            'error' => "Acceso denegado (RBAC). Su rol ({$user['nombre_rol']}) no tiene permisos para esta operación."
        ], 403);
    }
    return $user;
}

function verifyCsrfToken(): void {
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($headerToken) || empty($sessionToken) || !hash_equals($sessionToken, $headerToken)) {
        jsonResponse(['ok' => false, 'error' => 'Token CSRF inválido o ausente.'], 403);
    }
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jsonResponse(array $payload, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function registrarAuditoria(?int $idUsuario, string $accion, string $entidad, ?string $idRegistro, string $detalle): void {
    try {
        $pdo = getPDO();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare(
            "INSERT INTO auditoria_logs (id_usuario, accion, entidad_afectada, id_registro, detalle, ip_origen)
             VALUES (:id_usuario, :accion, :entidad, :id_registro, :detalle, :ip)"
        );
        $stmt->execute([
            ':id_usuario' => $idUsuario,
            ':accion'     => $accion,
            ':entidad'    => $entidad,
            ':id_registro'=> $idRegistro,
            ':detalle'    => $detalle,
            ':ip'         => $ip
        ]);
    } catch (Throwable $ex) {
        // Evitar que un fallo de log interrumpa la respuesta principal
    }
}

function validateStrictText(mixed $raw, int $maxLen = 120, string $fieldLabel = 'texto'): array {
    if (!is_string($raw)) {
        return ['ok' => false, 'error' => "El campo {$fieldLabel} no es válido."];
    }

    // Elimina caracteres invisibles comunes (incluye Hangul Filler U+3164 y zero-width)
    $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{3164}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{2800}]/u', '', $raw) ?? '';
    // Colapsa espacios múltiples y recorta extremos
    $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';

    if ($clean === '') {
        return ['ok' => false, 'error' => "El campo {$fieldLabel} no puede estar vacío ni contener solo espacios o emojis."];
    }

    if (mb_strlen($clean, 'UTF-8') > $maxLen) {
        return ['ok' => false, 'error' => "El campo {$fieldLabel} excede el máximo de {$maxLen} caracteres."];
    }

    // Lista blanca: letras (incluye tildes y ñ), números, espacios simples, guion, punto y slash
    if (!preg_match('/^[\p{L}\p{N}\s\.\-\/]+$/u', $clean)) {
        return ['ok' => false, 'error' => "El campo {$fieldLabel} contiene emojis o símbolos no permitidos."];
    }

    return ['ok' => true, 'value' => $clean];
}
