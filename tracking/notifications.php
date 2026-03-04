<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('login.php');

// Mark all as read
if (isset($_GET['mark_read'])) {
    $pdo->exec("UPDATE notifications SET is_read = 1");
    redirect('notifications.php');
}

// Delete notification
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([(int)$_GET['delete']]);
    redirect('notifications.php');
}

// Filter
$type_filter = $_GET['type'] ?? '';
$where = $type_filter ? "WHERE type = " . $pdo->quote($type_filter) : "";
$notifications = $pdo->query("SELECT * FROM notifications $where ORDER BY created_at DESC LIMIT 100")->fetchAll();
$unread = $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="row g-0">
        <!-- Sidebar -->
        <?php echo adminSidebar('notifications'); ?>

        <!-- Main Content -->
        <div class="col-md-9 col-lg-10 main-content-prof">
            <header class="d-flex justify-content-between align-items-center mb-5">
                <div>
                    <h2 class="fw-bold text-dark mb-1">Message Center</h2>
                    <p class="text-muted small mb-0">System security logs and personnel alerts</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($unread > 0): ?>
                    <a href="?mark_read=1" class="btn btn-prof btn-prof-primary px-4">
                        <i class="fas fa-check-double me-2"></i>Acknowledge All
                    </a>
                    <?php endif; ?>
                </div>
            </header>

            <!-- Type Filters -->
            <div class="d-flex gap-2 mb-4 flex-wrap">
                <?php
                $types = [
                    '' => ['All', 'fas fa-list'],
                    'absentee' => ['Absentee', 'fas fa-user-times'],
                    'late' => ['Late Arrivals', 'fas fa-clock'],
                    'leave_return' => ['Leave Return', 'fas fa-calendar-check'],
                    'leave_approved' => ['Leave Approved', 'fas fa-thumbs-up'],
                    'system' => ['System', 'fas fa-cog'],
                ];
                foreach ($types as $t => $info):
                    $active = $type_filter === $t;
                ?>
                <a href="?type=<?php echo $t; ?>" class="btn btn-sm <?php echo $active ? 'btn-prof btn-prof-primary' : 'btn-prof btn-prof-secondary'; ?> rounded-pill px-3">
                    <i class="<?php echo $info[1]; ?> me-1"></i><?php echo $info[0]; ?>
                </a>
                <?php endforeach; ?>
            </div>

            <div class="card-prof p-4 border-0 shadow-sm">
                <?php if (empty($notifications)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-bell-slash fa-3x mb-3 d-block opacity-25"></i>
                    No notifications found for this node.
                </div>
                <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($notifications as $n): ?>
                    <div class="d-flex align-items-start gap-3 p-3 rounded-4 border <?php echo !$n['is_read'] ? 'bg-light-emerald border-emerald' : 'bg-white border-light'; ?>" 
                         style="<?php echo !$n['is_read'] ? 'background-color: #ecfdf5; border-color: #10b981 !important;' : ''; ?>">
                        <div class="avatar-sm rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" 
                             style="width: 40px; height: 40px; background: <?php
                                echo $n['type']==='absentee' ? '#fee2e2' : ($n['type']==='late' ? '#fef3c7' : ($n['type']==='leave_return' ? '#ecfdf5' : '#f3f4f6'));
                            ?>; color: <?php
                                echo $n['type']==='absentee' ? '#ef4444' : ($n['type']==='late' ? '#d97706' : ($n['type']==='leave_return' ? '#059669' : '#6b7280'));
                            ?>">
                            <i class="fas <?php
                                echo $n['type']==='absentee' ? 'fa-user-times' : ($n['type']==='late' ? 'fa-clock' : ($n['type']==='leave_return' ? 'fa-calendar-check' : 'fa-info'));
                            ?>"></i>
                        </div>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="text-dark small mb-1" style="font-weight: <?php echo !$n['is_read'] ? '600' : '400'; ?>; line-height: 1.4;">
                                <?php echo htmlspecialchars($n['message']); ?>
                            </div>
                            <div class="text-muted d-flex align-items-center gap-2" style="font-size: 0.65rem;">
                                <i class="far fa-clock"></i> <?php echo date('D, M d Y · h:i A', strtotime($n['created_at'])); ?>
                                <?php if (!$n['is_read']): ?>
                                <span class="badge bg-emerald text-white" style="background: #10b981; font-size: 0.55rem;">NEW ALERT</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="?delete=<?php echo $n['id']; ?><?php echo $type_filter ? '&type='.$type_filter : ''; ?>" 
                           class="btn btn-link text-muted p-0" 
                           onclick="return confirm('Archive this notification?')">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
