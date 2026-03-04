<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('login.php');

// ─── Filters ─────────────────────────────────────────────────────
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to']   ?? date('Y-m-d');
$dept_id   = $_GET['dept_id']   ?? '';
$status_f  = $_GET['status']    ?? '';

$where = "WHERE a.date BETWEEN ? AND ?";
$params = [$date_from, $date_to];

if ($dept_id) { $where .= " AND s.department_id = ?"; $params[] = $dept_id; }
if ($status_f) { $where .= " AND a.status = ?"; $params[] = $status_f; }

$stmt = $pdo->prepare("SELECT a.*, s.first_name, s.last_name, s.staff_id as sid,
                        r.name as role_name, d.name as dept_name, sh.name as shift_name
                        FROM attendance a
                        JOIN staff s ON a.staff_id = s.id
                        JOIN roles r ON s.role_id = r.id
                        LEFT JOIN departments d ON s.department_id = d.id
                        LEFT JOIN shifts sh ON a.shift_id = sh.id
                        $where
                        ORDER BY a.date DESC, a.check_in DESC
                        LIMIT 500");
$stmt->execute($params);
$records = $stmt->fetchAll();

$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$pendingLeaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'")->fetchColumn();
$notifCount = getUnreadNotificationCount();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Log – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <div class="col-md-3 col-lg-2 sidebar-prof d-none d-md-block d-flex flex-column" style="background-color: #064e3b; min-height: 100vh;">
                    </ul>
                </div>

                <div class="p-3 mt-auto">
                    <div class="bg-white rounded-3 p-3 shadow-sm d-flex align-items-center gap-3">
                        <div class="avatar-sm rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width: 35px; height: 35px;">
                            <?php echo strtoupper(substr($_SESSION['name'], 0, 1)); ?>
                        </div>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="fw-bold text-dark small text-truncate"><?php echo $_SESSION['name']; ?></div>
                            <a href="logout.php" class="text-danger x-small fw-bold text-decoration-none" style="font-size: 0.7rem;"><i class="fas fa-power-off me-1"></i> Sign Out</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Chronological History</h2>
                        <p class="text-muted small mb-0">Complete institutional attendance and verification trail</p>
                    </div>
                    <div class="d-flex gap-2 no-print">
                        <button onclick="window.print()" class="btn btn-prof btn-prof-secondary">
                            <i class="fas fa-print me-2"></i>Print Ledger
                        </button>
                        <a href="export.php?type=attendance&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?><?php echo $dept_id ? '&dept_id='.$dept_id : ''; ?>" 
                           class="btn btn-prof btn-prof-primary">
                            <i class="fas fa-file-export me-2"></i>Export Logs
                        </a>
                    </div>
                </header>

                <div class="card-prof p-4 mb-4 no-print border-0 shadow-sm">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="label mb-2">DATE FROM</label>
                            <input type="date" name="date_from" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="label mb-2">DATE TO</label>
                            <input type="date" name="date_to" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="label mb-2">UNIT</label>
                            <select name="dept_id" class="form-select border-0 bg-light py-2 shadow-none fw-bold">
                                <option value="">All Units</option>
                                <?php foreach ($departments as $d): ?>
                                <option value="<?php echo $d['id']; ?>" <?php echo $dept_id == $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="label mb-2">STATUS</label>
                            <select name="status" class="form-select border-0 bg-light py-2 shadow-none fw-bold">
                                <option value="">All Status</option>
                                <option value="Present" <?php echo $status_f==='Present'?'selected':''; ?>>Punctual</option>
                                <option value="Late" <?php echo $status_f==='Late'?'selected':''; ?>>Late</option>
                                <option value="Absent" <?php echo $status_f==='Absent'?'selected':''; ?>>Absent</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-prof btn-prof-primary w-100">
                                <i class="fas fa-filter me-2"></i>Filter Trail
                            </button>
                        </div>
                    </form>
                </div>

                <div class="card-prof p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table-prof mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Medical Professional</th>
                                    <th>Registry ID</th>
                                    <th>Audit Point</th>
                                    <th>Session Details</th>
                                    <th>Shift Node</th>
                                    <th class="text-end pe-4">Verification</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($records as $r): ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($r['first_name'] . ' ' . $r['last_name']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($r['dept_name'] ?? 'General Ward'); ?></small>
                                    </td>
                                    <td><span class="badge bg-light text-primary border-0 px-3 py-2 rounded-3 fw-bold small">#<?php echo htmlspecialchars($r['sid']); ?></span></td>
                                    <td>
                                        <div class="fw-bold small"><?php echo formatDate($r['date']); ?></div>
                                        <small class="text-muted" style="font-size: 0.7rem;"><?php echo htmlspecialchars($r['role_name']); ?></small>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="text-success small fw-bold"><i class="fas fa-sign-in-alt me-1"></i> <?php echo formatTime($r['check_in']); ?></span>
                                                <?php if($r['check_out']): ?>
                                                <span class="text-muted small fw-bold">| <i class="fas fa-sign-out-alt ms-1 me-1"></i> <?php echo formatTime($r['check_out']); ?></span>
                                                <?php else: ?>
                                                <span class="text-warning small fw-bold bg-warning bg-opacity-10 px-2 rounded">Active</span>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-muted opacity-50" style="font-family: monospace; font-size: 0.65rem;"><?php echo htmlspecialchars($r['ip_address'] ?? '0.0.0.0'); ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold small text-primary mb-1"><?php echo htmlspecialchars($r['shift_name'] ?? 'Standard'); ?></div>
                                        <small class="text-muted" style="font-size: 0.6rem; letter-spacing: 0.05em;">ASSIGNED BLOCK</small>
                                    </td>
                                    <td class="text-end pe-4">
                                        <?php if ($r['status'] === 'Present'): ?>
                                            <span class="text-success small fw-bold"><i class="fas fa-check-circle me-1"></i> PRESENT</span>
                                        <?php elseif ($r['status'] === 'Late'): ?>
                                            <span class="text-warning small fw-bold"><i class="fas fa-exclamation-circle me-1"></i> LATE</span>
                                        <?php else: ?>
                                            <span class="text-danger small fw-bold"><i class="fas fa-times-circle me-1"></i> ABSENT</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($records)): ?>
                                <tr><td colspan="6" class="text-center py-5 text-muted small">No audit logs found for the selected criteria.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
