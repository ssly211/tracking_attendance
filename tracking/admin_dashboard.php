<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

// Run background checks on each dashboard load
processLeaveAlerts();
processAbsenteeAlerts();

// ─── Stats ────────────────────────────────────────────────────────
$totalStaff    = $pdo->query("SELECT COUNT(*) FROM staff WHERE status='Active'")->fetchColumn();
$presentToday  = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status IN ('Present','Late')")->fetchColumn();
$onLeaveToday  = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE CURDATE() BETWEEN start_date AND end_date AND status = 'Approved'")->fetchColumn();
$pendingLeaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'Pending'")->fetchColumn();
$absentToday   = max(0, $totalStaff - $presentToday - $onLeaveToday);
$notifCount    = getUnreadNotificationCount();
$lateToday     = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status = 'Late'")->fetchColumn();

// ─── Recent Attendance ────────────────────────────────────────────
$recentAttendance = $pdo->query("SELECT a.*, s.first_name, s.last_name, r.name as role_name, sh.name as shift_name
                                 FROM attendance a 
                                 JOIN staff s ON a.staff_id = s.id 
                                 JOIN roles r ON s.role_id = r.id
                                 LEFT JOIN shifts sh ON a.shift_id = sh.id
                                 WHERE a.date = CURDATE()
                                 ORDER BY a.check_in DESC LIMIT 8")->fetchAll();

// ─── Pending Leave Requests ───────────────────────────────────────
$pendingLeaveRequests = $pdo->query("SELECT lr.*, s.first_name, s.last_name 
                                     FROM leave_requests lr 
                                     JOIN staff s ON lr.staff_id = s.id 
                                     WHERE lr.status = 'Pending' 
                                     ORDER BY lr.applied_at DESC LIMIT 5")->fetchAll();

// ─── Recent Notifications ─────────────────────────────────────────
try {
    $recentNotifs = $pdo->query("SELECT * FROM notifications ORDER BY created_at DESC LIMIT 6")->fetchAll();
} catch (Exception $e) {
    $recentNotifs = [];
}

// ─── Today's Shift Roster ─────────────────────────────────────────
try {
    $todayRoster = $pdo->query("SELECT ws.*, s.first_name, s.last_name, sh.name as shift_name, sh.start_time, sh.end_time,
                                CASE WHEN EXISTS(SELECT 1 FROM attendance a WHERE a.staff_id=ws.staff_id AND a.date=CURDATE()) THEN 1 ELSE 0 END as checked_in
                                FROM weekly_schedules ws
                                JOIN staff s ON ws.staff_id = s.id
                                JOIN shifts sh ON ws.shift_id = sh.id
                                WHERE ws.schedule_date = CURDATE() AND s.status='Active'
                                ORDER BY sh.start_time")->fetchAll();
} catch(Exception $e) {
    $todayRoster = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <?php echo adminSidebar('dashboard'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Clinic Overview</h2>
                        <div class="d-flex align-items-center gap-2 text-muted small">
                            <i class="fas fa-calendar-alt text-primary"></i>
                            <span><?php echo date('l, F d, Y'); ?> &middot; <span id="headerClock"></span></span>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="badge bg-white text-dark border-0 shadow-sm p-3 d-flex align-items-center gap-2 rounded-pill">
                            <span class="bg-success rounded-circle" style="width: 8px; height: 8px;"></span>
                            <span class="fw-bold x-small uppercase tracking-widest" style="font-size: 0.65rem;">System Active</span>
                        </div>
                        <div class="bg-white shadow-sm p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                            <i class="fas fa-bell text-success"></i>
                        </div>
                    </div>
                </header>

                <script>
                    function updateClock() {
                        const now = new Date();
                        document.getElementById('headerClock').innerText = now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit', hour12: false});
                    }
                    setInterval(updateClock, 1000); updateClock();
                </script>

                <!-- Stat Tiles -->
                <div class="row g-4 mb-5">
                    <div class="col-md-3">
                        <div class="stat-tile">
                            <span class="label">Total Staff Assets</span>
                            <div class="d-flex justify-content-between align-items-end">
                                <span class="value"><?php echo $totalStaff; ?></span>
                                <div class="text-end">
                                    <div class="small text-success fw-bold"><span class="bg-success rounded-circle d-inline-block" style="width: 6px; height: 6px;"></span> Active database</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile">
                            <span class="label">On-Duty Today</span>
                            <div class="d-flex justify-content-between align-items-end">
                                <span class="value"><?php echo $presentToday; ?></span>
                                <div class="text-end">
                                    <i class="fas fa-user-check text-success h4 mb-0"></i>
                                    <div class="x-small text-success fw-bold">All punctual today</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile">
                            <span class="label">Approved Absences</span>
                            <div class="d-flex justify-content-between align-items-end">
                                <span class="value"><?php echo $onLeaveToday; ?></span>
                                <div class="text-end">
                                    <div class="x-small text-warning fw-bold"><?php echo $pendingLeaves; ?> pending requests</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile p-0 overflow-hidden bg-dark text-white" style="background-color: #0f172a !important;">
                            <div class="p-4 h-100 d-flex flex-column justify-content-between">
                                <span class="label text-white opacity-50">Unaccounted For</span>
                                <div class="d-flex justify-content-between align-items-end">
                                    <span class="value text-white"><?php echo $absentToday; ?></span>
                                    <div class="text-end">
                                        <i class="fas fa-user-times text-danger h3 mb-2"></i>
                                        <div class="x-small opacity-50 fw-bold">System monitoring active</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="card-prof p-0 overflow-hidden">
                            <div class="p-4 border-bottom d-flex justify-content-between align-items-center">
                                <h6 class="fw-bold mb-0 d-flex align-items-center gap-2">
                                    <i class="fas fa-id-badge text-primary"></i> Attendance Feed
                                </h6>
                                <span class="badge bg-success-light text-success px-3 py-2 rounded-pill small fw-bold">Logs</span>
                            </div>
                            <div class="p-5 text-center py-5">
                                <?php if (empty($recentAttendance)): ?>
                                    <div class="py-5">
                                        <i class="fas fa-moon text-muted opacity-20 mb-3" style="font-size: 3rem;"></i>
                                        <h5 class="text-muted fw-normal">No check-ins yet today</h5>
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-borderless table-clinical mb-0">
                                            <thead>
                                                <tr>
                                                    <th class="text-start">Staff Member</th>
                                                    <th>Role</th>
                                                    <th>Clock In</th>
                                                    <th>Clock Out</th>
                                                    <th>Shift</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recentAttendance as $row): ?>
                                                <tr>
                                                    <td class="text-start">
                                                        <div class="d-flex align-items-center gap-3">
                                                            <div class="avatar-xs rounded-circle bg-light d-flex align-items-center justify-content-center fw-bold" style="width: 24px; height: 24px; font-size: 0.7rem;">
                                                                <?php echo strtoupper(substr($row['first_name'], 0, 1)); ?>
                                                            </div>
                                                            <span class="fw-bold small"><?php echo htmlspecialchars($row['first_name'].' '.$row['last_name']); ?></span>
                                                        </div>
                                                    </td>
                                                    <td><span class="small text-muted"><?php echo $row['role_name']; ?></span></td>
                                                    <td class="small fw-bold"><?php echo formatTime($row['check_in']); ?></td>
                                                    <td class="small text-muted"><?php echo $row['check_out'] ? formatTime($row['check_out']) : '--:--'; ?></td>
                                                    <td><span class="badge bg-light text-dark small fw-normal"><?php echo $row['shift_name'] ?? 'Regular'; ?></span></td>
                                                    <td>
                                                        <span class="text-<?php echo $row['status']==='Late'?'warning':'success'; ?> small fw-bold">
                                                            &bull; <?php echo $row['status']; ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- System Alerts -->
                        <div class="card-prof mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h6 class="fw-bold mb-0 d-flex align-items-center gap-2">
                                    <i class="fas fa-bell text-warning"></i> System Alerts
                                </h6>
                                <a href="notifications.php" class="text-success small fw-bold text-decoration-none">Manage</a>
                            </div>
                            <div class="py-5 text-center">
                                <i class="fas fa-check-double text-success opacity-20 h1 mb-3"></i>
                                <p class="text-muted small">No pending alerts</p>
                            </div>
                        </div>

                        <!-- Pending Approvals -->
                        <div class="card-prof">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h6 class="fw-bold mb-0 d-flex align-items-center gap-2">
                                    <i class="fas fa-users text-warning"></i> Pending Approvals
                                </h6>
                                <a href="manage_leaves.php" class="text-success small fw-bold text-decoration-none">Review All</a>
                            </div>
                            <div class="py-5 text-center">
                                <i class="fas fa-calendar-check text-muted opacity-20 h1 mb-3"></i>
                                <p class="text-muted small">No pending requests</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
