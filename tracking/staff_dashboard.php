<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');
if (isAdmin()) redirect('admin_dashboard.php');

$user_id = $_SESSION['user_id'];
$today   = date('Y-m-d');
$now     = date('Y-m-d H:i:s');

// ─── Apply for leave ──────────────────────────────────────────────
$leave_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_leave'])) {
    $leave_type  = sanitize($_POST['leave_type']);
    $start_date  = sanitize($_POST['start_date']);
    $end_date    = sanitize($_POST['end_date']);
    $reason      = sanitize($_POST['reason']);
    try {
        $pdo->prepare("INSERT INTO leave_requests (staff_id, leave_type, start_date, end_date, reason, status) VALUES (?,?,?,?,?,'Pending')")
            ->execute([$user_id, $leave_type, $start_date, $end_date, $reason]);
        createNotification(null, "📋 New leave request from {$_SESSION['name']} ({$leave_type}) from " . formatDate($start_date) . ".", 'leave_request', $user_id);
        $leave_msg = 'success';
    } catch (Exception $e) {
        $leave_msg = 'error';
    }
}

// ─── Fetch staff info ─────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT s.*, r.name as role_name, d.name as dept_name FROM staff s JOIN roles r ON s.role_id = r.id LEFT JOIN departments d ON s.department_id = d.id WHERE s.id=?");
$stmt->execute([$user_id]);
$me = $stmt->fetch();

// ─── Today's attendance ───────────────────────────────────────────
$stmt = $pdo->prepare("SELECT a.*, sh.name as shift_name FROM attendance a LEFT JOIN shifts sh ON a.shift_id = sh.id WHERE a.staff_id=? AND a.date=?");
$stmt->execute([$user_id, $today]);
$todayAtt = $stmt->fetch();

// ─── Stats ────────────────────────────────────────────────────────
$monthStart  = date('Y-m-01');
$daysPresent = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE staff_id=? AND date BETWEEN ? AND ? AND status IN('Present','Late')");
$daysPresent->execute([$user_id, $monthStart, $today]);
$daysPresent = $daysPresent->fetchColumn();

$totalWorkDays = (int)date('j'); // rough: days elapsed this month

$attRate = $totalWorkDays > 0 ? round(($daysPresent / $totalWorkDays) * 100) : 0;

// ─── Leave balance ────────────────────────────────────────────────
$lb = $pdo->prepare("SELECT * FROM leave_balances WHERE staff_id=?");
$lb->execute([$user_id]);
$leave = $lb->fetch();

// ─── Recent attendance (last 7) ───────────────────────────────────
$recAtt = $pdo->prepare("SELECT a.date, a.check_in, a.check_out, a.status, sh.name as shift FROM attendance a LEFT JOIN shifts sh ON a.shift_id = sh.id WHERE a.staff_id=? ORDER BY a.date DESC LIMIT 7");
$recAtt->execute([$user_id]);
$recAtt = $recAtt->fetchAll();

// ─── My leave requests (last 3) ───────────────────────────────────
$recLeaves = $pdo->prepare("SELECT * FROM leave_requests WHERE staff_id=? ORDER BY applied_at DESC LIMIT 3");
$recLeaves->execute([$user_id]);
$recLeaves = $recLeaves->fetchAll();

// ─── Today's shift ────────────────────────────────────────────────
$todayShift = getCurrentShiftForStaff($user_id);

// ─── Generate QR token ────────────────────────────────────────────
$qrToken   = generateQrToken($user_id, 5);
$qrImgUrl  = $qrToken ? getQrImageUrl($qrToken, $user_id) : null;

