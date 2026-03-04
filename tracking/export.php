<?php
require_once 'includes/config.php';
require_once 'includes/functions.php';

if (!isLoggedIn()) redirect('login.php');

$type      = $_GET['type']      ?? 'attendance';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to']   ?? date('Y-m-d');
$dept_id   = $_GET['dept_id']   ?? '';

// Only admins can export all; staff export own data
if (!isAdmin()) redirect('staff_dashboard.php');

if ($type === 'attendance') {
    $where  = "WHERE a.date BETWEEN ? AND ?";
    $params = [$date_from, $date_to];
    if ($dept_id) { $where .= " AND s.department_id = ?"; $params[] = $dept_id; }

    $stmt = $pdo->prepare("SELECT s.staff_id, CONCAT(s.first_name,' ',s.last_name) as name,
                            d.name as department, r.name as role,
                            a.date, sh.name as shift, a.check_in, a.check_out, a.status,
                            a.is_late, a.ip_address
                            FROM attendance a
                            JOIN staff s ON a.staff_id = s.id
                            JOIN roles r ON s.role_id = r.id
                            LEFT JOIN departments d ON s.department_id = d.id
                            LEFT JOIN shifts sh ON a.shift_id = sh.id
                            $where ORDER BY a.date DESC, s.last_name");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $filename = "attendance_" . $date_from . "_to_" . $date_to . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Staff ID', 'Name', 'Department', 'Role', 'Date', 'Shift', 'Clock In', 'Clock Out', 'Status', 'Late', 'IP Address']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['staff_id'],
            $row['name'],
            $row['department'] ?? '',
            $row['role'],
            $row['date'],
            $row['shift'] ?? '',
            $row['check_in'] ? date('H:i:s', strtotime($row['check_in'])) : '',
            $row['check_out'] ? date('H:i:s', strtotime($row['check_out'])) : '',
            $row['status'],
            $row['is_late'] ? 'Yes' : 'No',
            $row['ip_address'] ?? '',
        ]);
    }
    fclose($out);

} elseif ($type === 'leave') {
    $rows = $pdo->query("SELECT s.staff_id, CONCAT(s.first_name,' ',s.last_name) as name,
                         d.name as department, lr.leave_type, lr.start_date, lr.end_date,
                         DATEDIFF(lr.end_date, lr.start_date)+1 as days,
                         lr.status, lr.reason, lr.applied_at
                         FROM leave_requests lr
                         JOIN staff s ON lr.staff_id = s.id
                         LEFT JOIN departments d ON s.department_id = d.id
                         ORDER BY lr.applied_at DESC")->fetchAll();

    $filename = "leave_report_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Staff ID', 'Name', 'Department', 'Leave Type', 'Start Date', 'End Date', 'Days', 'Status', 'Reason', 'Applied On']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['staff_id'], $row['name'], $row['department'] ?? '',
            $row['leave_type'], $row['start_date'], $row['end_date'], $row['days'],
            $row['status'], $row['reason'] ?? '', $row['applied_at']
        ]);
    }
    fclose($out);

} else {
    redirect('reports.php');
}
exit;
