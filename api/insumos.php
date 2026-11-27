<?php
// api/insumos.php
// Registro de alertas de faltante de insumos con control de sesión y auditoría

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$user = requireRole(['ADMIN', 'DISENO', 'OPERARIO_SUB', 'OPERARIO_BOR']);
verifyCsrfToken();

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$codigoOt = trim($input['codigo_ot'] ?? 'GENERAL');
$insumo = trim($input['insumo_nombre'] ?? '');
$urgencia = ($input['urgencia'] ?? 'ALTO') === 'MEDIO' ? 'MEDIO' : 'ALTO';
$obs = trim($input['observacion'] ?? '');

if ($insumo === '') {
    jsonResponse(['ok' => false, 'error' => 'Debe seleccionar el insumo crítico faltante.'], 400);
}

$pdo = getPDO();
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
