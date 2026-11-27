<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if (empty($_SESSION['user']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('danger', 'Error de seguridad CSRF.');
    header("Location: index.php");
    exit;
}

$action = $_POST['action'] ?? '';
$isAdmin = $_SESSION['user']['rol'] === 'admin';

// Solicitar acceso a grupo (Usuario estándar)
if ($action === 'request_access') {
    $id_grupo = (int)$_POST['id_grupo'];
    $stmt = $pdo->prepare("INSERT IGNORE INTO permisos_grupo (id_usuario, id_grupo, estado) VALUES (?, ?, 'pendiente')");
    $stmt->execute([$_SESSION['user']['id'], $id_grupo]);
    set_flash('warning', 'Solicitud enviada. Espera autorización del administrador.');
    header("Location: index.php");
    exit;
}

if (!$isAdmin) {
    set_flash('danger', 'No tienes permisos para realizar esta acción.');
    header("Location: index.php");
    exit;
}

// Aprobar o rechazar solicitud de usuario
if ($action === 'update_permission') {
    $id_permiso = (int)$_POST['id_permiso'];
    $estado = $_POST['estado'] === 'aprobado' ? 'aprobado' : 'rechazado';
    $pdo->prepare("UPDATE permisos_grupo SET estado = ? WHERE id_permiso = ?")->execute([$estado, $id_permiso]);
    set_flash('success', "Permiso actualizado a: $estado.");
}

// Crear nuevo grupo
if ($action === 'create_group') {
    $nombre = trim($_POST['nombre_grupo'] ?? '');
    $dia = (int)($_POST['dia_cobro'] ?? 1);
    if ($nombre === '' || $dia < 1 || $dia > 28) {
        set_flash('danger', 'Datos de grupo inválidos (día entre 1 y 28).');
    } else {
        $stmt = $pdo->prepare("INSERT INTO grupos (nombre_grupo, id_admin, dia_cobro) VALUES (?, ?, ?)");
        $stmt->execute([$nombre, $_SESSION['user']['id'], $dia]);
        set_flash('success', 'Grupo creado correctamente.');
    }
}

// Crear integrante (valida límite de 6 por grupo)
if ($action === 'create_member') {
    $id_grupo = (int)$_POST['id_grupo'];
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM integrantes WHERE id_grupo = ?");
    $countStmt->execute([$id_grupo]);

    if ($countStmt->fetchColumn() >= 6) {
        set_flash('warning', 'Este grupo ya alcanzó el límite máximo de 6 integrantes.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO integrantes (id_grupo, nombre_completo, correo_spotify, telefono, fecha_ingreso, ultimo_mes_pagado, saldo_favor, estado_pago, notas) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $id_grupo,
            trim($_POST['nombre_completo']),
            trim($_POST['correo_spotify']),
            trim($_POST['telefono']),
            $_POST['fecha_ingreso'],
            $_POST['ultimo_mes_pagado'],
            (float)$_POST['saldo_favor'],
            $_POST['estado_pago'],
            trim($_POST['notas'])
        ]);
        set_flash('success', 'Integrante registrado exitosamente.');
    }
}

// Eliminar integrante
if ($action === 'delete_member') {
    $id = (int)$_POST['id_integrante'];
    $pdo->prepare("DELETE FROM integrantes WHERE id_integrante = ?")->execute([$id]);
    set_flash('success', 'Integrante y su historial de pagos eliminados.');
}

// Registrar pago (abono parcial o adelantado)
if ($action === 'register_payment') {
    $id = (int)$_POST['id_integrante'];
    $monto = (float)$_POST['monto_pagado'];
    $metodo = $_POST['metodo_pago'] ?? 'transferencia';

    $stmt = $pdo->prepare("SELECT i.*, g.dia_cobro, g.tarifa_mensual, g.recargo_tardio, g.dias_gracia FROM integrantes i JOIN grupos g ON i.id_grupo = g.id_grupo WHERE i.id_integrante = ?");
    $stmt->execute([$id]);
    $m = $stmt->fetch();

    if ($m && $monto > 0) {
        $deuda = calcular_adeudo($m['ultimo_mes_pagado'], $m['dia_cobro'], $m['saldo_favor'], $m['tarifa_mensual'], $m['recargo_tardio'], $m['dias_gracia']);
        
        // Obtener siguiente num_pago para la entidad débil
        $numStmt = $pdo->prepare("SELECT COALESCE(MAX(num_pago), 0) + 1 FROM pagos WHERE id_integrante = ?");
        $numStmt->execute([$id]);
        $nextNum = (int)$numStmt->fetchColumn();

        $pdo->prepare("INSERT INTO pagos (id_integrante, num_pago, monto_pagado, recargo_aplicado, fecha_pago, metodo_pago, referencia) VALUES (?, ?, ?, ?, CURDATE(), ?, ?)")
            ->execute([$id, $nextNum, $monto, $deuda['recargo'], $metodo, 'PAGO-' . time()]);

        // Actualizar saldo a favor y estado
        if ($monto >= $deuda['total']) {
            $sobrante = $monto - $deuda['total'];
            $nuevo_saldo = ($deuda['total'] == 0) ? ($m['saldo_favor'] + $monto) : $sobrante;
            $pdo->prepare("UPDATE integrantes SET ultimo_mes_pagado = CURDATE(), saldo_favor = ?, estado_pago = 'al_corriente' WHERE id_integrante = ?")
                ->execute([$nuevo_saldo, $id]);
            set_flash('success', "Pago registrado. Saldo a favor actualizado a $$nuevo_saldo MXN.");
        } else {
            $nuevo_saldo = $m['saldo_favor'] + $monto;
            $pdo->prepare("UPDATE integrantes SET saldo_favor = ?, estado_pago = 'pendiente' WHERE id_integrante = ?")
                ->execute([$nuevo_saldo, $id]);
            set_flash('warning', "Abono parcial de $$monto MXN registrado. Aún queda saldo pendiente.");
        }
    }
}

header("Location: index.php");
exit;