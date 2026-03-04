<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (isLoggedIn()) {
    redirect(isAdmin() ? 'admin_dashboard.php' : 'staff_dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = sanitize($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = 'Please enter your Staff ID / Email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT s.*, r.name as role_name FROM staff s JOIN roles r ON s.role_id = r.id WHERE (s.staff_id = ? OR s.email = ?) AND s.status = 'Active'");
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['staff_id']  = $user['staff_id'];
            $_SESSION['name']      = $user['first_name'] . ' ' . $user['last_name'];
            $_SESSION['role']      = $user['role_name'];
            $_SESSION['logged_in'] = true;

            logAction($user['id'], 'Login', 'Successful login from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));

            $dest = $_SESSION['redirect_after_login'] ?? '';
            unset($_SESSION['redirect_after_login']);
            redirect($dest ?: ($user['role_name'] === 'Admin' ? 'admin_dashboard.php' : 'staff_dashboard.php'));
        } else {
            $error = 'Invalid credentials or account inactive. Please try again.';
            logAction(0, 'Failed Login', "Attempt: $identifier from " . ($_SERVER['REMOTE_ADDR'] ?? ''));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="login-split">
        <!-- Brand Panel (Green) -->
        <div class="login-brand-panel animate-fade-up">
            <div class="mb-5">
                <div class="bg-white p-3 rounded-4 d-inline-block mb-4 shadow-sm">
                    <img src="img/logo.jpg" alt="Logo" style="width: 60px;">
                </div>
                <h1 class="text-white">St. Theresa's<br>Health Center</h1>
                <p class="opacity-75 lead" style="max-width: 400px; font-weight: 400;">Advanced Attendance & Leave Tracking System. Empowering our healthcare professionals with secure, real-time data.</p>
            </div>

            <ul class="brand-feature-list mb-auto">
                <li><i class="fas fa-th-large"></i> Static & Dynamic QR Access</li>
                <li><i class="fas fa-calendar-alt"></i> Intelligent Shift Roster</li>
                <li><i class="fas fa-user-shield"></i> Secure Session Management</li>
                <li><i class="fas fa-chart-line"></i> Automated Reporting</li>
            </ul>

            <div class="mt-5">
                <p class="opacity-50 small">&copy; <?php echo date('Y'); ?> Catholic Health Service Trust - Ghana</p>
            </div>
        </div>

        <!-- Form Panel -->
        <div class="login-form-panel">
            <div class="text-center mb-5 animate-fade-up">
                <h2 class="fw-bold mb-3" style="color: #111827; font-size: 2.5rem;">Welcome Back</h2>
                <p class="text-muted">Enter your credentials to access the portal</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger border-0 small mb-4 py-3" style="background-color: #fef2f2; color: #991b1b; border-radius: 8px;">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="animate-fade-up delay-100">
                <div class="mb-4">
                    <label class="form-label d-flex align-items-center gap-2 small fw-bold text-dark">
                        <i class="fas fa-user-circle"></i> Staff ID or Email
                    </label>
                    <input type="text" name="identifier" class="form-control-clinical w-100" required placeholder="ADM002@clinic.com"
                           value="<?php echo htmlspecialchars($_POST['identifier'] ?? ''); ?>">
                </div>
                
                <div class="mb-4 position-relative">
                    <label class="form-label d-flex align-items-center gap-2 small fw-bold text-dark">
                        <i class="fas fa-shield-alt"></i> Password
                    </label>
                    <input type="password" name="password" class="form-control-clinical w-100" required placeholder=".........">
                    <button type="button" class="btn position-absolute end-0 top-50 translate-middle-y text-muted pt-4" style="background: none; border: none;">
                        <i class="fas fa-eye-slash"></i>
                    </button>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-5">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="remember">
                        <label class="form-check-label small text-muted" for="remember">Stay signed in</label>
                    </div>
                    <a href="reset_password.php" class="text-decoration-none small fw-bold" style="color: #111827;">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-clinical w-100 mb-4">
                    Sign In to Portal <i class="fas fa-arrow-right ms-2"></i>
                </button>

                <!-- Demo Access -->
                <div class="p-3 bg-light rounded-3 mb-5 border-start border-4 border-warning">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fas fa-key text-warning"></i>
                        <span class="small fw-bold text-uppercase tracking-wider">Demo Access</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="small text-muted">Admin User</span>
                        <span class="small fw-bold">ADM001 / admin123</span>
                    </div>
                </div>

                <div class="text-center">
                    <p class="text-muted small">Need technical assistance? <a href="#" class="text-decoration-none fw-bold" style="color: #111827;">Contact Support</a></p>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