// ─── Staff notifications ──────────────────────────────────────────
$myNotifs = $pdo->prepare("SELECT * FROM notifications WHERE (user_id=? OR user_id IS NULL) AND is_read=0 ORDER BY created_at DESC LIMIT 5");
$myNotifs->execute([$user_id]);
$myNotifs = $myNotifs->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Dashboard – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme - Staff Version) -->
            <?php echo staffSidebar('dashboard'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <!-- Status Messages -->
                <?php if ($leave_msg === 'success'): ?>
                <div class="alert alert-success border-0 shadow-sm rounded-3 py-3 px-4 mb-4">
                    <i class="fas fa-check-circle me-2"></i><b>Leave request submitted.</b> It will be audited by administration.
                </div>
                <?php endif; ?>

                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Clinical Dashboard</h2>
                        <p class="text-muted small mb-0"><?php echo date('l, d F Y'); ?></p>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="badge bg-light text-primary border-0 px-3 py-2 rounded-3 fw-bold small">
                            <i class="fas fa-hospital-user me-2"></i> <?php echo htmlspecialchars($me['dept_name'] ?? 'General Ward'); ?>
                        </div>
                    </div>
                </header>

                <div class="row g-4 mb-5">
                    <div class="col-lg-9">
                        <div class="stat-tile h-100 bg-clinical text-white border-0 shadow-lg justify-content-center p-5" style="background: linear-gradient(135deg, #064e3b 0%, #065f46 100%);">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h2 class="fw-bold mb-3">Welcome, <?php echo htmlspecialchars($me['first_name']); ?>.</h2>
                                    <p class="opacity-75 mb-0">Professional medical oversight and time management portal.</p>
                                </div>
                                <div class="col-md-4 text-md-end mt-4 mt-md-0">
                                    <div class="h3 mb-0 fw-bold font-monospace"><?php echo date('h:i A'); ?></div>
                                    <small class="opacity-50 text-uppercase tracking-widest" style="font-size: 0.65rem;">Active Session</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <div class="stat-tile h-100 text-center justify-content-center bg-white border-0 shadow-sm">
                            <span class="label text-muted mb-3 d-block">Access Token</span>
                            <div class="bg-white p-2 border-0 rounded-4 mb-3 d-inline-block shadow-sm">
                                <?php if ($qrImgUrl): ?>
                                <img src="<?php echo htmlspecialchars($qrImgUrl); ?>" alt="QR Code" style="width: 140px; height: 140px;">
                                <?php else: ?>
                                <div class="p-4 text-muted"><i class="fas fa-qrcode fa-3x"></i></div>
                                <?php endif; ?>
                            </div>
                            <a href="clinic_qr.php" class="btn btn-sm btn-link text-decoration-none fw-bold text-primary d-block mt-2">View Full Node</a>
                        </div>
                    </div>
                </div>

        <!-- Metric Tiles -->
        <div class="row g-4 mb-5">
            <div class="col-6 col-md-3">
                <div class="stat-tile">
                    <span class="label">Punctuality</span>
                    <span class="value"><?php echo $daysPresent; ?> <small class="text-muted" style="font-size: 0.8rem;">DAYS</small></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-tile">
                    <span class="label">Reliability</span>
                    <span class="value"><?php echo $attRate; ?>%</span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-tile">
                    <span class="label">Annual Bal.</span>
                    <span class="value"><?php echo $leave ? max(0, ($leave['annual_leave_entitled'] ?? 21) - ($leave['annual_leave_taken'] ?? 0)) : '21'; ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-tile">
                    <span class="label">Medical Bal.</span>
                    <span class="value"><?php echo $leave ? max(0, ($leave['sick_leave_entitled'] ?? 14) - ($leave['sick_leave_taken'] ?? 0)) : '14'; ?></span>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card-prof">
                    <h5 class="fw-bold mb-4">Historical Activity</h5>
                    <div class="table-responsive">
                        <table class="table-prof">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Timeline</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recAtt as $ra): ?>
                                <tr>
                                    <td class="fw-bold"><?php echo date('D, d M', strtotime($ra['date'])); ?></td>
                                    <td>
                                        <div class="small fw-bold text-primary"><?php echo formatTime($ra['check_in']); ?> <i class="fas fa-arrow-right mx-2 text-muted opacity-30"></i> <?php echo $ra['check_out'] ? formatTime($ra['check_out']) : '—:—'; ?></div>
                                    </td>
                                    <td>
                                        <span class="small fw-bold <?php echo $ra['status']==='Late' ? 'text-warning' : ($ra['status']==='Present' ? 'text-success' : 'text-muted'); ?>">
                                            <i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i> <?php echo $ra['status']; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($recAtt)): ?>
                                <tr><td colspan="3" class="text-center py-5 text-muted small">No activity recorded yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card-prof mb-4">
                    <h5 class="fw-bold mb-4">Request Leave</h5>
                    <form method="POST">
                        <div class="mb-4">
                            <label class="form-label label">CATEGORY</label>
                            <select name="leave_type" class="form-select border-0 bg-light py-3 px-3 shadow-none fw-bold" required>
                                <option value="Annual leave">Annual Entitlement</option>
                                <option value="Sick leave">Medical Recovery</option>
                                <option value="Casual leave">Casual Absence</option>
                                <option value="Maternity leave">Maternity Leave</option>
                                <option value="Study leave">Professional Development</option>
                            </select>
                        </div>
                        <div class="row g-3 mb-4">
                            <div class="col-6">
                                <label class="form-label label">START</label>
                                <input type="date" name="start_date" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label label">END</label>
                                <input type="date" name="end_date" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label label">RATIONALE</label>
                            <textarea name="reason" class="form-control border-0 bg-light py-3 shadow-none fw-semibold" rows="3" placeholder="State reason..."></textarea>
                        </div>
                        <button type="submit" name="apply_leave" class="btn btn-prof btn-prof-primary w-100 py-3">
                            Submit Request <i class="fas fa-paper-plane ms-2"></i>
                        </button>
                    </form>
                </div>

                <?php if (!empty($recLeaves)): ?>
                <div class="card-prof">
                    <h6 class="label mb-4">RECENT AUDITS</h6>
                    <?php foreach ($recLeaves as $rl): ?>
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom border-light">
                        <div>
                            <div class="fw-bold small"><?php echo htmlspecialchars($rl['leave_type']); ?></div>
                            <small class="text-muted"><?php echo date('d M', strtotime($rl['start_date'])); ?> - <?php echo date('d M', strtotime($rl['end_date'])); ?></small>
                        </div>
                        <span class="small fw-bold <?php echo $rl['status']==='Approved' ? 'text-success' : ($rl['status']==='Rejected' ? 'text-danger' : 'text-warning'); ?>">
                            <?php echo $rl['status']; ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
