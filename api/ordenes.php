<?php
// api/ordenes.php
// Endpoints REST seguros para gestión de Órdenes de Trabajo, Etapas, Aprobación de Diseño y Contingencias

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'list';
$pdo = getPDO();

// LISTAR ÓRDENES Y BITÁCORA
if ($method === 'GET' && $action === 'list') {
    $user = requireAuth();
    $area = $_GET['area'] ?? 'TODAS';
    $q = trim($_GET['q'] ?? '');

    $sql = "SELECT o.*, c.nombre_razon_social AS cliente_nombre, c.rut_cliente,
                   (SELECT nombre_etapa FROM etapas_produccion ep
                    WHERE ep.id_orden = o.id_orden AND ep.estado IN ('EN_PROCESO', 'DETENIDO', 'PENDIENTE')
                    ORDER BY ep.secuencia ASC LIMIT 1) AS etapa_actual
            FROM ordenes_trabajo o
            INNER JOIN clientes c ON o.id_cliente = c.id_cliente
            WHERE 1=1";
    $params = [];

    // Si es operario de área específica y no pidió filtro distinto, o aplicar filtro
    if ($area !== 'TODAS' && in_array($area, ['SUBLIMACION', 'BORDADO', 'LETREROS'], true)) {
        $sql .= " AND o.area = :area";
        $params[':area'] = $area;
    }

    if ($q !== '') {
        $sql .= " AND (o.codigo_ot LIKE :q OR o.producto_descripcion LIKE :q OR c.nombre_razon_social LIKE :q)";
        $params[':q'] = '%' . $q . '%';
    }

    $sql .= " ORDER BY o.detenido_24h DESC, o.id_orden DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $ordenes = $stmt->fetchAll();

    // Obtener últimas 15 entradas de auditoría
    $logs = $pdo->query(
        "SELECT l.id_log, l.accion, l.entidad_afectada, l.id_registro, l.detalle, l.creado_en,
                COALESCE(u.nombre_completo, 'Sistema') AS usuario
         FROM auditoria_logs l
         LEFT JOIN usuarios u ON l.id_usuario = u.id_usuario
         ORDER BY l.id_log DESC LIMIT 15"
    )->fetchAll();

$clientes = $pdo->query("SELECT id_cliente, nombre_razon_social FROM clientes ORDER BY nombre_razon_social ASC")->fetchAll();

    jsonResponse([
        'ok'       => true,
        'ordenes'  => $ordenes,
        'logs'     => $logs,
        'clientes' => $clientes,
    ]);

}

