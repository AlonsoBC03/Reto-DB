<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if (empty($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$isAdmin = $user['rol'] === 'admin';
$flash = get_flash();

// Filtros y paginación
$search = trim($_GET['q'] ?? '');
$estadoFilter = $_GET['estado'] ?? '';
$grupoFilter = (int)($_GET['grupo'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// 1. Consulta de Grupos con nombre del Administrador (JOIN)
$grupos = $pdo->query("
    SELECT g.*, u.nombre AS nombre_admin,
           (SELECT COUNT(*) FROM integrantes i WHERE i.id_grupo = g.id_grupo) AS total_integrantes
    FROM grupos g
    JOIN usuarios u ON g.id_admin = u.id_usuario
    ORDER BY g.id_grupo ASC
")->fetchAll();

// Permisos del usuario estándar
$misPermisos = [];
if (!$isAdmin) {
    $pStmt = $pdo->prepare("SELECT id_grupo, estado FROM permisos_grupo WHERE id_usuario = ?");
    $pStmt->execute([$user['id']]);
    foreach ($pStmt->fetchAll() as $p) {
        $misPermisos[$p['id_grupo']] = $p['estado'];
    }
}

// 2. Consulta JOIN de Integrantes + Grupos + Admin (solo si es Admin o tiene grupo aprobado)
$where = ["1=1"];
$params = [];

if ($search !== '') {
    $where[] = "(i.nombre_completo LIKE ? OR i.correo_spotify LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($estadoFilter !== '') {
    $where[] = "i.estado_pago = ?";
    $params[] = $estadoFilter;
}
if ($grupoFilter > 0) {
    $where[] = "i.id_grupo = ?";
    $params[] = $grupoFilter;
}

$whereSql = implode(" AND ", $where);

$totalRows = 0;
$integrantes = [];
if ($isAdmin) {
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM integrantes i WHERE $whereSql");
    $cStmt->execute($params);
    $totalRows = (int)$cStmt->fetchColumn();

    $sql = "SELECT i.*, g.nombre_grupo, g.dia_cobro, g.tarifa_mensual, g.recargo_tardio, g.dias_gracia, u.nombre AS admin_nombre
            FROM integrantes i
            JOIN grupos g ON i.id_grupo = g.id_grupo
            JOIN usuarios u ON g.id_admin = u.id_usuario
            WHERE $whereSql
            ORDER BY i.id_integrante DESC
            LIMIT $limit OFFSET $offset";
    $mStmt = $pdo->prepare($sql);
    $mStmt->execute($params);
    $integrantes = $mStmt->fetchAll();
}
$totalPages = max(1, ceil($totalRows / $limit));

// 3. Consulta JOIN de Deudores (quienes aún deben)
$deudores = $isAdmin ? $pdo->query("
    SELECT i.id_integrante, i.nombre_completo, i.ultimo_mes_pagado, i.saldo_favor, i.estado_pago,
           g.nombre_grupo, g.dia_cobro, u.nombre AS admin_nombre,
           COUNT(p.num_pago) AS pagos_realizados
    FROM integrantes i
    JOIN grupos g ON i.id_grupo = g.id_grupo
    JOIN usuarios u ON g.id_admin = u.id_usuario
    LEFT JOIN pagos p ON i.id_integrante = p.id_integrante
    WHERE i.estado_pago IN ('pendiente', 'atrasado')
    GROUP BY i.id_integrante
    LIMIT 10
")->fetchAll() : [];

// Solicitudes pendientes (solo Admin)
$solicitudes = $isAdmin ? $pdo->query("
    SELECT pg.*, u.nombre AS usuario_nombre, g.nombre_grupo
    FROM permisos_grupo pg
    JOIN usuarios u ON pg.id_usuario = u.id_usuario
    JOIN grupos g ON pg.id_grupo = g.id_grupo
    WHERE pg.estado = 'pendiente'
")->fetchAll() : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SpotiAdmin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-custom mb-4 shadow-sm">
    <div class="container">
        <a class="navbar-brand" href="index.php"><i class="bi bi-spotify"></i> <span data-i18n="app_title">SpotiAdmin</span></a>
        <div class="d-flex align-items-center gap-2">
            <select id="langSelect" class="form-select form-select-sm" style="width:auto;">
                <option value="es">ES</option>
                <option value="en">EN</option>
            </select>
            <button id="themeToggle" class="btn btn-sm btn-outline-secondary" title="Tema"><i class="bi bi-circle-half"></i></button>
            <span class="badge bg-success"><?= e($user['nombre']) ?> (<?= e($user['rol']) ?>)</span>
            <a href="logout.php" class="btn btn-sm btn-danger" data-i18n="nav_logout">Salir</a>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show">
            <?= e($flash['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- SECCIÓN GRUPOS -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4><i class="bi bi-people-fill"></i> <span data-i18n="nav_groups">Grupos</span></h4>
        <?php if ($isAdmin): ?>
            <button class="btn btn-spoti btn-sm" data-bs-toggle="modal" data-bs-target="#groupModal">
                <i class="bi bi-plus-circle"></i> <span data-i18n="btn_new_group">Nuevo Grupo</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach (array_slice($grupos, 0, 8) as $g): ?>
            <div class="col-md-3 col-sm-6">
                <div class="card p-3 h-100 shadow-sm">
                    <h6 class="fw-bold mb-1"><?= e($g['nombre_grupo']) ?></h6>
                    <small class="text-muted">Admin #<?= e($g['id_admin']) ?>: <?= e($g['nombre_admin']) ?></small>
                    <div class="mt-2 d-flex justify-content-between">
                        <span class="badge bg-secondary">Día <?= e($g['dia_cobro']) ?></span>
                        <span class="badge <?= $g['total_integrantes'] >= 6 ? 'bg-danger' : 'bg-success' ?>">
                            <?= e($g['total_integrantes']) ?> / 6
                        </span>
                    </div>
                    <?php if (!$isAdmin): ?>
                        <div class="mt-3">
                            <?php $estPerm = $misPermisos[$g['id_grupo']] ?? null; ?>
                            <?php if ($estPerm === 'aprobado'): ?>
                                <span class="badge bg-success w-100" data-i18n="access_approved">Acceso autorizado</span>
                            <?php elseif ($estPerm === 'pendiente'): ?>
                                <span class="badge bg-warning text-dark w-100" data-i18n="access_pending">Pendiente de aprobación</span>
                            <?php else: ?>
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="request_access">
                                    <input type="hidden" name="id_grupo" value="<?= e($g['id_grupo']) ?>">
                                    <button class="btn btn-sm btn-outline-success w-100" data-i18n="request_access">Solicitar Acceso</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($isAdmin): ?>
        <!-- SOLICITUDES PENDIENTES -->
        <?php if (!empty($solicitudes)): ?>
            <div class="card p-3 mb-4 border-warning">
                <h6 class="text-warning"><i class="bi bi-bell-fill"></i> Solicitudes de acceso a grupos</h6>
                <?php foreach ($solicitudes as $s): ?>
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                        <span><strong><?= e($s['usuario_nombre']) ?></strong> solicita entrar a <strong><?= e($s['nombre_grupo']) ?></strong></span>
                        <form method="POST" action="actions.php" class="d-flex gap-1">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_permission">
                            <input type="hidden" name="id_permiso" value="<?= e($s['id_permiso']) ?>">
                            <button name="estado" value="aprobado" class="btn btn-sm btn-success">Aprobar</button>
                            <button name="estado" value="rechazado" class="btn btn-sm btn-danger">Rechazar</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- SECCIÓN INTEGRANTES (CRUD + Búsqueda + Filtros + Paginación) -->
        <div class="card p-3 mb-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <h5 class="mb-0"><i class="bi bi-person-lines-fill"></i> <span data-i18n="nav_members">Integrantes</span> (<?= $totalRows ?>)</h5>
                <button class="btn btn-spoti btn-sm" data-bs-toggle="modal" data-bs-target="#memberModal">
                    <i class="bi bi-person-plus"></i> <span data-i18n="btn_new_member">Nuevo Integrante</span>
                </button>
            </div>

            <form method="GET" class="row g-2 mb-3">
                <div class="col-md-4">
                    <input type="text" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" data-i18n="search_placeholder" placeholder="Buscar por nombre o correo...">
                </div>
                <div class="col-md-3">
                    <select name="estado" class="form-select form-select-sm">
                        <option value="" data-i18n="filter_all">Todos los estados</option>
                        <option value="al_corriente" <?= $estadoFilter==='al_corriente'?'selected':'' ?> data-i18n="filter_paid">Al corriente</option>
                        <option value="pendiente" <?= $estadoFilter==='pendiente'?'selected':'' ?> data-i18n="filter_pending">Pendiente</option>
                        <option value="atrasado" <?= $estadoFilter==='atrasado'?'selected':'' ?> data-i18n="filter_late">Atrasado</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="grupo" class="form-select form-select-sm">
                        <option value="0">Todos los grupos</option>
                        <?php foreach ($grupos as $g): ?>
                            <option value="<?= e($g['id_grupo']) ?>" <?= $grupoFilter==$g['id_grupo']?'selected':'' ?>><?= e($g['nombre_grupo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-spoti btn-sm w-100" data-i18n="btn_filter">Filtrar</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover table-sm">
                    <thead>
                        <tr>
                            <th data-i18n="th_member">Integrante</th>
                            <th data-i18n="th_group">Grupo / Admin</th>
                            <th data-i18n="th_charge_day">Día Cobro</th>
                            <th data-i18n="th_balance">Saldo a Favor</th>
                            <th data-i18n="th_debt">Adeudo Actual</th>
                            <th data-i18n="th_status">Estado</th>
                            <th data-i18n="th_actions">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($integrantes as $m): 
                            $deuda = calcular_adeudo($m['ultimo_mes_pagado'], $m['dia_cobro'], $m['saldo_favor'], $m['tarifa_mensual'], $m['recargo_tardio'], $m['dias_gracia']);
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($m['nombre_completo']) ?></strong><br>
                                <small class="text-muted"><?= e($m['correo_spotify']) ?></small>
                            </td>
                            <td><?= e($m['nombre_grupo']) ?><br><small class="text-muted"><?= e($m['admin_nombre']) ?></small></td>
                            <td>Día <?= e($m['dia_cobro']) ?></td>
                            <td>$<?= number_format($m['saldo_favor'], 2) ?></td>
                            <td class="fw-bold <?= $deuda['total'] > 0 ? 'text-danger' : 'text-success' ?>">
                                $<?= number_format($deuda['total'], 2) ?>
                                <?php if ($deuda['recargo'] > 0): ?><small class="d-block">(+$<?= $deuda['recargo'] ?> recargo)</small><?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $m['estado_pago']==='al_corriente'?'bg-success':($m['estado_pago']==='atrasado'?'bg-danger':'bg-warning text-dark') ?>">
                                    <?= e($m['estado_pago']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-xs btn-success btn-sm" onclick="abrirModalPago(<?= e($m['id_integrante']) ?>, '<?= e($m['nombre_completo']) ?>', <?= $deuda['total'] ?>)">
                                    <i class="bi bi-cash-coin"></i>
                                </button>
                                <button class="btn btn-xs btn-danger btn-sm" onclick="confirmarEliminacion(<?= e($m['id_integrante']) ?>, '<?= e($m['nombre_completo']) ?>')">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Paginación -->
            <nav>
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $p ?>&q=<?= urlencode($search) ?>&estado=<?= urlencode($estadoFilter) ?>&grupo=<?= $grupoFilter ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>

        <!-- TABLA DE DEUDORES (Consulta JOIN) -->
        <div class="card p-3 shadow-sm">
            <h5 class="text-danger mb-3"><i class="bi bi-exclamation-triangle-fill"></i> <span data-i18n="debtors_title">Tabla de Deudores (Consulta JOIN)</span></h5>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Integrante</th>
                            <th>Grupo</th>
                            <th>Administrador</th>
                            <th>Último Pago</th>
                            <th>Pagos Registrados</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deudores as $d): ?>
                        <tr>
                            <td><?= e($d['nombre_completo']) ?></td>
                            <td><?= e($d['nombre_grupo']) ?></td>
                            <td><?= e($d['admin_nombre']) ?></td>
                            <td><?= e($d['ultimo_mes_pagado']) ?></td>
                            <td><?= e($d['pagos_realizados']) ?></td>
                            <td><span class="badge bg-danger"><?= e($d['estado_pago']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL NUEVO INTEGRANTE (9 campos sin contar PK) -->
<div class="modal fade" id="memberModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="actions.php" class="modal-content needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_member">
            <div class="modal-header"><h5 class="modal-title">Nuevo Integrante</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6">
                    <label class="form-label">1. Grupo (Máx. 6)</label>
                    <select name="id_grupo" class="form-select" required>
                        <?php foreach ($grupos as $g): ?>
                            <option value="<?= e($g['id_grupo']) ?>"><?= e($g['nombre_grupo']) ?> (<?= $g['total_integrantes'] ?>/6)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">2. Nombre Completo</label>
                    <input type="text" name="nombre_completo" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">3. Correo Spotify</label>
                    <input type="email" name="correo_spotify" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">4. Teléfono</label>
                    <input type="text" name="telefono" class="form-control" required pattern="[0-9]{10}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">5. Fecha de Ingreso</label>
                    <input type="date" name="fecha_ingreso" class="form-control" required value="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">6. Último Mes Pagado</label>
                    <input type="date" name="ultimo_mes_pagado" class="form-control" required value="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">7. Saldo a Favor ($)</label>
                    <input type="number" step="0.01" min="0" name="saldo_favor" class="form-control" value="0.00" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">8. Estado de Pago</label>
                    <select name="estado_pago" class="form-select" required>
                        <option value="al_corriente">Al corriente</option>
                        <option value="pendiente">Pendiente</option>
                        <option value="atrasado">Atrasado</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">9. Notas</label>
                    <input type="text" name="notas" class="form-control" maxlength="255">
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-spoti">Guardar</button></div>
        </form>
    </div>
</div>

<!-- MODAL NUEVO GRUPO -->
<div class="modal fade" id="groupModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="actions.php" class="modal-content needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_group">
            <div class="modal-header"><h5 class="modal-title">Nuevo Grupo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nombre del Grupo</label><input type="text" name="nombre_grupo" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Día de Cobro (1-28)</label><input type="number" min="1" max="28" name="dia_cobro" class="form-control" required></div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-spoti">Crear</button></div>
        </form>
    </div>
</div>

<!-- MODAL REGISTRAR PAGO / ABONO -->
<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="actions.php" class="modal-content needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="register_payment">
            <input type="hidden" name="id_integrante" id="payMemberId">
            <div class="modal-header"><h5 class="modal-title">Registrar Pago / Abono</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p>Integrante: <strong id="payMemberName"></strong><br>Adeudo actual: <strong id="payDebtInfo" class="text-danger"></strong></p>
                <div class="mb-3">
                    <label class="form-label">Monto a abonar ($ MXN)</label>
                    <input type="number" step="0.01" min="1" name="monto_pagado" class="form-control" required placeholder="Ej. 30, 60 o 100">
                </div>
                <div class="mb-3">
                    <label class="form-label">Método de pago</label>
                    <select name="metodo_pago" class="form-select">
                        <option value="transferencia">Transferencia</option>
                        <option value="efectivo">Efectivo</option>
                        <option value="tarjeta">Tarjeta</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-spoti">Registrar Pago</button></div>
        </form>
    </div>
</div>

<!-- MODAL CONFIRMAR ELIMINACIÓN -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="actions.php" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_member">
            <input type="hidden" name="id_integrante" id="deleteMemberId">
            <div class="modal-header"><h5 class="modal-title text-danger">Confirmar Eliminación</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><p id="deleteModalText"></p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger">Eliminar</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/app.js"></script>
</body>
</html>