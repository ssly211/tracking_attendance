<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

$user_id = $_SESSION['user_id'];
$history = $pdo->prepare("SELECT a.*, sh.name as shift_name 
                         FROM attendance a 
                         JOIN shifts sh ON a.shift_id = sh.id 
                         WHERE a.staff_id = ? 
                         ORDER BY a.date DESC");
$history->execute([$user_id]);
$records = $history->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance History – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="row g-0">
        <!-- Sidebar -->
        <?php echo staffSidebar('attendance'); ?>

        <!-- Main Content -->
        <div class="col-md-9 col-lg-10 main-content-prof">
            <header class="d-flex justify-content-between align-items-center mb-5">
                <div>
                    <h2 class="fw-bold text-dark mb-1">My Attendance History</h2>
                    <p class="text-muted small mb-0">Personal institutional logs and verification status</p>
                </div>
            </header>

            <div class="card-prof border-0 shadow-sm overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-prof mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Shift</th>
                                <th>Check-In</th>
                                <th>Check-Out</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $r): ?>
                            <tr>
                                <td class="fw-bold text-dark"><?php echo formatDate($r['date']); ?></td>
                                <td><span class="badge bg-light text-dark border"><?php echo $r['shift_name']; ?></span></td>
                                <td><?php echo $r['check_in'] ? formatTime($r['check_in']) : '<span class="text-muted opacity-50">---</span>'; ?></td>
                                <td><?php echo $r['check_out'] ? formatTime($r['check_out']) : '<span class="text-muted opacity-50">---</span>'; ?></td>
                                <td>
                                    <?php if ($r['status'] == 'Present'): ?>
                                        <span class="badge bg-emerald text-white" style="background: #10b981;">Present</span>
                                    <?php elseif ($r['status'] == 'Late'): ?>
                                        <span class="badge bg-warning text-dark">Late</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger text-white">Absent</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($records)): ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted">No attendance nodes found in history.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