// CREAR NUEVA ORDEN DE TRABAJO (Solo ADMIN y VENDEDOR)
if ($method === 'POST' && $action === 'create') {
    $user = requireRole(['ADMIN', 'VENDEDOR']);
    verifyCsrfToken();

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $rawProducto = $input['producto_descripcion'] ?? '';
    $area = $input['area'] ?? '';
    $prioridad = $input['prioridad'] ?? 'NORMAL';
    $idCliente = (int)($input['id_cliente'] ?? 0);
    $chkCli = $pdo->prepare("SELECT id_cliente FROM clientes WHERE id_cliente = :id");
    $chkCli->execute([':id' => $idCliente]);
    if (!$chkCli->fetchColumn()) {
        jsonResponse(['ok' => false, 'error' => 'Debes seleccionar un cliente válido.'], 400);
    }
    $idPlantilla = !empty($input['id_plantilla']) ? (int)$input['id_plantilla'] : null;

    if (!in_array($area, ['SUBLIMACION', 'BORDADO', 'LETREROS'], true)) {
        jsonResponse(['ok' => false, 'error' => 'Área inválida.'], 400);
    }

    $valProducto = validateStrictText($rawProducto, 100, 'descripción del producto');
    if (!$valProducto['ok']) {
        jsonResponse(['ok' => false, 'error' => $valProducto['error']], 400);
    }
    $producto = $valProducto['value'];

    $pdo->beginTransaction();
    try {
        // Evitar duplicados inmediatos del mismo usuario con igual cliente, área y descripción
        $dupStmt = $pdo->prepare(
            "SELECT id_orden, codigo_ot, id_vendedor, id_cliente, area, producto_descripcion
             FROM ordenes_trabajo
             ORDER BY id_orden DESC LIMIT 1"
        );
        $dupStmt->execute();
        $ultimaOrden = $dupStmt->fetch();

        if (
            $ultimaOrden &&
            (int)$ultimaOrden['id_vendedor'] === (int)$user['id_usuario'] &&
            (int)$ultimaOrden['id_cliente'] === $idCliente &&
            $ultimaOrden['area'] === $area &&
            $ultimaOrden['producto_descripcion'] === $producto
        ) {
            $pdo->rollBack();
            jsonResponse([
                'ok' => false,
                'error' => "Posible orden duplicada detectada (coincide con {$ultimaOrden['codigo_ot']})."
            ], 409);
        }

        $nextNum = (int)$pdo->query("SELECT COALESCE(MAX(id_orden), 100) + 1 FROM ordenes_trabajo")->fetchColumn();
        $codigoOt = 'ORD-' . (100 + $nextNum);

        $stmt = $pdo->prepare(
            "INSERT INTO ordenes_trabajo (codigo_ot, id_cliente, id_vendedor, id_plantilla, producto_descripcion, area, prioridad, estado_global, diseno_aprobado)
             VALUES (:cod, :cli, :vend, :plan, :prod, :area, :prio, 'APROBACION_DISENO', 0)"
        );
        $stmt->execute([
            ':cod'  => $codigoOt,
            ':cli'  => $idCliente,
            ':vend' => $user['id_usuario'],
            ':plan' => $idPlantilla,
            ':prod' => $producto,
            ':area' => $area,
            ':prio' => in_array($prioridad, ['NORMAL', 'MEDIA', 'ALTA', 'CRITICA'], true) ? $prioridad : 'NORMAL'
        ]);
        $idOrden = (int)$pdo->lastInsertId();

        // Generar etapas desde plantilla si existe
        if ($idPlantilla !== null) {
            $pasos = $pdo->prepare("SELECT secuencia, nombre_etapa FROM rutas_plantillas_pasos WHERE id_plantilla = :p ORDER BY secuencia ASC");
            $pasos->execute([':p' => $idPlantilla]);
            $insEtapa = $pdo->prepare("INSERT INTO etapas_produccion (id_orden, secuencia, nombre_etapa, estado) VALUES (:o, :s, :n, 'PENDIENTE')");
            foreach ($pasos->fetchAll() as $paso) {
                $insEtapa->execute([':o' => $idOrden, ':s' => $paso['secuencia'], ':n' => $paso['nombre_etapa']]);
            }
        }

        registrarAuditoria((int)$user['id_usuario'], 'CREAR_OT', 'ordenes_trabajo', $codigoOt, "Nueva orden creada: {$producto} ({$area}).");
        $pdo->commit();
        jsonResponse(['ok' => true, 'codigo_ot' => $codigoOt, 'id_orden' => $idOrden]);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        jsonResponse(['ok' => false, 'error' => 'Error al crear la orden de trabajo.'], 500);
    }
}

