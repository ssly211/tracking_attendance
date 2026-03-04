<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('login.php');

// ─── Fetch data for this week ─────────────────────────────────────
$weekStart = isset($_GET['week']) ? $_GET['week'] : date('Y-m-d', strtotime('monday this week'));
$weekStart = date('Y-m-d', strtotime($weekStart));
$weekEnd   = date('Y-m-d', strtotime($weekStart . ' +6 days'));

$days = [];
for ($i = 0; $i < 7; $i++) {
    $days[] = date('Y-m-d', strtotime($weekStart . " +$i days"));
}

$shifts = $pdo->query("SELECT * FROM shifts ORDER BY start_time")->fetchAll();
$staffList = $pdo->query("SELECT s.*, d.name as dept_name FROM staff s LEFT JOIN departments d ON s.department_id = d.id WHERE s.status = 'Active' ORDER BY d.name, s.first_name")->fetchAll();

// ─── Save schedule ────────────────────────────────────────────────
$success = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_schedule'])) {
    $schedules = $_POST['schedule'] ?? [];
    $saved = 0;
    foreach ($schedules as $staff_id => $date_shifts) {
        foreach ($date_shifts as $date => $shift_id) {
            if (empty($shift_id) || $shift_id == '0') {
                // Remove if exists (day off)
                $pdo->prepare("DELETE FROM weekly_schedules WHERE staff_id = ? AND schedule_date = ?")
                    ->execute([$staff_id, $date]);
            } else {
                $pdo->prepare("INSERT INTO weekly_schedules (staff_id, shift_id, schedule_date)
                               VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE shift_id = ?")
                    ->execute([$staff_id, $shift_id, $date, $shift_id]);
                $saved++;
            }
        }
    }
    logAction($_SESSION['user_id'], 'Schedule Saved', "Week: $weekStart to $weekEnd | $saved assignments");
    $success = "✅ Schedule saved successfully for the week of " . formatDate($weekStart) . ".";
}

// ─── Load existing schedules ──────────────────────────────────────
$existing = [];
try {
    $stmt = $pdo->prepare("SELECT staff_id, schedule_date, shift_id FROM weekly_schedules WHERE schedule_date BETWEEN ? AND ?");
    $stmt->execute([$weekStart, $weekEnd]);
    foreach ($stmt->fetchAll() as $row) {
        $existing[$row['staff_id']][$row['schedule_date']] = $row['shift_id'];
    }
} catch (Exception $e) {
    $error = "Database error. Please run migrate_v2.php first.";
}

