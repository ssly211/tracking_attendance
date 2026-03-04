<?php
require_once 'includes/config.php';

echo "<h2>Database Migration</h2>";

try {
    // Check if phone_number column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM staff LIKE 'phone_number'");
    $columnExists = $stmt->fetch();

    if (!$columnExists) {
        $pdo->exec("ALTER TABLE staff ADD COLUMN phone_number VARCHAR(20) DEFAULT NULL AFTER email");
        echo "<p style='color:green'>✅ Column 'phone_number' added successfully to 'staff' table.</p>";
    } else {
        echo "<p style='color:blue'>ℹ️ Column 'phone_number' already exists.</p>";
    }

    echo "<p><a href='reset_admin.php'>Return to Recovery Tool</a></p>";

} catch (Exception $e) {
    echo "<p style='color:red'>❌ Error: " . $e->getMessage() . "</p>";
}
?>
