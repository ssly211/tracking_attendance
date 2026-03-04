<?php
/**
 * migrate_v2.php — Safe database migration for St. Theresa's Tracking System
 * Run once at: http://localhost/tracking/migrate_v2.php
 * Safe to run multiple times (uses IF NOT EXISTS / column checks).
 */
require_once 'includes/config.php';

$results = [];
$errors  = [];

function runSQL($pdo, $label, $sql) {
    global $results, $errors;
    try {
        $pdo->exec($sql);
        $results[] = "✅ $label";
    } catch (PDOException $e) {
        $errors[] = "⚠️ $label: " . $e->getMessage();
    }
}

// ─── 1. notifications table ───────────────────────────────────────
runSQL($pdo, 'Create notifications table', "
CREATE TABLE IF NOT EXISTS `notifications` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT DEFAULT NULL COMMENT 'NULL = broadcast to all admins',
  `message`    TEXT NOT NULL,
  `type`       VARCHAR(50) DEFAULT 'system',
  `related_id` INT DEFAULT NULL,
  `is_read`    TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_read (`user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// ─── 2. weekly_schedules table ────────────────────────────────────
runSQL($pdo, 'Create weekly_schedules table', "
CREATE TABLE IF NOT EXISTS `weekly_schedules` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id`      INT NOT NULL,
  `shift_id`      INT NOT NULL,
  `schedule_date` DATE NOT NULL,
  `created_at`    DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_staff_date (`staff_id`, `schedule_date`),
  INDEX idx_date (`schedule_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// ─── 3. staff columns ─────────────────────────────────────────────
$staffCols = $pdo->query("SHOW COLUMNS FROM staff")->fetchAll(PDO::FETCH_COLUMN);
$toAdd = [
    'qr_token'   => "ALTER TABLE `staff` ADD COLUMN `qr_token`   VARCHAR(128) DEFAULT NULL",
    'qr_expires' => "ALTER TABLE `staff` ADD COLUMN `qr_expires`  DATETIME DEFAULT NULL",
];
foreach ($toAdd as $col => $sql) {
    if (!in_array($col, $staffCols)) {
        runSQL($pdo, "Add staff.$col", $sql);
    } else {
        $results[] = "✔️ staff.$col already exists";
    }
}

// ─── 4. attendance columns ────────────────────────────────────────
$attCols = $pdo->query("SHOW COLUMNS FROM attendance")->fetchAll(PDO::FETCH_COLUMN);
$attAdd  = [
    'shift_id'   => "ALTER TABLE `attendance` ADD COLUMN `shift_id`   INT DEFAULT NULL",
    'is_late'    => "ALTER TABLE `attendance` ADD COLUMN `is_late`    TINYINT(1) DEFAULT 0",
    'ip_address' => "ALTER TABLE `attendance` ADD COLUMN `ip_address` VARCHAR(45) DEFAULT NULL",
    'device_info'=> "ALTER TABLE `attendance` ADD COLUMN `device_info` VARCHAR(255) DEFAULT NULL",
];
foreach ($attAdd as $col => $sql) {
    if (!in_array($col, $attCols)) {
        runSQL($pdo, "Add attendance.$col", $sql);
    } else {
        $results[] = "✔️ attendance.$col already exists";
    }
}

// ─── 5. leave_requests columns ────────────────────────────────────
$lrCols = $pdo->query("SHOW COLUMNS FROM leave_requests")->fetchAll(PDO::FETCH_COLUMN);
$lrAdd  = [
    'reviewed_by'        => "ALTER TABLE `leave_requests` ADD COLUMN `reviewed_by`        INT DEFAULT NULL",
    'reviewed_at'        => "ALTER TABLE `leave_requests` ADD COLUMN `reviewed_at`        DATETIME DEFAULT NULL",
    'admin_note'         => "ALTER TABLE `leave_requests` ADD COLUMN `admin_note`         TEXT DEFAULT NULL",
    'return_alert_sent'  => "ALTER TABLE `leave_requests` ADD COLUMN `return_alert_sent`  TINYINT(1) DEFAULT 0",
];
foreach ($lrAdd as $col => $sql) {
    if (!in_array($col, $lrCols)) {
        runSQL($pdo, "Add leave_requests.$col", $sql);
    } else {
        $results[] = "✔️ leave_requests.$col already exists";
    }
}

// ─── 6. departments table (if missing) ───────────────────────────
runSQL($pdo, 'Ensure departments table', "
CREATE TABLE IF NOT EXISTS `departments` (
  `id`   INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// ─── 7. leave_balances (if missing) ──────────────────────────────
runSQL($pdo, 'Ensure leave_balances table', "
CREATE TABLE IF NOT EXISTS `leave_balances` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id`              INT NOT NULL UNIQUE,
  `annual_leave_entitled` INT DEFAULT 21,
  `annual_leave_taken`    INT DEFAULT 0,
  `sick_leave_entitled`   INT DEFAULT 14,
  `sick_leave_taken`      INT DEFAULT 0,
  INDEX idx_staff (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// ─── 8. audit_logs (if missing) ──────────────────────────────────
runSQL($pdo, 'Ensure audit_logs table', "
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT DEFAULT NULL,
  `action`     VARCHAR(100) NOT NULL,
  `details`    TEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$allOk = empty($errors);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Database Migration – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family:'Inter',sans-serif; background:#f8fafc; padding:2rem; }
        .card { border-radius:1rem; box-shadow:0 4px 20px rgba(0,0,0,0.08); }
        pre { background:#f1f5f9; border-radius:0.5rem; padding:1rem; font-size:0.82rem; }
    </style>
</head>
<body>
<div class="container" style="max-width:680px;">
    <div class="card p-4 mt-4">
        <h4 class="fw-bold mb-1">
            <?php echo $allOk ? '✅' : '⚠️'; ?> Database Migration
        </h4>
        <p class="text-muted small mb-3">St. Theresa's Health Center — Attendance &amp; Leave Tracking System v2</p>

        <?php if ($allOk): ?>
        <div class="alert alert-success"><strong>All migrations applied successfully!</strong><br>Your database is up to date.</div>
        <?php else: ?>
        <div class="alert alert-warning"><strong>Completed with warnings.</strong> Some steps may require attention.</div>
        <?php endif; ?>

        <h6 class="fw-bold mt-3 mb-2">Results</h6>
        <pre><?php echo implode("\n", array_merge($results, $errors)); ?></pre>

        <?php if (!empty($errors)): ?>
        <h6 class="fw-bold mt-3 mb-2 text-danger">Errors</h6>
        <pre class="text-danger"><?php echo implode("\n", $errors); ?></pre>
        <?php endif; ?>

        <div class="mt-4 d-flex gap-2">
            <a href="admin_dashboard.php" class="btn btn-primary">→ Go to Admin Dashboard</a>
            <a href="login.php" class="btn btn-outline-secondary">Login Page</a>
        </div>
        <p class="text-muted small mt-3">It is safe to run this migration multiple times.</p>
    </div>
</div>
</body>
</html>
