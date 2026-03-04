<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

echo "<h2>Diagnostic Report</h2>";

// 1. Check Connection
try {
    $pdo->query("SELECT 1");
    echo "<p style='color:green'>✅ Database connection successful (Database: " . DB_NAME . ")</p>";
} catch (Exception $e) {
    echo "<p style='color:red'>❌ Database connection failed: " . $e->getMessage() . "</p>";
    exit;
}

// 2. Check Roles Table
try {
    $roles = $pdo->query("SELECT * FROM roles")->fetchAll();
    echo "<p style='color:green'>✅ Roles found: " . count($roles) . "</p>";
    foreach ($roles as $r) echo " - " . $r['id'] . ": " . $r['name'] . "<br>";
} catch (Exception $e) {
    echo "<p style='color:red'>❌ Roles table issue: " . $e->getMessage() . "</p>";
}

// 3. Check Staff Table
try {
    $staff = $pdo->query("SELECT s.*, r.name as role_name FROM staff s JOIN roles r ON s.role_id = r.id")->fetchAll();
    echo "<p style='color:green'>✅ Staff members found: " . count($staff) . "</p>";
    foreach ($staff as $s) {
        echo " - ID: " . $s['staff_id'] . " | Name: " . $s['first_name'] . " | Role: " . $s['role_name'] . " | Status: " . $s['status'] . "<br>";
        
        // Test password verify manually for admin
        if ($s['staff_id'] === 'ADM001') {
            $pass = 'admin123';
            if (password_verify($pass, $s['password'])) {
                echo "   <span style='color:green'>-- Password 'admin123' works for this Staff ID!</span><br>";
            } else {
                echo "   <span style='color:red'>-- Password 'admin123' FAILS for this Staff ID hash.</span><br>";
                echo "   -- Current Hash in DB: " . $s['password'] . "<br>";
            }
        }
    }
} catch (Exception $e) {
    echo "<p style='color:red'>❌ Staff table issue: " . $e->getMessage() . "</p>";
}

echo "<hr><p><a href='login.php'>Back to Login</a></p>";
?>
