<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

// If already logged in, send to the right dashboard
if (isLoggedIn()) {
    if (isAdmin()) {
        redirect('admin_dashboard.php');
    } else {
        redirect('staff_dashboard.php');
    }
}

// Otherwise show login
redirect('login.php');
