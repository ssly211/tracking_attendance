<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/config.php';

echo "<h1>🛠️ Database Repair Tool</h1>";

try {
    // 1. Check if 'staff' table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'staff'");
    if (!$stmt->fetch()) {
        die("<p style='color:red'>❌ Error: 'staff' table not found. Please import clinic.sql first.</p>");
    }

    // 2. Add 'phone_number' column
    echo "<p>Checking for 'phone_number' column...</p>";
    $stmt = $pdo->query("SHOW COLUMNS FROM staff LIKE 'phone_number'");
    $exists = $stmt->fetch();

    if (!$exists) {
        echo "<p>Column missing. Attempting to add...</p>";
        $pdo->exec("ALTER TABLE staff ADD COLUMN phone_number VARCHAR(20) DEFAULT NULL AFTER email");
        echo "<p style='color:green'>✅ SUCCESS: 'phone_number' column added to 'staff' table.</p>";
    } else {
        echo "<p style='color:blue'>ℹ️ INFO: 'phone_number' column already exists.</p>";
    }

    echo "<hr><p><strong>Next Step:</strong> <a href='reset_admin.php' style='font-size:1.2rem; font-weight:bold;'>Now Run the Admin Recovery Tool</a></p>";

} catch (PDOException $e) {
    echo "<p style='color:red'>❌ Database Error: " . $e->getMessage() . "</p>";
    echo "<p>Debug Info: Connection String: mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . "</p>";
}
?>
