<?php
require_once 'config.php';

/**
 * Redirect to a specific page
 */
function redirect($path) {
    // Handle both full URLs and relative paths
    if (strpos($path, 'http') === 0) {
        header("Location: " . $path);
    } else {
        header("Location: " . BASE_URL . $path);
    }
    exit();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Check if user has a specific role
 */
function hasRole($role_name) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role_name;
}

/**
 * Check if user is Admin
 */
function isAdmin() {
    return hasRole('Admin');
}

/**
 * Clean input data
 */
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

/**
 * Format date
 */
function formatDate($date) {
    if (!$date) return '—';
    return date('M d, Y', strtotime($date));
}

/**
 * Format time
 */
function formatTime($time) {
    if (!$time) return '—';
    return date('h:i A', strtotime($time));
}

/**
 * Calculate attendance percentage for a staff member
 */
function calculateAttendancePercentage($staff_id, $month, $year) {
    global $pdo;
    $total_days = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE staff_id = ? AND MONTH(date) = ? AND YEAR(date) = ? AND status IN ('Present','Late')");
    $stmt->execute([$staff_id, $month, $year]);
    $present_days = $stmt->fetchColumn();
    return ($total_days > 0) ? round(($present_days / $total_days) * 100, 1) : 0;
}

/**
 * Generate a unique QR token for a staff member (expires in $minutes minutes)
 */
function generateQrToken($staff_db_id, $minutes = 5) {
    global $pdo;
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime("+{$minutes} minutes"));
    
    try {
        $stmt = $pdo->prepare("UPDATE staff SET qr_token = ?, qr_expires = ? WHERE id = ?");
        $stmt->execute([$token, $expires, $staff_db_id]);
    } catch (Exception $e) {
        // qr_token column may not exist yet
        return null;
    }
    
    return $token;
}

/**
 * Get QR image URL for a given token
 */
function getQrImageUrl($token, $staff_db_id) {
    $actionUrl = BASE_URL . "qr_action.php?token=" . urlencode($token) . "&uid=" . $staff_db_id;
    return "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($actionUrl);
}

/**
 * Create a notification
 */
function createNotification($user_id, $message, $type = 'system', $related_id = null) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, message, type, related_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $message, $type, $related_id]);
    } catch (Exception $e) {
        // Table may not exist yet
    }
}

/**
 * Get unread notification count for admin (user_id = NULL means all admins)
 */