$prevWeek = date('Y-m-d', strtotime($weekStart . ' -7 days'));
$nextWeek = date('Y-m-d', strtotime($weekStart . ' +7 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Schedule – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
    <style>
        .roster-table th, .roster-table td { white-space: nowrap; vertical-align: middle; }
        .roster-table select { min-width: 130px; font-size: 0.78rem; border-radius: 0.5rem; border-color: #e2e8f0; }
        .roster-table select:focus { border-color: #4f46e5; box-shadow: 0 0 0 2px rgba(79,70,229,0.15); }
        .day-header { background: #f8fafc; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; }
        .day-header.today { background: #ede9fe; color: #7c3aed; }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <?php echo adminSidebar('schedule'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <div class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Weekly Shift Schedule</h2>
                        <p class="text-muted small">Assign Morning / Afternoon / Night shifts for each staff member</p>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="btn-group shadow-sm bg-white rounded-3 p-1">
                            <a href="?week=<?php echo $prevWeek; ?>" class="btn btn-sm text-dark px-3"><i class="fas fa-chevron-left"></i> Prev</a>
                            <a href="?week=<?php echo date('Y-m-d', strtotime('monday this week')); ?>" class="btn btn-sm bg-light-purple text-dark px-3 fw-bold" style="background-color: #f5f3ff; color: #7c3aed;">This Week</a>
                            <a href="?week=<?php echo $nextWeek; ?>" class="btn btn-sm text-dark px-3">Next <i class="fas fa-chevron-right"></i></a>
                        </div>
                    </div>
                </div>

                <!-- Week banner -->
                <div class="card-prof p-4 mb-4 shadow-sm border-0 d-flex align-items-center justify-content-between">
                    <div class="fw-bold text-primary d-flex align-items-center gap-2">
                        <i class="fas fa-calendar-alt"></i>
                        Week of <?php echo date('M d, Y', strtotime($weekStart)); ?> — <?php echo date('M d, Y', strtotime($weekEnd)); ?>
                    </div>
                    <div class="d-flex gap-4 small opacity-75">
                        <span><i class="fas fa-sun text-warning"></i></span>
                        <span><i class="fas fa-cloud-sun text-warning"></i></span>
                        <span><i class="fas fa-moon text-primary"></i></span>
                    </div>
                </div>

                <?php if (!empty($staffList) && empty($error)): ?>
                <form method="POST">
                    <input type="hidden" name="week" value="<?php echo $weekStart; ?>">
                    <div class="card-prof p-0 overflow-hidden shadow-sm border-0">
                        <div class="table-responsive">
                            <table class="table table-clinical mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-4" style="min-width: 250px;">Staff Member</th>
                                        <?php foreach ($days as $day): ?>
                                        <th class="text-center <?php echo date('Y-m-d') === $day ? 'bg-light-purple' : ''; ?>" style="min-width: 130px; <?php echo date('Y-m-d') === $day ? 'background-color: #f5f3ff; color: #7c3aed;' : ''; ?>">
                                            <div class="text-uppercase" style="font-size: 0.65rem;"><?php echo date('D', strtotime($day)); ?></div>
                                            <div class="fw-bold h6 mb-0"><?php echo date('M d', strtotime($day)); ?></div>
                                        </th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $currentDept = '';
                                    foreach ($staffList as $s): 
                                        if ($s['dept_name'] !== $currentDept) {
                                            $currentDept = $s['dept_name'];
                                    ?>
                                    <tr class="bg-light bg-opacity-50">
                                        <td colspan="8" class="ps-4 py-2 small fw-bold text-muted text-uppercase tracking-wider">
                                            <i class="fas fa-bookmark me-2 opacity-50"></i><?php echo htmlspecialchars($currentDept ?? 'General'); ?>
                                        </td>
                                    </tr>
                                    <?php } ?>
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-3 py-1">
                                                <div class="avatar-sm rounded-circle bg-light-purple text-purple d-flex align-items-center justify-content-center fw-bold" style="width: 32px; height: 32px; background-color: #f5f3ff; color: #7c3aed; font-size: 0.8rem;">
                                                    <?php echo strtoupper(substr($s['first_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold small text-dark"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></div>
                                                    <div class="text-muted" style="font-size: 0.7rem;"><?php echo htmlspecialchars($s['staff_id']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <?php foreach ($days as $day): 
                                            $selected = $existing[$s['id']][$day] ?? 0;
                                        ?>
                                        <td class="text-center px-1">
                                            <select name="schedule[<?php echo $s['id']; ?>][<?php echo $day; ?>]" 
                                                    class="form-select border-light-subtle small py-2 rounded-3"
                                                    style="font-size: 0.75rem; background-color: #f9fafb;">
                                                <option value="0" <?php echo !$selected ? 'selected' : ''; ?>>— Off —</option>
                                                <?php foreach ($shifts as $sh): ?>
                                                <option value="<?php echo $sh['id']; ?>" <?php echo $selected == $sh['id'] ? 'selected' : ''; ?>>
                                                    <?php echo $sh['name']; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-5">
                        <button type="submit" name="save_schedule" class="btn btn-clinical px-5 py-3 rounded-3 shadow-lg">
                            <i class="fas fa-save me-2"></i> Save Schedule
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function styleSelect(el) {
            const v = el.value;
            if (v == '1') { el.style.background='#fffbeb'; el.style.color='#d97706'; el.style.borderColor='#fce96a'; }
            else if (v == '2') { el.style.background='#eff6ff'; el.style.color='#3b82f6'; el.style.borderColor='#bfdbfe'; }
            else if (v == '3') { el.style.background='#f5f3ff'; el.style.color='#7c3aed'; el.style.borderColor='#ddd6fe'; }
            else { el.style.background=''; el.style.color='#94a3b8'; el.style.borderColor=''; }
        }
    </script>
</body>
</html>
