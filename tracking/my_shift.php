<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

$user_id = $_SESSION['user_id'];

// Get today's shift
$todayShift = getCurrentShiftForStaff($user_id);

// Get 4-week schedule
$weeks = [];
for ($w = 0; $w < 4; $w++) {
    $ws = date('Y-m-d', strtotime("monday this week +{$w} weeks"));
    $schedule = getWeeklyScheduleForStaff($user_id, $ws);
    if (!empty($schedule)) {
        $weeks[$ws] = $schedule;
    }
}

// My next 7 scheduled days
$stmt = $pdo->prepare("SELECT ws.schedule_date, sh.name as shift_name, sh.start_time, sh.end_time
                       FROM weekly_schedules ws
                       JOIN shifts sh ON ws.shift_id = sh.id
                       WHERE ws.staff_id = ? AND ws.schedule_date >= CURDATE()
                       ORDER BY ws.schedule_date ASC LIMIT 14");
$stmt->execute([$user_id]);
$upcoming = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Duty Rotations – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="row g-0">
        <!-- Sidebar -->
        <?php echo staffSidebar('schedule'); ?>

        <!-- Main Content -->
        <div class="col-md-9 col-lg-10 main-content-prof">
            <header class="d-flex justify-content-between align-items-center mb-5">
                <div>
                    <h2 class="fw-bold text-dark mb-1">My Shift Schedule</h2>
                    <p class="text-muted small mb-0">Institutional duty cycles and upcoming rotations</p>
                </div>
            </header>

            <!-- Today's Shift Banner -->
            <?php if ($todayShift): ?>
            <div class="card-prof p-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #064e3b, #065f46); color: white;">
                <div class="d-flex align-items-center gap-4">
                    <div class="avatar-lg bg-white bg-opacity-20 rounded-circle d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; font-size: 2.5rem;">
                        <?php echo strtolower($todayShift['shift_name'])==='morning' ? '☀️' : (strtolower($todayShift['shift_name'])==='afternoon' ? '🌤️' : '🌙'); ?>
                    </div>
                    <div>
                        <div class="text-white opacity-75 small fw-bold text-uppercase mb-1">ACTIVE DUTY TODAY</div>
                        <h3 class="fw-bold mb-1"><?php echo htmlspecialchars($todayShift['shift_name']); ?> Shift</h3>
                        <div class="fw-medium opacity-90"><?php echo formatTime($todayShift['start_time']); ?> – <?php echo formatTime($todayShift['end_time']); ?></div>
                    </div>
                    <div class="ms-auto">
                        <a href="clinic_qr.php" class="btn btn-emerald px-4 py-2 rounded-pill fw-bold" style="background: #10b981; color: #064e3b; border: none;">
                            <i class="fas fa-qrcode me-2"></i>Access QR Token
                        </a>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="card-prof p-5 mb-4 text-center border-0 shadow-sm bg-light">
                <i class="fas fa-calendar-times fa-3x mb-3 text-muted opacity-25 d-block"></i>
                <h5 class="fw-bold text-dark">No Duty Assigned Today</h5>
                <p class="text-muted mb-0">You are currently off-rotation. Enjoy your rest!</p>
            </div>
            <?php endif; ?>

            <div class="row g-4 mb-5">
                <!-- Upcoming Schedule -->
                <div class="col-lg-8">
                    <div class="card-prof p-4 h-100 border-0 shadow-sm">
                        <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-calendar-alt me-2"></i>Upcoming Rotations</h6>
                        <?php if (!empty($upcoming)): ?>
                        <div class="row g-3">
                            <?php foreach ($upcoming as $day): ?>
                            <?php $isToday = $day['schedule_date'] === date('Y-m-d'); ?>
                            <div class="col-md-6">
                                <div class="p-3 rounded-4 border <?php echo $isToday ? 'border-primary bg-light-primary' : 'bg-white'; ?>" 
                                     style="<?php echo $isToday ? 'border-color: #10b981 !important; background-color: #ecfdf5;' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="small fw-bold text-uppercase opacity-50"><?php echo date('D, M d', strtotime($day['schedule_date'])); ?></span>
                                        <?php if ($isToday): ?><span class="badge bg-emerald" style="background: #10b981;">CURRENT</span><?php endif; ?>
                                    </div>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($day['shift_name']); ?> Shift</div>
                                    <div class="small text-muted"><?php echo formatTime($day['start_time']); ?> – <?php echo formatTime($day['end_time']); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5 opacity-25">
                            <i class="fas fa-calendar-plus fa-3x mb-3 d-block"></i>
                            <p>No upcoming rotations found.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Shift Legend -->
                <div class="col-lg-4">
                    <div class="card-prof p-4 h-100 border-0 shadow-sm">
                        <h6 class="fw-bold mb-4 text-primary"><i class="fas fa-info-circle me-2"></i>Institutional Cycles</h6>
                        <div class="d-flex flex-column gap-3">
                            <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-4">
                                <span style="font-size: 1.5rem;">☀️</span>
                                <div>
                                    <div class="fw-bold text-dark small">Morning Shift</div>
                                    <div class="text-muted" style="font-size: 0.7rem;">06:00 AM – 02:00 PM</div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-4">
                                <span style="font-size: 1.5rem;">🌤️</span>
                                <div>
                                    <div class="fw-bold text-dark small">Afternoon Shift</div>
                                    <div class="text-muted" style="font-size: 0.7rem;">02:00 PM – 10:00 PM</div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-4">
                                <span style="font-size: 1.5rem;">🌙</span>
                                <div>
                                    <div class="fw-bold text-dark small">Night Shift</div>
                                    <div class="text-muted" style="font-size: 0.7rem;">10:00 PM – 06:00 AM</div>
                                </div>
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