function getUnreadNotificationCount() {
    global $pdo;
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0 AND (user_id IS NULL OR user_id IN (SELECT id FROM staff WHERE role_id = 1))")->fetchColumn();
        return (int)$count;
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Process leave return alerts
 * Call this on page load or via scheduled check
 */
function processLeaveAlerts() {
    global $pdo;
    try {
        // 2 days before return
        $stmt = $pdo->query("SELECT lr.id, lr.staff_id, lr.end_date, s.first_name, s.last_name 
                             FROM leave_requests lr 
                             JOIN staff s ON lr.staff_id = s.id 
                             WHERE lr.status = 'Approved' 
                             AND lr.return_alert_sent = 0 
                             AND DATE(lr.end_date) = DATE_ADD(CURDATE(), INTERVAL 2 DAY)");
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $msg = "Reminder: {$row['first_name']} {$row['last_name']}'s leave ends on " . formatDate($row['end_date']) . ". They return in 2 days.";
            createNotification(null, $msg, 'leave_return', $row['id']);
            $pdo->prepare("UPDATE leave_requests SET return_alert_sent = 1 WHERE id = ?")->execute([$row['id']]);
        }

        // Return date today
        $stmt2 = $pdo->query("SELECT lr.id, lr.staff_id, s.first_name, s.last_name 
                              FROM leave_requests lr 
                              JOIN staff s ON lr.staff_id = s.id 
                              WHERE lr.status = 'Approved' 
                              AND DATE(lr.end_date) = CURDATE()
                              AND lr.return_alert_sent < 2");
        $rows2 = $stmt2->fetchAll();
        foreach ($rows2 as $row) {
            $msg = "Today is the last day of leave for {$row['first_name']} {$row['last_name']}. Expected to report tomorrow.";
            createNotification(null, $msg, 'leave_return', $row['id']);
            $pdo->prepare("UPDATE leave_requests SET return_alert_sent = 2 WHERE id = ?")->execute([$row['id']]);
        }
    } catch (Exception $e) {
        // Silent fail if tables not yet migrated
    }
}

/**
 * Check for absentees and create notifications
 * Staff who have a shift today but no check-in after 30 minutes
 */
function processAbsenteeAlerts() {
    global $pdo;
    try {
        $today = date('Y-m-d');
        $now = date('H:i:s');

        // Find staff with schedule today and no attendance
        $stmt = $pdo->prepare("SELECT ws.staff_id, s.first_name, s.last_name, sh.name as shift_name, sh.start_time
                               FROM weekly_schedules ws
                               JOIN staff s ON ws.staff_id = s.id
                               JOIN shifts sh ON ws.shift_id = sh.id
                               WHERE ws.schedule_date = ?
                               AND s.status = 'Active'
                               AND NOT EXISTS (
                                   SELECT 1 FROM attendance a WHERE a.staff_id = ws.staff_id AND a.date = ?
                               )
                               AND TIMEDIFF(?, sh.start_time) > '00:30:00'");
        $stmt->execute([$today, $today, $now]);
        $absentees = $stmt->fetchAll();

        foreach ($absentees as $a) {
            // Check if notification already sent today for this staff
            $exists = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE type = 'absentee' AND related_id = ? AND DATE(created_at) = CURDATE()");
            $exists->execute([$a['staff_id']]);
            if ($exists->fetchColumn() == 0) {
                $msg = "⚠️ ALERT: {$a['first_name']} {$a['last_name']} has NOT reported for {$a['shift_name']} shift (started at " . formatTime($a['start_time']) . ").";
                createNotification(null, $msg, 'absentee', $a['staff_id']);
            }
        }
    } catch (Exception $e) {
        // Silent fail
    }
}

/**
 * Send SMS notification via Hubtel Gateway
 */
function sendSMS($to, $message) {
    if (empty($to)) return false;
    
    // Log start
    $timestamp = date('Y-m-d H:i:s');
    $logFile = dirname(__DIR__) . '/sms_log.txt';

    if (!SMS_ENABLED) {
        $log = "$timestamp | [MOCK SMS] TO: $to | MSG: $message\n";
        file_put_contents($logFile, $log, FILE_APPEND);
        return true;
    }

    // Hubtel SMS Gateway Endpoint
    $url = "https://smsc.hubtel.com/v1/messages/send";
    
    // Format number (assume Ghana if no +)
    if (strpos($to, '+') !== 0) {
        if (strpos($to, '0') === 0) {
            $to = '233' . substr($to, 1);
        } elseif (strlen($to) === 9) {
            $to = '233' . $to;
        }
    }

    $params = [
        'From' => HUBTEL_SENDER_ID,
        'To' => $to,
        'Content' => $message,
        'RegisteredDelivery' => 'true'
    ];

    $query = http_build_query($params);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url . '?' . $query);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    // Basic Authentication Header
    $auth = base64_encode(HUBTEL_CLIENT_ID . ":" . HUBTEL_CLIENT_SECRET);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Basic $auth",
        "Content-Type: application/json"
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $status = ($httpCode == 200 || $httpCode == 201) ? "SUCCESS" : "FAILED ($httpCode)";
    $log = "$timestamp | [HUBTEL] $status | TO: $to | RESP: $response\n";
    file_put_contents($logFile, $log, FILE_APPEND);

    return $status === "SUCCESS";
}

/**
 * Log action to audit logs
 */
function logAction($user_id, $action, $details = null) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $action, $details]);
    } catch (Exception $e) {
        // Silent fail
    }
}

/**
 * Get current shift for a staff member
 */
