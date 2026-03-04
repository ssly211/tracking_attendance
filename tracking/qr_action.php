<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = "qr_action.php?" . http_build_query($_GET);
    redirect('login.php');
}

$user_id = $_SESSION['user_id']; // Logged-in user ID
$token   = $_GET['token'] ?? '';
$uid     = (int)($_GET['uid'] ?? 0); // Staff ID from QR code, if applicable

// ─── Validate token ───────────────────────────────────────────────
$error = null;
$msg   = null;
$action_done = '';
$attendance_target_user_id = $user_id; // Default to the currently logged-in user

$is_token_valid = false;

if ($token === 'general') {
    // General QR code for the logged-in user
    $is_token_valid = true;
    // attendance_target_user_id remains $user_id
} elseif (!empty($token) && $uid > 0) {
    // Staff-specific QR code
    // Check if the token matches and is not expired for the given staff ID
    $stmt = $pdo->prepare("SELECT id FROM staff WHERE id = ? AND qr_token = ? AND qr_expires > NOW()");
    $stmt->execute([$uid, $token]);
    $staff_member = $stmt->fetch();

    if ($staff_member) {
        $is_token_valid = true;
        $attendance_target_user_id = $uid; // Set target user to the one from the QR code
    } else {
        $error = "❌ Invalid or Expired Staff QR Code.";
    }
} else {
    $error = "❌ Invalid QR Code. This scanner is not recognized.";
}


