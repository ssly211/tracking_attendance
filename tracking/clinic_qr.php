<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

$user_id = $_SESSION['user_id'];

// Generate a fresh QR token for this staff member
// General QR token
$qrToken = "general";
$qrImageUrl = getQrImageUrl($qrToken, 'clinic');

// Fetch clinic info or just use static branding
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>St. Theresa's Health Center – General QR Code</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
    <style>
        :root {
            --primary: #10b981;
            --primary-dark: #064e3b;
            --sidebar: #064e3b;
            --bg-light: #f9fafb;
        }
        body { 
            background: linear-gradient(135deg, #064e3b 0%, #022c22 100%); 
            min-height: 100vh; 
            font-family: 'Inter', sans-serif;
            display: flex;
            align-items: center;
        }
        .qr-card { 
            background: white; 
            border-radius: 2.5rem; 
            overflow: hidden; 
            max-width: 520px; 
            margin: 0 auto; 
            box-shadow: 0 40px 100px rgba(0,0,0,0.5); 
            border: 1px solid rgba(255,255,255,0.1);
        }
        .qr-header { 
            background: linear-gradient(135deg, var(--primary-dark), #065f46); 
            padding: 3.5rem 2rem; 
            color: white; 
            text-align: center; 
        }
        .qr-body { padding: 3rem; text-align: center; }
        .qr-img { 
            border-radius: 2rem; 
            border: 12px solid #ecfdf5; 
            width: 320px; 
            height: 320px; 
            object-fit: contain; 
            padding: 15px; 
            background: white; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        .security-badge { 
            background: #f0fdf4; 
            border: 1px solid #d1fae5; 
            color: #065f46; 
            font-size: 0.7rem; 
            padding: 0.5rem 1.25rem; 
            border-radius: 999px; 
            font-weight: 800; 
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .fw-black { font-weight: 900; }
        .tracking-tighter { letter-spacing: -0.05em; }
    </style>
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php if (isLoggedIn()): ?>
                <?php echo isAdmin() ? adminSidebar('qr') : staffSidebar('qr'); ?>
            <?php endif; ?>
            <div class="col-md-9 col-lg-10 main-content-prof py-5">
    <div class="container">
        <!-- Top nav -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <a href="<?php echo isAdmin() ? 'admin_dashboard.php' : 'staff_dashboard.php'; ?>" class="btn btn-sm" style="background:rgba(255,255,255,0.1);color:white;border:1px solid rgba(255,255,255,0.2);border-radius:0.75rem;">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
            <div style="color:rgba(255,255,255,0.7);font-size:0.9rem;font-weight:600;">St. Theresa's Health Center</div>
        </div>

        <div class="qr-card">
            <!-- Header -->
            <div class="qr-header">
                <div class="mb-3" style="width:70px;height:70px;border-radius:1.25rem;display:inline-flex;align-items:center;justify-content:center;overflow:hidden;border:2px solid rgba(255,255,255,0.3);">
                    <img src="img/logo.jpg" alt="Logo" style="width:100%;height:100%;object-fit:cover;">
                </div>
                <h3 class="fw-bold mb-1">Clinic Attendance QR</h3>
                <p class="mb-0 opacity-75">Scan to record your clock-in or clock-out</p>
            </div>

            <!-- QR Body -->
            <div class="qr-body">
                <img src="<?php echo htmlspecialchars($qrImageUrl); ?>" 
                     alt="General QR Code" class="qr-img mb-4"
                     onerror="this.src='https://via.placeholder.com/300?text=QR+Loading...'">

                <div class="mb-4">
                    <h5 class="fw-bold text-dark mb-2">Instructions</h5>
                    <p class="text-muted small mb-0">This code is general and does not expire. You must be logged into your account to record attendance.</p>
                </div>

                <!-- Features -->
                <div class="d-flex justify-content-center gap-2 flex-wrap mb-4">
                    <span class="security-badge"><i class="fas fa-check-circle me-1"></i>Always Active</span>
                    <span class="security-badge"><i class="fas fa-user-shield me-1"></i>Secure Session</span>
                    <span class="security-badge"><i class="fas fa-print me-1"></i>Printable</span>
                </div>

                <div class="alert alert-success d-flex align-items-center gap-3 text-start small border-0" style="background:#f0fdf4;border-radius:1rem;">
                    <i class="fas fa-info-circle fa-lg text-success"></i>
                    <div>
                        <strong>Pro Tip:</strong> You can print this page and paste it at the clinic entrance for easy access.
                    </div>
                </div>
            </div>
        </div>

        <!-- Print Advice -->
        <div class="mt-4 text-center text-white-50 small">
            <p><i class="fas fa-print me-1"></i>Press <strong>Ctrl + P</strong> to print this QR code for the office wall.</p>
        </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