function getCurrentShiftForStaff($staff_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT sh.name as shift_name, sh.start_time, sh.end_time 
                               FROM weekly_schedules ws 
                               JOIN shifts sh ON ws.shift_id = sh.id 
                               WHERE ws.staff_id = ? AND ws.schedule_date = CURDATE()");
        $stmt->execute([$staff_id]);
        return $stmt->fetch();
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Get staff's shift for this week (Mon-Sun)
 */
function getWeeklyScheduleForStaff($staff_id, $week_start = null) {
    global $pdo;
    if (!$week_start) {
        $week_start = date('Y-m-d', strtotime('monday this week'));
    }
    $week_end = date('Y-m-d', strtotime($week_start . ' +6 days'));
    
    try {
        $stmt = $pdo->prepare("SELECT ws.schedule_date, sh.name as shift_name, sh.start_time, sh.end_time
                               FROM weekly_schedules ws
                               JOIN shifts sh ON ws.shift_id = sh.id
                               WHERE ws.staff_id = ? AND ws.schedule_date BETWEEN ? AND ?
                               ORDER BY ws.schedule_date ASC");
        $stmt->execute([$staff_id, $week_start, $week_end]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Admin sidebar HTML component (Green Clinical Theme)
 * Usage: echo adminSidebar('manage_staff');
 */
function adminSidebar($activePage = '') {
    global $pdo;
    $notifCount = getUnreadNotificationCount();
    $pendingLeaves = 0;
    try {
        $pendingLeaves = (int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'")->fetchColumn();
    } catch (Exception $e) {}

    $nbadge = $notifCount > 0 ? '<span class="badge bg-danger rounded-pill ms-2" style="font-size: 0.6rem;">' . $notifCount . '</span>' : '';
    $lbadge = $pendingLeaves > 0 ? '<span class="badge bg-warning text-dark rounded-pill ms-2" style="font-size: 0.6rem;">' . $pendingLeaves . '</span>' : '';

    $userName = $_SESSION['name'] ?? 'User';
    $userInitial = strtoupper(substr($userName, 0, 1));
    $userRole = $_SESSION['role'] ?? 'Staff';

    $html = '
    <div class="col-md-3 col-lg-2 sidebar-prof d-none d-md-block d-flex flex-column" style="background-color: #064e3b; min-height: 100vh; position: sticky; top: 0;">
        <div class="mb-4 pt-4 px-3 d-flex align-items-center gap-2">
            <div class="bg-white p-1 rounded-2 shadow-sm">
                <img src="img/logo.jpg" alt="Logo" style="width: 28px;">
            </div>
            <div>
                <h6 class="fw-bold text-white mb-0" style="font-size: 0.9rem;">St. Theresa\'s</h6>
                <small class="text-white opacity-50 text-uppercase fw-bold" style="font-size: 0.55rem; letter-spacing: 0.05em;">Health Center</small>
            </div>
        </div>

        <div class="flex-grow-1 overflow-auto px-3">
            <div class="nav-section-title">Core Navigation</div>
            <ul class="nav flex-column mb-4">
                <li class="nav-item"><a href="admin_dashboard.php" class="nav-link'.($activePage == 'dashboard' ? ' active' : '').'"><i class="fas fa-th-large"></i> Dashboard</a></li>
                <li class="nav-item"><a href="manage_staff.php" class="nav-link'.($activePage == 'staff' ? ' active' : '').'"><i class="fas fa-users"></i> Staff Directory</a></li>
                <li class="nav-item"><a href="shift_schedule.php" class="nav-link'.($activePage == 'schedule' ? ' active' : '').'"><i class="fas fa-calendar-alt"></i> Shift Schedule</a></li>
            </ul>

            <div class="nav-section-title">Management</div>
            <ul class="nav flex-column mb-4">
                <li class="nav-item"><a href="manage_leaves.php" class="nav-link'.($activePage == 'leaves' ? ' active' : '').'"><i class="fas fa-file-alt"></i> Leave Requests '.$lbadge.'</a></li>
                <li class="nav-item"><a href="attendance_log.php" class="nav-link'.($activePage == 'attendance' ? ' active' : '').'"><i class="fas fa-clock"></i> Attendance Log</a></li>
                <li class="nav-item"><a href="notifications.php" class="nav-link'.($activePage == 'notifications' ? ' active' : '').'"><i class="fas fa-bell"></i> Notifications '.$nbadge.'</a></li>
            </ul>

            <div class="nav-section-title">System</div>
            <ul class="nav flex-column">
                <li class="nav-item"><a href="clinic_qr.php" class="nav-link'.($activePage == 'qr' ? ' active' : '').'"><i class="fas fa-qrcode"></i> Clinic QR Portal</a></li>
                <li class="nav-item"><a href="reports.php" class="nav-link'.($activePage == 'reports' ? ' active' : '').'"><i class="fas fa-chart-pie"></i> Analytics Reports</a></li>
            </ul>
        </div>

        <div class="p-3 mt-auto">
            <div class="bg-white rounded-4 p-3 shadow-sm d-flex align-items-center gap-3">
                <div class="avatar-sm rounded-circle bg-emerald text-dark d-flex align-items-center justify-content-center fw-bold" style="width: 35px; height: 35px; flex-shrink: 0; background-color: #10b981;">
                    '.$userInitial.'
                </div>
                <div class="flex-grow-1 overflow-hidden">
                    <div class="fw-bold text-dark small text-truncate">'.$userName.'</div>
                    <a href="logout.php" class="text-danger x-small fw-bold text-decoration-none" style="font-size: 0.7rem;"><i class="fas fa-power-off me-1"></i> Sign Out</a>
                </div>
            </div>
        </div>
    </div>';

    return $html;
}

/**
 * Staff sidebar HTML component (Green Clinical Theme)
 * Usage: echo staffSidebar('dashboard');
 */
function staffSidebar($activePage = '') {
    global $pdo;
    $me = $pdo->prepare("SELECT s.*, r.name as role_name, d.name as dept_name FROM staff s JOIN roles r ON s.role_id = r.id LEFT JOIN departments d ON s.department_id = d.id WHERE s.id=?");
    $me->execute([$_SESSION['user_id']]);
    $me = $me->fetch();

    $userName = $_SESSION['name'] ?? 'User';
    $userInitial = strtoupper(substr($userName, 0, 1));
    $userRole = $me['role_name'] ?? 'Medical Staff';

    $html = '
    <div class="col-md-3 col-lg-2 sidebar-prof d-none d-md-block d-flex flex-column" style="background-color: #064e3b; min-height: 100vh; position: sticky; top: 0;">
        <div class="mb-4 pt-4 px-3 d-flex align-items-center gap-2">
            <div class="bg-white p-1 rounded-2 shadow-sm">
                <img src="img/logo.jpg" alt="Logo" style="width: 28px;">
            </div>
            <div>
                <h6 class="fw-bold text-white mb-0" style="font-size: 0.9rem;">St. Theresa\'s</h6>
                <small class="text-white opacity-50 text-uppercase fw-bold" style="font-size: 0.55rem; letter-spacing: 0.05em;">Staff Portal</small>
            </div>
        </div>

        <div class="flex-grow-1 overflow-auto px-3">
            <div class="nav-section-title">Core Navigation</div>
            <ul class="nav flex-column mb-4">
                <li class="nav-item"><a href="staff_dashboard.php" class="nav-link'.($activePage == 'dashboard' ? ' active' : '').'"><i class="fas fa-th-large"></i> Dashboard</a></li>
                <li class="nav-item"><a href="my_attendance.php" class="nav-link'.($activePage == 'attendance' ? ' active' : '').'"><i class="fas fa-user-clock"></i> Attendance Logs</a></li>
                <li class="nav-item"><a href="my_shift.php" class="nav-link'.($activePage == 'schedule' ? ' active' : '').'"><i class="fas fa-calendar-alt"></i> Duty Rotations</a></li>
            </ul>

            <div class="nav-section-title">Professional Tools</div>
            <ul class="nav flex-column mb-4">
                <li class="nav-item"><a href="apply_leave.php" class="nav-link'.($activePage == 'leaves' ? ' active' : '').'"><i class="fas fa-calendar-plus"></i> Request Leave</a></li>
                <li class="nav-item"><a href="clinic_qr.php" class="nav-link'.($activePage == 'qr' ? ' active' : '').'"><i class="fas fa-qrcode"></i> Access Node</a></li>
            </ul>

            <div class="nav-section-title">Internal Security</div>
            <ul class="nav flex-column">
                <li class="nav-item"><a href="logout.php" class="nav-link text-danger opacity-75"><i class="fas fa-power-off"></i> Sign Out</a></li>
            </ul>
        </div>

        <div class="p-3 mt-auto">
            <div class="bg-white rounded-4 p-3 shadow-sm d-flex align-items-center gap-3">
                <div class="avatar-sm rounded-circle bg-emerald text-dark d-flex align-items-center justify-content-center fw-bold" style="width: 35px; height: 35px; flex-shrink: 0; background-color: #10b981;">
                    '.$userInitial.'
                </div>
                <div class="flex-grow-1 overflow-hidden">
                    <div class="fw-bold text-dark small text-truncate">'.$userName.'</div>
                    <small class="text-muted x-small d-block" style="font-size: 0.65rem;">'.$userRole.'</small>
                </div>
            </div>
        </div>
    </div>';

    return $html;
}
