<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leave_type = sanitize($_POST['leave_type']);
    $start_date = sanitize($_POST['start_date']);
    $end_date = sanitize($_POST['end_date']);
    $reason = sanitize($_POST['reason']);
    
    // Simple file upload
    $medical_note = '';
    if (isset($_FILES['medical_note']) && $_FILES['medical_note']['error'] == 0) {
        $target_dir = "uploads/medical_notes/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
        
        $file_ext = pathinfo($_FILES["medical_note"]["name"], PATHINFO_EXTENSION);
        $filename = uniqid() . "." . $file_ext;
        $target_file = $target_dir . $filename;
        
        if (move_uploaded_file($_FILES["medical_note"]["tmp_name"], $target_file)) {
            $medical_note = $target_file;
        }
    }

    if (empty($leave_type) || empty($start_date) || empty($end_date)) {
        $error = "Please fill in all required fields.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO leave_requests (staff_id, leave_type, start_date, end_date, reason, medical_note) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $leave_type, $start_date, $end_date, $reason, $medical_note]);
        
        $phone = $pdo->query("SELECT phone_number FROM staff WHERE id = " . $user_id)->fetchColumn();
        sendSMS($phone, "Leave Applied: Your request for $leave_type from $start_date to $end_date has been submitted and is pending approval.");
        
        logAction($user_id, 'Apply Leave', 'Applied for ' . $leave_type);
        redirect('staff_dashboard.php?success=Leave request submitted successfully.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Application – St. Theresa's</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="row g-0">
        <!-- Sidebar -->
        <?php echo staffSidebar('leaves'); ?>

        <!-- Main Content -->
        <div class="col-md-9 col-lg-10 main-content-prof">
            <header class="d-flex justify-content-between align-items-center mb-5">
                <div>
                    <h2 class="fw-bold text-dark mb-1">Leave Application</h2>
                    <p class="text-muted small mb-0">Submit a request for institutional absence</p>
                </div>
            </header>

            <div class="card-prof p-4 border-0 shadow-sm max-width-800 mx-auto">
                <?php if ($error): ?> 
                    <div class="alert alert-danger border-0 rounded-4 py-3 mb-4 shadow-sm">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    </div> 
                <?php endif; ?>

                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="row g-4">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-uppercase opacity-75">Leave Category</label>
                            <select name="leave_type" class="form-select form-control-lg border-0 bg-light rounded-4 px-4" required style="height: 60px;">
                                <option value="Annual leave">Annual Hospital Leave</option>
                                <option value="Sick leave">Medical/Sick Leave</option>
                                <option value="Maternity/Paternity leave">Maternity/Paternity</option>
                                <option value="Emergency leave">Emergency Absence</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase opacity-75">Commencement Date</label>
                            <input type="date" name="start_date" class="form-control form-control-lg border-0 bg-light rounded-4 px-4" required style="height: 60px;">
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase opacity-75">Resumption Date</label>
                            <input type="date" name="end_date" class="form-control form-control-lg border-0 bg-light rounded-4 px-4" required style="height: 60px;">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold text-uppercase opacity-75">Professional Justification</label>
                            <textarea name="reason" class="form-control border-0 bg-light rounded-4 px-4 py-3" rows="4" placeholder="Detail the necessity of this leave..."></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold text-uppercase opacity-75">Supporting Medical/Legal Documentation</label>
                            <div class="p-4 border-2 border-dashed border-light rounded-4 bg-light bg-opacity-50 text-center">
                                <i class="fas fa-cloud-upload-alt text-emerald fa-2x mb-2 d-block"></i>
                                <span class="small text-muted mb-2 d-block">Upload hospital notes or formal letters (PDF/Images)</span>
                                <input type="file" name="medical_note" class="form-control border-0 bg-white rounded-3">
                            </div>
                        </div>

                        <div class="col-12 pt-3">
                            <button type="submit" class="btn btn-prof btn-prof-primary w-100 py-3 rounded-4 shadow-sm h5 mb-0">
                                Submit Institutional Request
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
