<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action']);
    $user_id = $_SESSION['user_id'];
    $today = date('Y-m-d');
    $now = date('Y-m-d H:i:s');

    if ($action === 'checkin') {
        // Determine Shift based on current time
        $currentTime = date('H:i:s');
        $stmt = $pdo->query("SELECT * FROM shifts");
        $shifts = $stmt->fetchAll();
        $assigned_shift_id = 1; // Default to Morning

        foreach ($shifts as $shift) {
            if ($currentTime >= $shift['start_time'] && $currentTime <= $shift['end_time']) {
                $assigned_shift_id = $shift['id'];
                break;
            }
        }

        // Check if already checked in
        $stmt = $pdo->prepare("SELECT id FROM attendance WHERE staff_id = ? AND date = ?");
        $stmt->execute([$user_id, $today]);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO attendance (staff_id, shift_id, date, check_in, status) VALUES (?, ?, ?, ?, 'Present')");
            $stmt->execute([$user_id, $assigned_shift_id, $today, $now]);
        
            $stmt = $pdo->prepare("SELECT phone_number FROM staff WHERE id = ?");
            $stmt->execute([$user_id]);
            $phone = $stmt->fetchColumn();
            if ($phone) {
                sendSMS($phone, "Hello " . $_SESSION['name'] . ", you have successfully CHECKED IN at " . formatTime($now) . ". Have a great shift!");
            }
            
            logAction($user_id, 'Check-in', 'User checked in via manual panel');
            redirect('staff_dashboard.php?success=Institutional check-in verified successfully.');
        } else {
            redirect('staff_dashboard.php?error=You have already recorded a check-in for this cycle.');
        }
    } elseif ($action === 'checkout') {
        $stmt = $pdo->prepare("UPDATE attendance SET check_out = ? WHERE staff_id = ? AND date = ? AND check_out IS NULL");
        if ($stmt->execute([$now, $user_id, $today]) && $stmt->rowCount() > 0) {
            $stmt = $pdo->prepare("SELECT phone_number FROM staff WHERE id = ?");
            $stmt->execute([$user_id]);
            $phone = $stmt->fetchColumn();
            if ($phone) {
                sendSMS($phone, "Hello " . $_SESSION['name'] . ", you have successfully CHECKED OUT at " . formatTime($now) . ". Thank you for your service!");
            }
            
            logAction($user_id, 'Check-out', 'User checked out via manual panel');
            redirect('staff_dashboard.php?success=Shift completion verified. Have a good rest!');
        } else {
            redirect('staff_dashboard.php?error=Unable to verify check-out. Ensure you have an active session for today.');
        }
    }
}

redirect('index.php');
?>