if (!$is_token_valid) {
    // Error message already set by validation logic
} else {
    // ─── Valid scan: process attendance ────────
    $today = date('Y-m-d');
    $now   = date('Y-m-d H:i:s');
    $ip    = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ua    = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200);

    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE staff_id = ? AND date = ?");
    $stmt->execute([$attendance_target_user_id, $today]);
    $attendance = $stmt->fetch();

    if (!$attendance) {
        // ─── Check-In ─────────────────────────────────
        $currentTime = date('H:i:s');

        // Determine shift
        $assigned_shift_id = 1;
        $assigned_shift = null;
        $shifts = $pdo->query("SELECT * FROM shifts")->fetchAll();
        foreach ($shifts as $shift) {
            if ($currentTime >= $shift['start_time'] && $currentTime < $shift['end_time']) {
                $assigned_shift_id = $shift['id'];
                $assigned_shift = $shift;
                break;
            }
        }
        if (!$assigned_shift) $assigned_shift = $shifts[0] ?? null;

        // Check lateness (>15 min grace period after shift start)
        $is_late = 0;
        $status  = 'Present';
        if ($assigned_shift) {
            $shift_start_plus  = strtotime(date('Y-m-d') . ' ' . $assigned_shift['start_time']) + (15 * 60);
            if (time() > $shift_start_plus) {
                $is_late = 1;
                $status  = 'Late';
            }
        }

        $stmt = $pdo->prepare("INSERT INTO attendance (staff_id, shift_id, date, check_in, status, ip_address, device_info, is_late) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$attendance_target_user_id, $assigned_shift_id, $today, $now, $status, $ip, $ua, $is_late]);

        $stmt = $pdo->prepare("SELECT phone_number, name FROM staff WHERE id = ?");
        $stmt->execute([$attendance_target_user_id]);
        $staff_info = $stmt->fetch();
        $phone = $staff_info['phone_number'] ?? null;
        $staff_name = $staff_info['name'] ?? 'Staff';

        if ($phone) sendSMS($phone, "[St. Theresa's] Check-in SUCCESS at " . formatTime($now) . ". Status: $status.");

        if ($is_late) {
            createNotification(null, "⏰ {$staff_name} checked in LATE at " . formatTime($now) . " for shift.", 'late', $attendance_target_user_id);
        }
        logAction($attendance_target_user_id, 'General QR Check-in', "IP: $ip | Status: $status");
        $msg = "✅ Checked In Successfully!";
        $action_done = 'checkin';

    } elseif ($attendance['check_in'] && !$attendance['check_out']) {
        // ─── Check-Out ────────────────────────────────
        $pdo->prepare("UPDATE attendance SET check_out = ?, ip_address = ?, device_info = ? WHERE id = ?")
            ->execute([$now, $ip, $ua, $attendance['id']]);

        $stmt = $pdo->prepare("SELECT phone_number FROM staff WHERE id = ?");
        $stmt->execute([$attendance_target_user_id]);
        $phone = $stmt->fetchColumn();
        if ($phone) sendSMS($phone, "[St. Theresa's] Check-out SUCCESS at " . formatTime($now) . ". Have a good rest!");

        logAction($attendance_target_user_id, 'General QR Check-out', "IP: $ip");
        $msg = "🌙 Checked Out Successfully!";
        $action_done = 'checkout';

    } else {
        // Already completed today
        $msg = "ℹ️ You have already completed your attendance for today.";
        $action_done = 'done';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Attendance – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #064e3b 0%, #022c22 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: 'Inter', sans-serif; padding: 1rem; }
        .result-card { background: white; border-radius: 2.5rem; padding: 2.5rem 2rem; text-align: center; max-width: 420px; width: 100%; box-shadow: 0 25px 60px rgba(0,0,0,0.5); }
        .icon-circle { width: 90px; height: 90px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; margin: 0 auto 1.5rem; }
        .btn-dash { background: #10b981; color: white; border: none; border-radius: 0.75rem; padding: 0.75rem 2rem; font-weight: 600; width: 100%; margin-top: 1rem; transition: all 0.2s; }
        .btn-dash:hover { background: #059669; transform: translateY(-2px); }
        .time-badge { background: #ecfdf5; border-radius: 0.75rem; padding: 0.5rem 1rem; font-size: 0.85rem; font-weight: 700; color: #065f46; display: inline-block; margin-top: 0.75rem; }
    </style>
</head>
<body>
    <div class="result-card">
        <div class="mb-2" style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:1px;">St. Theresa's Health Center</div>
        <div class="mb-4" style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:1px;">Verified Attendance Node</div>

        <?php if ($error): ?>
            <div class="icon-circle" style="background:#fee2e2;color:#ef4444;"><i class="fas fa-times-circle"></i></div>
            <h4 class="fw-bold mb-2" style="color:#1e293b;">Verification Failed</h4>
            <p style="color:#64748b;font-size:0.9rem;"><?php echo htmlspecialchars($error); ?></p>
        <?php elseif ($action_done === 'checkin'): ?>
            <div class="icon-circle" style="background:#ecfdf5;color:#10b981;"><i class="fas fa-sign-in-alt"></i></div>
            <h4 class="fw-bold mb-1" style="color:#1e293b;"><?php echo $msg; ?></h4>
            <p style="color:#64748b;font-size:0.9rem;">Your presence has been logged in the system.</p>
            <div class="time-badge"><i class="fas fa-clock me-2"></i><?php echo date('h:i A'); ?> — <?php echo date('D, M d'); ?></div>
        <?php elseif ($action_done === 'checkout'): ?>
            <div class="icon-circle" style="background:#064e3b;color:white;"><i class="fas fa-moon"></i></div>
            <h4 class="fw-bold mb-1" style="color:#1e293b;"><?php echo $msg; ?></h4>
            <p style="color:#64748b;font-size:0.9rem;">Duty session completed. Have a safe rest!</p>
            <div class="time-badge"><i class="fas fa-clock me-2"></i><?php echo date('h:i A'); ?> — <?php echo date('D, M d'); ?></div>
        <?php else: ?>
            <div class="icon-circle" style="background:#f3f4f6;color:#6b7280;"><i class="fas fa-info-circle"></i></div>
            <h4 class="fw-bold mb-2" style="color:#1e293b;">Already Logged</h4>
            <p style="color:#64748b;font-size:0.9rem;"><?php echo htmlspecialchars($msg ?? ''); ?></p>
        <?php endif; ?>

        <a href="<?php echo isAdmin() ? 'admin_dashboard.php' : 'staff_dashboard.php'; ?>" class="btn-dash text-decoration-none d-block">
            <i class="fas fa-th-large me-2"></i>Institutional Portal
        </a>
    </div>
</body>
</html>
