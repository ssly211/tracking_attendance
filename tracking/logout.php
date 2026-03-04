<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

logAction($_SESSION['user_id'], 'Logout', 'User logged out');

session_destroy();
redirect('login.php');
?>
