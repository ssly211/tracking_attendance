<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isAdmin()) redirect('login.php');

$error = '';
$success = '';

// ─── Delete / Deactivate ──────────────────────────────────────────
if (isset($_GET['deactivate']) && is_numeric($_GET['deactivate'])) {
    $pdo->prepare("UPDATE staff SET status = 'Inactive' WHERE id = ? AND id != ?")->execute([(int)$_GET['deactivate'], $_SESSION['user_id']]);
    logAction($_SESSION['user_id'], 'Deactivate Staff', 'Staff ID: ' . (int)$_GET['deactivate']);
    redirect('manage_staff.php?success=Staff+deactivated');
}
if (isset($_GET['activate']) && is_numeric($_GET['activate'])) {
    $pdo->prepare("UPDATE staff SET status = 'Active' WHERE id = ?")->execute([(int)$_GET['activate']]);
    redirect('manage_staff.php?success=Staff+reactivated');
}

// ─── Add Staff ────────────────────────────────────────────────────
if (isset($_POST['add_staff'])) {
    $staff_id   = sanitize($_POST['staff_id']);
    $first_name = sanitize($_POST['first_name']);
    $last_name  = sanitize($_POST['last_name']);
    $email      = sanitize($_POST['email']);
    $phone      = sanitize($_POST['phone_number']);
    $password   = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role_id    = (int)$_POST['role_id'];
    $dept_id    = (int)$_POST['department_id'];

    try {
        $stmt = $pdo->prepare("INSERT INTO staff (staff_id, first_name, last_name, email, phone_number, password, role_id, department_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$staff_id, $first_name, $last_name, $email, $phone, $password, $role_id, $dept_id]);
        $new_id = $pdo->lastInsertId();
        $pdo->prepare("INSERT IGNORE INTO leave_balances (staff_id) VALUES (?)")->execute([$new_id]);
        $success = "Staff member $first_name $last_name added successfully!";
        logAction($_SESSION['user_id'], 'Add Staff', "Added $staff_id");
    } catch (Exception $e) {
        $error = "Error adding staff: Staff ID or Email may already exist.";
    }
}

// ─── Edit Staff ───────────────────────────────────────────────────
if (isset($_POST['edit_staff'])) {
    $id         = (int)$_POST['edit_id'];
    $first_name = sanitize($_POST['first_name']);
    $last_name  = sanitize($_POST['last_name']);
    $email      = sanitize($_POST['email']);
    $phone      = sanitize($_POST['phone_number']);
    $role_id    = (int)$_POST['role_id'];
    $dept_id    = (int)$_POST['department_id'];

    try {
        if (!empty($_POST['password'])) {
            $pw = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE staff SET first_name=?, last_name=?, email=?, phone_number=?, role_id=?, department_id=?, password=? WHERE id=?")
                ->execute([$first_name, $last_name, $email, $phone, $role_id, $dept_id, $pw, $id]);
        } else {
            $pdo->prepare("UPDATE staff SET first_name=?, last_name=?, email=?, phone_number=?, role_id=?, department_id=? WHERE id=?")
                ->execute([$first_name, $last_name, $email, $phone, $role_id, $dept_id, $id]);
        }
        $success = "Staff member updated successfully!";
        logAction($_SESSION['user_id'], 'Edit Staff', "Edited ID: $id");
    } catch (Exception $e) {
        $error = "Error updating staff: " . $e->getMessage();
    }
}

// ─── Add Department ───────────────────────────────────────────────
if (isset($_POST['add_dept'])) {
    $dept_name = sanitize($_POST['dept_name']);
    try {
        $pdo->prepare("INSERT INTO departments (name) VALUES (?)")->execute([$dept_name]);
        $success = "Department '$dept_name' added!";
    } catch (Exception $e) {
        $error = "Department already exists.";
    }
}

if (isset($_GET['success'])) $success = sanitize($_GET['success']);

$staffList   = $pdo->query("SELECT s.*, r.name as role_name, d.name as dept_name FROM staff s JOIN roles r ON s.role_id = r.id JOIN departments d ON s.department_id = d.id ORDER BY s.status DESC, s.created_at DESC")->fetchAll();
$roles       = $pdo->query("SELECT * FROM roles")->fetchAll();
$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$pendingLeaves = $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'")->fetchColumn();
$notifCount = getUnreadNotificationCount();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Directory – St. Theresa's Health Center</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="css/professional.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <!-- Sidebar (Green Theme) -->
            <?php echo adminSidebar('staff'); ?>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content-prof">
                <header class="d-flex justify-content-between align-items-center mb-5">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Personnel Registry</h2>
                        <p class="text-muted small mb-0">Manage clinical and administrative staff members</p>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-prof btn-prof-secondary" data-bs-toggle="modal" data-bs-target="#addDeptModal">
                            <i class="fas fa-hospital me-2"></i>Departments
                        </button>
                        <button class="btn btn-prof btn-prof-primary" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                            <i class="fas fa-user-plus me-2"></i>Add Staff
                        </button>
                    </div>
                </header>

                <?php if ($success): ?>
                <div class="alert alert-success border-0 shadow-sm rounded-3 py-3 px-4 mb-4">
                    <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                </div>
                <?php endif; ?>
                <?php if ($error): ?>
                <div class="alert alert-danger border-0 shadow-sm rounded-3 py-3 px-4 mb-4">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                </div>
                <?php endif; ?>

                <div class="card-prof p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table-prof mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">ID</th>
                                    <th>Medical Professional</th>
                                    <th>Department</th>
                                    <th>Credentials</th>
                                    <th>Audit Status</th>
                                    <th class="text-center">Tokens</th>
                                    <th class="text-end pe-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($staffList as $s): ?>
                                <tr style="<?php echo $s['status']==='Inactive' ? 'opacity:0.5;' : ''; ?>">
                                    <td class="ps-4 fw-bold text-primary small">#<?php echo htmlspecialchars($s['staff_id']); ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($s['email']); ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-bold small"><?php echo htmlspecialchars($s['dept_name']); ?></div>
                                        <small class="text-muted" style="font-size: 0.7rem;">Hospital Unit</small>
                                    </td>
                                    <td><span class="badge bg-light text-primary border-0 px-3 py-2 rounded-3 fw-bold small"><?php echo htmlspecialchars($s['role_name']); ?></span></td>
                                    <td>
                                        <?php if ($s['status'] === 'Active'): ?>
                                        <span class="text-success small fw-bold"><i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i> Verified</span>
                                        <?php else: ?>
                                        <span class="text-danger small fw-bold"><i class="fas fa-circle me-1" style="font-size: 0.5rem;"></i> Suspended</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-outline-secondary border-0 p-2" data-bs-toggle="modal" data-bs-target="#qrModal<?php echo $s['id']; ?>">
                                            <i class="fas fa-qrcode"></i>
                                        </button>
                                    </td>
                                    <td class="text-end pe-4">
                                        <div class="d-flex gap-1 justify-content-end">
                                            <button class="btn btn-sm btn-outline-primary border-0 p-2" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $s['id']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($s['status'] === 'Active'): ?>
                                            <a href="?deactivate=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-danger border-0 p-2" onclick="return confirm('Suspend institutional access?')">
                                                <i class="fas fa-user-lock"></i>
                                            </a>
                                            <?php else: ?>
                                            <a href="?activate=<?php echo $s['id']; ?>" class="btn btn-sm btn-outline-success border-0 p-2">
                                                <i class="fas fa-user-check"></i>
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div class="modal fade" id="addStaffModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form class="modal-content border-0 shadow-lg rounded-4" method="POST">
                <div class="modal-header border-0 p-4 pb-0">
                    <h5 class="fw-bold mb-0">Register Professional</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="label mb-2">STAFF IDENTIFIER *</label>
                            <input type="text" name="staff_id" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required placeholder="NRS004">
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">ASSIGNED UNIT *</label>
                            <select name="department_id" class="form-select border-0 bg-light py-2 shadow-none fw-bold" required>
                                <?php foreach ($departments as $d): ?>
                                <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">FIRST NAME *</label>
                            <input type="text" name="first_name" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required>
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">LAST NAME *</label>
                            <input type="text" name="last_name" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required>
                        </div>
                        <div class="col-12">
                            <label class="label mb-2">SECURE EMAIL *</label>
                            <input type="email" name="email" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required>
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">PHONE (SMS)</label>
                            <input type="text" name="phone_number" class="form-control border-0 bg-light py-2 shadow-none fw-bold" placeholder="+233...">
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">PROFESSIONAL ROLE *</label>
                            <select name="role_id" class="form-select border-0 bg-light py-2 shadow-none fw-bold" required>
                                <?php foreach ($roles as $r): ?>
                                <option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="label mb-2">ACCESS PASSWORD *</label>
                            <input type="password" name="password" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required minlength="6">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4">
                    <button type="submit" name="add_staff" class="btn btn-prof btn-prof-primary w-100 py-3">Register Personnel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- QR & Edit Modals (Loop) -->
    <?php foreach ($staffList as $s): ?>
    <div class="modal fade" id="qrModal<?php echo $s['id']; ?>" tabindex="-1">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center pb-4">
                <div class="bg-primary p-4 text-white rounded-top-4 mb-3">
                    <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></h6>
                    <small class="opacity-50"><?php echo htmlspecialchars($s['staff_id']); ?> · <?php echo htmlspecialchars($s['role_name']); ?></small>
                </div>
                <div class="px-4">
                    <p class="label mb-3">Professional Identifier</p>
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?php echo urlencode("Staff: " . $s['staff_id']); ?>" alt="QR" class="img-fluid rounded-3 border p-2 mb-3 shadow-sm">
                    <button type="button" class="btn btn-sm btn-secondary w-100 py-2 border-0" data-bs-dismiss="modal">Close Buffer</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editModal<?php echo $s['id']; ?>" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form class="modal-content border-0 shadow-lg rounded-4" method="POST">
                <input type="hidden" name="edit_id" value="<?php echo $s['id']; ?>">
                <div class="modal-header border-0 p-4 pb-0">
                    <h5 class="fw-bold mb-0">Update Professional Credentials</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="label mb-2">FIRST NAME</label>
                            <input type="text" name="first_name" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo htmlspecialchars($s['first_name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">LAST NAME</label>
                            <input type="text" name="last_name" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo htmlspecialchars($s['last_name']); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="label mb-2">EMAIL</label>
                            <input type="email" name="email" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo htmlspecialchars($s['email']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">PHONE</label>
                            <input type="text" name="phone_number" class="form-control border-0 bg-light py-2 shadow-none fw-bold" value="<?php echo htmlspecialchars($s['phone_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="label mb-2">ASSIGNED UNIT</label>
                            <select name="department_id" class="form-select border-0 bg-light py-2 shadow-none fw-bold">
                                <?php foreach ($departments as $d): ?>
                                <option value="<?php echo $d['id']; ?>" <?php echo $d['id']==$s['department_id']?'selected':'';?>><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="label mb-2">RESET PASSWORD <small class="text-muted">(OPTIONAL)</small></label>
                            <input type="password" name="password" class="form-control border-0 bg-light py-2 shadow-none fw-bold" placeholder="Leave blank to maintain current">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4">
                    <button type="submit" name="edit_staff" class="btn btn-prof btn-prof-primary w-100 py-3">Commit Changes</button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="modal fade" id="addDeptModal" tabindex="-1">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <form class="modal-content border-0 shadow-lg rounded-4" method="POST">
                <div class="modal-header border-0 pb-0 px-4 pt-4"><h6 class="fw-bold mb-0">Add Unit</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body p-4">
                    <label class="label mb-2">UNIT NAME</label>
                    <input type="text" name="dept_name" class="form-control border-0 bg-light py-2 shadow-none fw-bold" required placeholder="e.g. Radiology">
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" name="add_dept" class="btn btn-prof btn-prof-primary w-100">Add Unit</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
