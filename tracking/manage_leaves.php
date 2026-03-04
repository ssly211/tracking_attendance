<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('index.php');

// ─── Approve / Reject ─────────────────────────────────────────────
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action     = $_GET['action'];
    $request_id = (int)$_GET['id'];
    $status     = ($action === 'approve') ? 'Approved' : 'Rejected';

    $pdo->prepare("UPDATE leave_requests SET status=?, reviewed_by=?, reviewed_at=NOW() WHERE id=?")
        ->execute([$status, $_SESSION['user_id'], $request_id]);

    // Get staff details
    $stmtS = $pdo->prepare("SELECT s.phone_number, s.first_name, s.last_name, lr.leave_type, lr.start_date, lr.end_date, lr.staff_id
                             FROM staff s JOIN leave_requests lr ON s.id = lr.staff_id WHERE lr.id = ?");
    $stmtS->execute([$request_id]);
    $staffInfo = $stmtS->fetch();

    if ($staffInfo) {
        // SMS notification
        if ($staffInfo['phone_number']) {
            if ($status === 'Approved') {
                sendSMS($staffInfo['phone_number'], "[St. Theresa's] Your {$staffInfo['leave_type']} from " . formatDate($staffInfo['start_date']) . " to " . formatDate($staffInfo['end_date']) . " has been APPROVED. Enjoy your leave!");
            } else {
                sendSMS($staffInfo['phone_number'], "[St. Theresa's] Your {$staffInfo['leave_type']} has been REJECTED. Please contact HR for details.");
            }
        }
        // In-app notification to the staff member
        $notifType = $status === 'Approved' ? 'leave_approved' : 'leave_rejected';
        $notifMsg  = $status === 'Approved'
            ? "✅ Your {$staffInfo['leave_type']} ({$staffInfo['start_date']} to {$staffInfo['end_date']}) has been APPROVED."
            : "❌ Your {$staffInfo['leave_type']} application has been REJECTED by management.";
        createNotification($staffInfo['staff_id'], $notifMsg, $notifType, $request_id);

        // Update leave balance if approved
        if ($status === 'Approved') {
            $stmt = $pdo->prepare("SELECT leave_type, DATEDIFF(end_date, start_date)+1 as days, staff_id FROM leave_requests WHERE id=?");
            $stmt->execute([$request_id]);
            $req = $stmt->fetch();
            if ($req['leave_type'] === 'Annual leave') {
                $pdo->prepare("UPDATE leave_balances SET annual_leave_taken = annual_leave_taken + ? WHERE staff_id=?")->execute([$req['days'], $req['staff_id']]);
            } elseif ($req['leave_type'] === 'Sick leave') {
                $pdo->prepare("UPDATE leave_balances SET sick_leave_taken = sick_leave_taken + ? WHERE staff_id=?")->execute([$req['days'], $req['staff_id']]);
            }
        }
    }

    logAction($_SESSION['user_id'], "Leave $status", "Request ID: $request_id");
    redirect('manage_leaves.php?success=Leave+request+' . strtolower($status) . '+successfully');
}

$success = isset($_GET['success']) ? sanitize($_GET['success']) : '';

// ─── Fetch all requests ───────────────────────────────────────────
$statusFilter = $_GET['filter'] ?? '';
$where        = $statusFilter ? "WHERE lr.status = " . $pdo->quote($statusFilter) : '';
$requests     = $pdo->query("SELECT lr.*, s.first_name, s.last_name, s.staff_id as sid, d.name as dept_name
                              FROM leave_requests lr 
                              JOIN staff s ON lr.staff_id = s.id 
                              LEFT JOIN departments d ON s.department_id = d.id
                              $where ORDER BY lr.applied_at DESC")->fetchAll();
$pendingCount = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'")->fetchColumn();
$notifCount   = getUnreadNotificationCount();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <?php echo adminSidebar('leaves'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Leave Audits</h2>
                        <p class="text-muted small mb-0">Review and authorize personnel absence requests</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="export.php?type=leave" class="btn btn-prof btn-prof-secondary">
                            <i class="fas fa-file-export me-2"></i>Export Logs
                        </a>
                    </div>
                </header>

                <?php if ($success): ?>
                <div class="alert alert-success border-0 shadow-sm rounded-3 py-3 px-4 mb-4">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                </div>
                <?php endif; ?>

                <!-- Status Filter Tabs -->
                <div class="d-flex gap-2 mb-4">
                    <?php foreach ([''=>'All Archive','Pending'=>'Pending Review','Approved'=>'Approved','Rejected'=>'Rejected'] as $f=>$label): ?>
                    <a href="?filter=<?php echo $f;?>" class="btn btn-sm px-4 rounded-pill fw-bold border-0 <?php echo $statusFilter===$f ? 'bg-primary text-white shadow-sm' : 'bg-white text-muted shadow-sm hover-lift'; ?>">
                        <?php echo $label;?>
                    </a>
                    <?php endforeach;?>
                </div>

                <div class="card-prof p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table-prof mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Medical Professional</th>
                                    <th>Category</th>
                                    <th>Duration</th>
                                    <th>Applied On</th>
                                    <th>Audit Result</th>
                                    <th class="text-end pe-4">Decisions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($requests as $r): ?>
                                <tr style="<?php echo $r['status'] === 'Rejected' ? 'opacity:0.6;' : ''; ?>">
                                    <td class="ps-4">
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($r['first_name'] . ' ' . $r['last_name']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($r['dept_name'] ?? 'General Ward'); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-primary border-0 px-3 py-2 rounded-3 fw-bold small"><?php echo htmlspecialchars($r['leave_type']); ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-bold small"><?php echo formatDate($r['start_date']); ?> — <?php echo formatDate($r['end_date']); ?></div>
                                        <?php $days = (new DateTime($r['start_date']))->diff(new DateTime($r['end_date']))->days + 1; ?>
                                        <small class="text-primary fw-bold" style="font-size: 0.75rem;"><?php echo $days; ?> DAYS TOTAL</small>
                                    </td>
                                    <td><small class="text-muted fw-bold"><?php echo date('M d, Y', strtotime($r['applied_at'])); ?></small></td>
                                    <td>
                                        <?php if ($r['status'] === 'Approved'): ?>
                                            <span class="text-success small fw-bold"><i class="fas fa-check-circle me-1"></i> Authorized</span>
                                        <?php elseif ($r['status'] === 'Rejected'): ?>
                                            <span class="text-danger small fw-bold"><i class="fas fa-times-circle me-1"></i> Denied</span>
                                        <?php else: ?>
                                            <span class="text-warning small fw-bold"><i class="fas fa-clock me-1"></i> Pending Audit</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <?php if ($r['status'] === 'Pending'): ?>
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a href="?action=approve&id=<?php echo $r['id']; ?><?php echo $statusFilter?'&filter='.$statusFilter:'';?>"
                                               class="btn btn-sm btn-outline-success border-0 p-2" onclick="return confirm('Authorize this professional leave?')">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="?action=reject&id=<?php echo $r['id']; ?><?php echo $statusFilter?'&filter='.$statusFilter:'';?>"
                                               class="btn btn-sm btn-outline-danger border-0 p-2" onclick="return confirm('Deny this leave request?')">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        </div>
                                        <?php else: ?>
                                        <small class="text-muted text-uppercase tracking-widest fw-bold" style="font-size: 0.65rem;">Archived</small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($requests)): ?>
                                <tr><td colspan="6" class="text-center py-5 text-muted small">No applications found in this category.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
