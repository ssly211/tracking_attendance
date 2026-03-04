<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) die("Unauthorized");

$testNumber = $_GET['phone'] ?? '';
$testMsg    = "Test message from St. Theresa's System - " . date('H:i:s');

echo "<h2>Hubtel SMS Test Utility</h2>";
echo "<p>Status: " . (SMS_ENABLED ? "<span style='color:green;'>REAL SENDING ENABLED</span>" : "<span style='color:orange;'>MOCK MODE (Logging only)</span>") . "</p>";

if ($testNumber) {
    echo "<p>Sending test message to $testNumber...</p>";
    $result = sendSMS($testNumber, $testMsg);
    echo "<p>Result: " . ($result ? "<span style='color:green;'>SUCCESS</span>" : "<span style='color:red;'>FAILED</span>") . "</p>";
    echo "<p>Check <code>sms_log.txt</code> for details.</p>";
} else {
    echo "<form>
            Phone Number: <input type='text' name='phone' placeholder='e.g. 0244000000'>
            <button type='submit'>Send Test SMS</button>
          </form>";
}
?>
