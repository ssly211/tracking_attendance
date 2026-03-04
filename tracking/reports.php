<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('login.php');

// ─── Date range filter ────────────────────────────────────────────
$month = $_GET['month'] ?? date('Y-m');
$from  = $month . '-01';
$to    = date('Y-m-t', strtotime($from));

// ─── Stats ────────────────────────────────────────────────────────
$totalStaff    = $pdo->query("SELECT COUNT(*) FROM staff WHERE status='Active'")->fetchColumn();
$totalDays     = (new DateTime($from))->diff(new DateTime($to))->days + 1;
$totalPresent  = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date BETWEEN '$from' AND '$to' AND status='Present'")->fetchColumn();
$totalLate     = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date BETWEEN '$from' AND '$to' AND status='Late'")->fetchColumn();
$totalAbsent   = ($totalStaff * $totalDays) - $totalPresent - $totalLate;
$avgRate       = $totalStaff > 0 ? round((($totalPresent + $totalLate) / max(1, $totalStaff * $totalDays)) * 100, 1) : 0;

// ─── Dept attendance chart data ───────────────────────────────────
$deptRows = $pdo->query("SELECT d.name as dept, COUNT(DISTINCT a.staff_id) as present
                          FROM attendance a JOIN staff s ON a.staff_id = s.id
                          JOIN departments d ON s.department_id = d.id
                          WHERE a.date BETWEEN '$from' AND '$to'
                          GROUP BY d.name ORDER BY present DESC LIMIT 8")->fetchAll();
$deptLabels  = json_encode(array_column($deptRows, 'dept'));
$deptPresent = json_encode(array_map('intval', array_column($deptRows, 'present')));

// ─── Monthly trend (last 6 months) ───────────────────────────────
$monthRows = [];
for ($i = 5; $i >= 0; $i--) {
    $mStart = date('Y-m-01', strtotime("-$i months"));
    $mEnd   = date('Y-m-t', strtotime($mStart));
    $mLabel = date('M', strtotime($mStart));
    $count  = $pdo->query("SELECT COUNT(*) FROM attendance WHERE date BETWEEN '$mStart' AND '$mEnd' AND status IN ('Present','Late')")->fetchColumn();
    $monthRows[] = ['label' => $mLabel, 'count' => (int)$count];
}
$monthLabels = json_encode(array_column($monthRows, 'label'));
$monthData   = json_encode(array_column($monthRows, 'count'));

// ─── Leave distribution ───────────────────────────────────────────
$leaveDist = $pdo->query("SELECT leave_type, COUNT(*) as cnt FROM leave_requests GROUP BY leave_type")->fetchAll();
$leaveLabels = json_encode(array_column($leaveDist, 'leave_type'));
$leaveCounts = json_encode(array_map('intval', array_column($leaveDist, 'cnt')));

// ─── Late staff this month ────────────────────────────────────────
$lateStaff = $pdo->query("SELECT CONCAT(s.first_name,' ',s.last_name) as name, s.staff_id as sid,
                           d.name as dept, COUNT(*) as late_count
                           FROM attendance a JOIN staff s ON a.staff_id = s.id
                           LEFT JOIN departments d ON s.department_id = d.id
                           WHERE a.status='Late' AND a.date BETWEEN '$from' AND '$to'
                           GROUP BY a.staff_id ORDER BY late_count DESC LIMIT 10")->fetchAll();

// ─── Best attendance ──────────────────────────────────────────────
$bestAttendance = $pdo->query("SELECT CONCAT(s.first_name,' ',s.last_name) as name, s.staff_id as sid,
                                d.name as dept, COUNT(*) as days_present
                                FROM attendance a JOIN staff s ON a.staff_id = s.id
                                LEFT JOIN departments d ON s.department_id = d.id
                                WHERE a.status IN ('Present') AND a.date BETWEEN '$from' AND '$to'
                                GROUP BY a.staff_id ORDER BY days_present DESC LIMIT 5")->fetchAll();

$notifCount = getUnreadNotificationCount();
$pendingLeaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <?php echo adminSidebar('reports'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Analytics Suite</h2>
                        <p class="text-muted small mb-0">Performance metrics and institutional efficiency data</p>
                    </div>
                    <div class="d-flex gap-3 no-print">
                        <form method="GET" class="d-flex gap-2 align-items-center bg-white p-1 rounded-3 shadow-sm border px-2">
                            <input type="month" name="month" value="<?php echo $month; ?>" class="form-control form-control-sm border-0 fw-bold shadow-none" style="width:140px;">
                            <button type="submit" class="btn btn-sm btn-prof btn-prof-primary px-3 py-1">Reload</button>
                        </form>
                        <button onclick="window.print()" class="btn btn-prof btn-prof-secondary">
                            <i class="fas fa-print me-2"></i>Institutional Hardcopy
                        </button>
                    </div>
                </header>

                <!-- Stat Tiles -->
                <div class="row g-4 mb-5">
                    <div class="col-md-3">
                        <div class="stat-tile shadow-sm">
                            <span class="label">Present Days</span>
                            <span class="value"><?php echo $totalPresent; ?></span>
                            <small class="text-success fw-bold mt-2"><i class="fas fa-check-circle me-1"></i> INSTITUTIONAL LOG</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile shadow-sm">
                            <span class="label">Late Arrivals</span>
                            <span class="value" style="color: #f59e0b;"><?php echo $totalLate; ?></span>
                            <small class="text-warning fw-bold mt-2"><i class="fas fa-exclamation-triangle me-1"></i> AUDIT EXCEPTIONS</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile shadow-sm">
                            <span class="label">Absent Days</span>
                            <span class="value" style="color: #ef4444;"><?php echo max(0, $totalAbsent); ?></span>
                            <small class="text-danger fw-bold mt-2"><i class="fas fa-user-slash me-1"></i> PERSONNEL GAPS</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-tile shadow-sm" style="background: #064e3b; color: white;">
                            <span class="label opacity-50 text-white">Efficiency Node</span>
                            <span class="value text-white"><?php echo $avgRate; ?>%</span>
                            <small class="text-white opacity-75 fw-bold mt-2"><i class="fas fa-network-wired me-1"></i> SYSTEM RATE</small>
                        </div>
                    </div>
                </div>

                <div class="row g-4 mb-5">
                    <div class="col-lg-8">
                        <div class="card-prof p-4 h-100 shadow-sm border-0">
                            <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-chart-line me-2"></i>Attendance Correlation Trend</h6>
                            <div style="height: 300px;">
                                <canvas id="trendChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card-prof p-4 h-100 shadow-sm border-0">
                            <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-chart-pie me-2"></i>Leave Categories</h6>
                            <div style="height: 300px;">
                                <canvas id="leaveChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4 mb-5">
                    <div class="col-lg-7">
                        <div class="card-prof p-4 h-100 shadow-sm border-0">
                            <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-hospital-user me-2"></i>Unit Performance</h6>
                            <div style="height: 300px;">
                                <canvas id="deptChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card-prof p-4 h-100 shadow-sm border-0">
                            <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-award me-2"></i>Top Attendance Verifications</h6>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($bestAttendance as $i => $b): ?>
                                <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-4">
                                    <div class="fw-bold text-primary" style="font-size: 1.25rem;">#<?php echo $i+1;?></div>
                                    <div class="flex-grow-1">
                                        <div class="fw-bold text-dark small"><?php echo htmlspecialchars($b['name']); ?></div>
                                        <div class="text-muted" style="font-size: 0.7rem;"><?php echo htmlspecialchars($b['dept'] ?? 'General'); ?></div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-bold text-primary"><?php echo $b['days_present']; ?></div>
                                        <small class="text-muted" style="font-size: 0.6rem;">DAYS</small>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.color = '#64748b';

    // Trend Chart
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: <?php echo $monthLabels; ?>,
            datasets: [{
                label: 'Institutional Presence',
                data: <?php echo $monthData; ?>,
                borderColor: '#10b981',
                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                fill: true,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 4,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#10b981',
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, border: { display: false }, grid: { color: '#f1f5f9' } },
                x: { border: { display: false }, grid: { display: false } }
            }
        }
    });

    // Leave Chart
    new Chart(document.getElementById('leaveChart'), {
        type: 'doughnut',
        data: {
            labels: <?php echo $leaveLabels; ?>,
            datasets: [{
                data: <?php echo $leaveCounts; ?>,
                backgroundColor: ['#064e3b', '#10b981', '#059669', '#34d399', '#6ee7b7'],
                borderWidth: 0,
                hoverOffset: 10
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            cutout: '70%',
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, padding: 20, font: { size: 11, weight: '500' } } }
            }
        }
    });

    // Dept Chart
    new Chart(document.getElementById('deptChart'), {
        type: 'bar',
        data: {
            labels: <?php echo $deptLabels; ?>,
            datasets: [{
                label: 'Personnel Verified',
                data: <?php echo $deptPresent; ?>,
                backgroundColor: '#064e3b',
                borderRadius: 6
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, border: { display: false }, grid: { color: '#f1f5f9' } },
                y: { border: { display: false }, grid: { display: false } }
            }
        }
    });
    </script>
</body>
</html>
