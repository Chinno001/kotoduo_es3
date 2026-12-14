<?php
// api/insumos.php
// Registro, consulta y reposición/resolución de alertas de faltante de insumos

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$pdo = getPDO();

if ($method === 'GET') {
    $user = requireRole(['ADMIN', 'DISENO', 'OPERARIO_SUB', 'OPERARIO_BOR', 'VENDEDOR']);
    $estado = strtoupper(trim($_GET['estado'] ?? 'ABIERTA'));
    if (!in_array($estado, ['ABIERTA', 'RESUELTA', 'TODAS'], true)) {
        $estado = 'ABIERTA';
    }

    $sql = "SELECT a.id_alerta, a.id_orden, o.codigo_ot, a.insumo_nombre, a.urgencia,
                   a.observacion, a.estado_alerta, a.creado_en, a.resuelto_en,
                   u.nombre_completo AS reportado_por
            FROM insumos_alertas a
            LEFT JOIN ordenes_trabajo o ON a.id_orden = o.id_orden
            INNER JOIN usuarios u ON a.id_usuario_reporta = u.id_usuario";

    $params = [];
    if ($estado !== 'TODAS') {
        $sql .= " WHERE a.estado_alerta = :estado";
        $params[':estado'] = $estado;
    }

    $sql .= " ORDER BY (a.estado_alerta = 'ABIERTA') DESC, (a.urgencia = 'ALTO') DESC, a.creado_en DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    jsonResponse(['ok' => true, 'alertas' => $stmt->fetchAll()]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// RESOLVER / REPONER ALERTA DE INSUMO (ADMIN)
if ($action === 'resolve') {
    $user = requireRole(['ADMIN']);
    verifyCsrfToken();

    $idAlerta = (int)($input['id_alerta'] ?? 0);
    $detalleReposicion = trim($input['detalle_reposicion'] ?? 'Insumo repuesto en taller.');

    if ($idAlerta <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Alerta de insumo inválida.'], 400);
    }

    $stmt = $pdo->prepare(
        "SELECT id_alerta, id_orden, insumo_nombre, urgencia, estado_alerta
         FROM insumos_alertas WHERE id_alerta = :id LIMIT 1"
    );
    $stmt->execute([':id' => $idAlerta]);
    $alerta = $stmt->fetch();

    if (!$alerta) {
        jsonResponse(['ok' => false, 'error' => 'Alerta no encontrada.'], 404);
    }

    if ($alerta['estado_alerta'] === 'RESUELTA') {
        jsonResponse(['ok' => false, 'error' => 'Esta alerta ya fue marcada como resuelta.'], 409);
    }

    $pdo->prepare(
        "UPDATE insumos_alertas
         SET estado_alerta = 'RESUELTA', resuelto_en = NOW()
         WHERE id_alerta = :id"
    )->execute([':id' => $idAlerta]);

    $codigoRef = 'GENERAL';
    if (!empty($alerta['id_orden'])) {
        $idOrden = (int)$alerta['id_orden'];
        $stmtCod = $pdo->prepare("SELECT codigo_ot FROM ordenes_trabajo WHERE id_orden = :id LIMIT 1");
        $stmtCod->execute([':id' => $idOrden]);
        $codigoRef = $stmtCod->fetchColumn() ?: (string)$idOrden;

        $stmtPend = $pdo->prepare(
            "SELECT COUNT(*) FROM insumos_alertas WHERE id_orden = :id_orden AND estado_alerta = 'ABIERTA'"
        );
        $stmtPend->execute([':id_orden' => $idOrden]);
        $pendientes = (int)$stmtPend->fetchColumn();

        if ($pendientes === 0) {
            $pdo->prepare("UPDATE ordenes_trabajo SET insumo_alerta = 0 WHERE id_orden = :id")
                ->execute([':id' => $idOrden]);
        }
    }

    registrarAuditoria(
        (int)$user['id_usuario'],
        'REPOSICION_INSUMO',
        'insumos_alertas',
        $codigoRef,
        "Reposición registrada para '{$alerta['insumo_nombre']}' (Alerta #{$idAlerta}). Detalle: {$detalleReposicion}"
    );

    jsonResponse(['ok' => true, 'message' => "Reposición registrada para {$alerta['insumo_nombre']}."]);
}

// REGISTRAR NUEVA ALERTA DE INSUMO
$user = requireRole(['ADMIN', 'DISENO', 'OPERARIO_SUB', 'OPERARIO_BOR']);
verifyCsrfToken();

$codigoOt = trim($input['codigo_ot'] ?? 'GENERAL');
$insumo = trim($input['insumo_nombre'] ?? '');
$urgencia = ($input['urgencia'] ?? 'ALTO') === 'MEDIO' ? 'MEDIO' : 'ALTO';
$obs = trim($input['observacion'] ?? '');

if ($insumo === '') {
    jsonResponse(['ok' => false, 'error' => 'Debe seleccionar el insumo crítico faltante.'], 400);
}

$idOrden = null;

if ($codigoOt !== 'GENERAL') {
    $stmt = $pdo->prepare("SELECT id_orden FROM ordenes_trabajo WHERE codigo_ot = :cod LIMIT 1");
    $stmt->execute([':cod' => $codigoOt]);
    $row = $stmt->fetch();
    if ($row) {
        $idOrden = (int)$row['id_orden'];
        $pdo->prepare("UPDATE ordenes_trabajo SET insumo_alerta = 1 WHERE id_orden = :id")
            ->execute([':id' => $idOrden]);
    }
}

$ins = $pdo->prepare(
    "INSERT INTO insumos_alertas (id_orden, id_usuario_reporta, insumo_nombre, urgencia, observacion)
     VALUES (:id_orden, :uid, :insumo, :urg, :obs)"
);
$ins->execute([
    ':id_orden' => $idOrden,
    ':uid'      => $user['id_usuario'],
    ':insumo'   => $insumo,
    ':urg'      => $urgencia,
    ':obs'      => $obs
]);

registrarAuditoria(
    (int)$user['id_usuario'],
    'ALERTA_INSUMO',
    'insumos_alertas',
    $codigoOt,
    "Faltante reportado ({$urgencia}): {$insumo}. Obs: {$obs}"
);

jsonResponse(['ok' => true, 'message' => "Alerta enviada a Compras y Administración por faltante de {$insumo}."]);