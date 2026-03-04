<?php
require_once 'includes/config.php';

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Institutional Recovery – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --primary: #14b8a6; --primary-dark: #134e4a; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .recovery-card { background: white; border-radius: 2rem; box-shadow: 0 40px 100px rgba(0,0,0,0.08); max-width: 500px; width: 100%; border: 1px solid rgba(0,0,0,0.05); overflow: hidden; }
        .recovery-header { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); padding: 3rem 2rem; color: white; text-align: center; }
        .recovery-body { padding: 3rem 2.5rem; }
        .log-line { font-size: 0.85rem; padding: 0.75rem 1rem; border-radius: 0.75rem; margin-bottom: 0.75rem; border-left: 4px solid #e2e8f0; background: #f1f5f9; }
        .log-line.success { border-left-color: #10b981; color: #065f46; background: #ecfdf5; }
        .log-line.info { border-left-color: #3b82f6; color: #1e40af; background: #eff6ff; }
        .log-line.error { border-left-color: #ef4444; color: #991b1b; background: #fef2f2; }
        .creds-box { background: #f8fafc; border: 1.5px dashed #cbd5e1; border-radius: 1.25rem; padding: 1.5rem; margin: 2rem 0; }
    </style>
</head>
<body>
    <div class="recovery-card">
        <div class="recovery-header">
            <div class="bg-white p-2 rounded-4 shadow-sm d-inline-block mb-3" style="width:60px; height:60px;">
                <img src="img/logo.jpg" alt="Logo" style="width:100%; height:100%; border-radius:0.75rem; object-fit:cover;">
            </div>
            <h3 class="fw-black mb-1">Institutional Recovery</h3>
            <p class="mb-0 opacity-75">Administrative Credential Synchronization</p>
        </div>
        <div class="recovery-body">
            <?php
            try {
                // 0. SELF-HEALING: Add phone_number column if missing
                $stmt = $pdo->query("SHOW COLUMNS FROM staff LIKE 'phone_number'");
                if (!$stmt->fetch()) {
                    $pdo->exec("ALTER TABLE staff ADD COLUMN phone_number VARCHAR(20) DEFAULT NULL AFTER email");
                    echo "<div class='log-line info'><i class='fas fa-info-circle me-2'></i>Migration: Added missing 'phone_number' column.</div>";
                }

                // 1. Ensure Roles exist
                $pdo->exec("INSERT IGNORE INTO roles (id, name) VALUES (1, 'Admin')");
                $pdo->exec("INSERT IGNORE INTO roles (name) VALUES ('Doctor'), ('Nurse'), ('Laboratory Staff'), ('Receptionist'), ('Other Health Worker')");

                // 2. Ensure Administration department exists
                $pdo->exec("INSERT IGNORE INTO departments (id, name) VALUES (1, 'Administration')");

                // 3. Create or update Admin staff
                $password = 'admin123';
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $staff_id = 'ADM001';
                $email = 'admin@clinic.com';
                $phone = '0209792015';

                // Check if phone_number column exists before trying to use it
                $stmt_col = $pdo->query("SHOW COLUMNS FROM staff LIKE 'phone_number'");
                $hasPhoneCol = $stmt_col->fetch();

                // Check if exists
                $stmt = $pdo->prepare("SELECT id FROM staff WHERE staff_id = ?");
                $stmt->execute([$staff_id]);
                $admin = $stmt->fetch();

                if ($admin) {
                    if ($hasPhoneCol) {
                        $stmt = $pdo->prepare("UPDATE staff SET password = ?, role_id = 1, department_id = 1, phone_number = ?, status = 'Active' WHERE staff_id = ?");
                        $stmt->execute([$hash, $phone, $staff_id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE staff SET password = ?, role_id = 1, department_id = 1, status = 'Active' WHERE staff_id = ?");
                        $stmt->execute([$hash, $staff_id]);
                    }
                    echo "<div class='log-line success'><i class='fas fa-check-circle me-2'></i>Admin account (<strong>$staff_id</strong>) synchronized.</div>";
                } else {
                    if ($hasPhoneCol) {
                        $stmt = $pdo->prepare("INSERT INTO staff (staff_id, first_name, last_name, email, phone_number, password, role_id, department_id, status) VALUES (?, 'Admin', 'User', ?, ?, ?, 1, 1, 'Active')");
                        $stmt->execute([$staff_id, $email, $phone, $hash]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO staff (staff_id, first_name, last_name, email, password, role_id, department_id, status) VALUES (?, 'Admin', 'User', ?, ?, 1, 1, 'Active')");
                        $stmt->execute([$staff_id, $email, $hash]);
                    }
                    echo "<div class='log-line success'><i class='fas fa-check-circle me-2'></i>Admin account (<strong>$staff_id</strong>) provisioned.</div>";
                }

                echo "<div class='creds-box'>";
                echo "<div class='text-xs fw-extrabold text-muted text-uppercase tracking-widest mb-3 opacity-60'>Active Credentials</div>";
                echo "<div class='d-flex justify-content-between mb-2 small'><span class='text-muted'>Staff Identifier:</span> <span class='fw-bold'>$staff_id</span></div>";
                echo "<div class='d-flex justify-content-between small'><span class='text-muted'>Auth Token:</span> <span class='fw-bold text-primary font-monospace'>$password</span></div>";
                echo "</div>";

                echo "<a href='login.php' class='btn w-100 py-3 rounded-4 fw-bold' style='background:var(--primary); color:white;'>Return to Login Portal</a>";

            } catch (Exception $e) {
                echo "<div class='log-line error'><i class='fas fa-times-circle me-2'></i>Fatal Synchronization Error: " . htmlspecialchars($e->getMessage()) . "</div>";
                echo "<p class='small text-muted text-center mt-3'>Please verify database 'clinic' exists in your SQL environment.</p>";
            }
            ?>
        </div>
    </div>
</body>
</html>
<?php exit; ?>
?>