// APROBAR DISEÑO DIGITALMENTE (Solo ADMIN y DISENO)
if ($method === 'POST' && $action === 'approve_design') {
    $user = requireRole(['ADMIN', 'DISENO']);
    verifyCsrfToken();

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $idOrden = (int)($input['id_orden'] ?? 0);

    $stmt = $pdo->prepare("SELECT codigo_ot, diseno_archivo_uri FROM ordenes_trabajo WHERE id_orden = :id");
    $stmt->execute([':id' => $idOrden]);
    $ot = $stmt->fetch();

    if (!$ot) {
        jsonResponse(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
    }

    $checksum = hash('sha256', $ot['codigo_ot'] . '|' . date('c') . '|' . $user['id_usuario']);
    $upd = $pdo->prepare(
        "UPDATE ordenes_trabajo
         SET diseno_aprobado = 1,
             estado_global = 'POR_INICIAR',
             aprobado_por = :uid,
             fecha_aprobacion = NOW(),
             diseno_checksum_sha256 = :chk
         WHERE id_orden = :id"
    );
    $upd->execute([':uid' => $user['id_usuario'], ':chk' => $checksum, ':id' => $idOrden]);

    registrarAuditoria((int)$user['id_usuario'], 'APROBAR_DISENO', 'ordenes_trabajo', $ot['codigo_ot'], "Arte aprobado digitalmente. SHA-256: " . substr($checksum, 0, 16) . "...");
    jsonResponse(['ok' => true, 'message' => "Diseño de {$ot['codigo_ot']} aprobado."]);
}

// AVANZAR ETAPA DE PRODUCCIÓN (ADMIN, OPERARIO_SUB, OPERARIO_BOR)
if ($method === 'POST' && $action === 'advance_stage') {
    $user = requireRole(['ADMIN', 'OPERARIO_SUB', 'OPERARIO_BOR']);
    verifyCsrfToken();

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $idOrden = (int)($input['id_orden'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM ordenes_trabajo WHERE id_orden = :id");
    $stmt->execute([':id' => $idOrden]);
    $ot = $stmt->fetch();

    if (!$ot) {
        jsonResponse(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
    }

    // Validar que el operario corresponda al área de la orden (salvo ADMIN)
    if ($user['codigo_rol'] !== 'ADMIN' && $user['area_asignada'] !== $ot['area']) {
        jsonResponse(['ok' => false, 'error' => "Esta orden pertenece al área {$ot['area']} y su usuario está asignado a {$user['area_asignada']}."], 403);
    }

    if ((int)$ot['diseno_aprobado'] !== 1) {
        jsonResponse(['ok' => false, 'error' => 'Bloqueado: El diseño aún no cuenta con aprobación formal.'], 409);
    }

    // Caso de contingencia: Orden sin plantilla de ruta configurada
    if ($ot['estado_global'] === 'EN_PROCESO' && empty($ot['id_plantilla'])) {
        $pdo->prepare("UPDATE ordenes_trabajo SET estado_global = 'DETENIDO_SISTEMA', detenido_24h = 1 WHERE id_orden = :id")
            ->execute([':id' => $idOrden]);
        registrarAuditoria((int)$user['id_usuario'], 'CONTINGENCIA_SIN_RUTA', 'ordenes_trabajo', $ot['codigo_ot'], 'Orden detenida automáticamente por no tener ruta posterior parametrizada.');
        jsonResponse([
            'ok' => true,
            'contingencia' => true,
            'codigo_ot' => $ot['codigo_ot'],
            'message' => 'Sin ruta posterior configurada. Estado cambiado a DETENIDO_SISTEMA y notificado al supervisor.'
        ]);
    }

    if ($ot['estado_global'] === 'POR_INICIAR') {
        $pdo->prepare("UPDATE ordenes_trabajo SET estado_global = 'EN_PROCESO' WHERE id_orden = :id")
            ->execute([':id' => $idOrden]);
        registrarAuditoria((int)$user['id_usuario'], 'INICIAR_TALLER', 'ordenes_trabajo', $ot['codigo_ot'], 'Orden iniciada en planta.');
        jsonResponse(['ok' => true, 'message' => "Orden {$ot['codigo_ot']} iniciada en taller."]);
    }

    if ($ot['estado_global'] === 'EN_PROCESO') {
        $pdo->prepare("UPDATE ordenes_trabajo SET estado_global = 'COMPLETADO', detenido_24h = 0 WHERE id_orden = :id")
            ->execute([':id' => $idOrden]);
        $pdo->prepare("UPDATE etapas_produccion SET estado = 'FINALIZADO', fecha_fin = NOW(), id_operario = :u WHERE id_orden = :id")
            ->execute([':u' => $user['id_usuario'], ':id' => $idOrden]);
        registrarAuditoria((int)$user['id_usuario'], 'COMPLETAR_OT', 'ordenes_trabajo', $ot['codigo_ot'], 'Etapas finalizadas y orden lista para entrega.');
        jsonResponse(['ok' => true, 'message' => "Orden {$ot['codigo_ot']} completada exitosamente."]);
    }

    jsonResponse(['ok' => false, 'error' => 'Transición de estado no permitida desde ' . $ot['estado_global']], 400);
}


// MARCAR / DESMARCAR ORDEN COMPLETADA COMO ENTREGADA (ADMIN y VENDEDOR)
if ($method === 'POST' && $action === 'toggle_delivered') {
    $user = requireRole(['ADMIN', 'VENDEDOR']);
    verifyCsrfToken();

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $idOrden = (int)($input['id_orden'] ?? 0);

    $stmt = $pdo->prepare("SELECT id_orden, codigo_ot, estado_global, entregada FROM ordenes_trabajo WHERE id_orden = :id");
    $stmt->execute([':id' => $idOrden]);
    $ot = $stmt->fetch();

    if (!$ot) {
        jsonResponse(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
    }

    if ($ot['estado_global'] !== 'COMPLETADO') {
        jsonResponse(['ok' => false, 'error' => 'Solo se pueden marcar como entregadas las órdenes en estado COMPLETADO.'], 409);
    }

    $nuevaEntrega = ((int)$ot['entregada'] === 1) ? 0 : 1;
    $sqlUpd = $nuevaEntrega === 1
        ? "UPDATE ordenes_trabajo SET entregada = 1, fecha_entrega = NOW() WHERE id_orden = :id"
        : "UPDATE ordenes_trabajo SET entregada = 0, fecha_entrega = NULL WHERE id_orden = :id";

    $pdo->prepare($sqlUpd)->execute([':id' => $idOrden]);

    $accionTexto = $nuevaEntrega === 1
        ? 'Orden marcada como entregada al cliente.'
        : 'Marca de entrega revertida en la orden.';
    registrarAuditoria((int)$user['id_usuario'], 'ENTREGA_OT', 'ordenes_trabajo', $ot['codigo_ot'], $accionTexto);

    jsonResponse([
        'ok' => true,
        'entregada' => $nuevaEntrega,
        'message' => $nuevaEntrega === 1
            ? "{$ot['codigo_ot']} marcada como entregada."
            : "{$ot['codigo_ot']} marcada como no entregada."
    ]);
}


jsonResponse(['ok' => false, 'error' => 'Acción inválida.'], 400);
