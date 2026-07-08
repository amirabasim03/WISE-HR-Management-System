<?php
// ====================== LEAVE REQUEST DETAILS ======================
if (isset($_GET['get_leave'])) {
    while (ob_get_level()) ob_end_clean();
    
    $conn = new mysqli("localhost", "root", "", "WISE");
    
    if ($conn->connect_error) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Database connection failed']);
        exit;
    }
    
    $id = intval($_GET['get_leave']);
    header('Content-Type: application/json');

    if ($id <= 0) {
        echo json_encode(['error' => 'Invalid leave ID']);
        exit;
    }

    $sql = "SELECT l.*, 
            e.first_name, e.last_name, e.email, e.employee_id,
            d.department_name,
            CONCAT(a.first_name, ' ', a.last_name) as approver_name,
            l.sick_certificate_path
            FROM LEAVE_REQUEST l
            INNER JOIN EMPLOYEE e ON l.employee_id = e.employee_id
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
            LEFT JOIN EMPLOYEE a ON l.approved_by = a.employee_id
            WHERE l.leave_id = ?";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        // Fix certificate path for admin subdirectory
if (!empty($row['sick_certificate_path'])) {
    $row['sick_certificate_path'] = '/wise/' . ltrim($row['sick_certificate_path'], '/');
}

echo json_encode($row);
    } else {
        echo json_encode(['error' => 'Leave request not found']);
    }

    $conn->close();
    exit;
}

// ====================== UPDATE LEAVE STATUS ======================
if (isset($_POST['action']) && $_POST['action'] == 'update_leave_status') {
    while (ob_get_level()) ob_end_clean();
    
    session_start();
    
    $conn = new mysqli("localhost", "root", "", "WISE");
    
    if ($conn->connect_error) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        exit;
    }
    
    $leave_id = intval($_POST['leave_id']);
    $status = $_POST['status'];
    $admin_id = intval($_POST['admin_id']);
    
    if (!isset($_SESSION['first_name']) || !isset($_SESSION['last_name'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Session expired. Please login again.']);
        exit;
    }
    
    $sql = "UPDATE LEAVE_REQUEST SET status = ?, approved_by = ?, approval_date = CURDATE() WHERE leave_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit;
    }
    
    $stmt->bind_param("sii", $status, $admin_id, $leave_id);
    
    if ($stmt->execute()) {
        $emp_sql = "SELECT l.employee_id, e.first_name, e.last_name 
                   FROM LEAVE_REQUEST l 
                   INNER JOIN EMPLOYEE e ON l.employee_id = e.employee_id 
                   WHERE l.leave_id = ?";
        $emp_stmt = $conn->prepare($emp_sql);
        if (!$emp_stmt) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Leave request ' . $status . ' successfully (but notification failed)']);
            exit;
        }
        
        $emp_stmt->bind_param("i", $leave_id);
        $emp_stmt->execute();
        $emp_result = $emp_stmt->get_result();
        $employee = $emp_result->fetch_assoc();
        
        if ($employee) {
            $notif_title = "Leave Request " . ucfirst($status);
            $notif_message = "Your leave request has been " . $status . " by " . $_SESSION['first_name'] . " " . $_SESSION['last_name'];
            $notif_type = ($status == 'approved') ? 'success' : (($status == 'rejected') ? 'error' : 'info');
            
            $notif_sql = "INSERT INTO NOTIFICATION (employee_id, title, message, type, related_entity, related_entity_id) 
                         VALUES (?, ?, ?, ?, 'leave', ?)";
            $notif_stmt = $conn->prepare($notif_sql);
            
            if ($notif_stmt) {
                $notif_stmt->bind_param("isssi", $employee['employee_id'], $notif_title, $notif_message, $notif_type, $leave_id);
                $notif_stmt->execute();
            }
        }
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Leave request ' . $status . ' successfully']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Error updating leave request: ' . $stmt->error]);
    }
    
    $conn->close();
    exit;
}





// ====================== EXPORT LEAVES TO CSV ======================
if (isset($_GET['export'])) {
    while (ob_get_level()) ob_end_clean();
    
    $conn = new mysqli("localhost", "root", "", "WISE");
    
    if ($conn->connect_error) {
        die("Connection failed");
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leave_requests_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, ['ID', 'Employee', 'Department', 'Leave Type', 'Start Date', 'End Date', 'Days', 'Status', 'Applied Date']);

    $status_filter = isset($_GET['status']) ? $_GET['status'] : '';
    $type_filter = isset($_GET['type']) ? $_GET['type'] : '';
    
    $sql = "SELECT l.leave_id, l.leave_type, l.start_date, l.end_date, l.days_count, l.status, l.created_date,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name
            FROM LEAVE_REQUEST l
            INNER JOIN EMPLOYEE e ON l.employee_id = e.employee_id
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
            WHERE 1=1";
    
    if (!empty($status_filter)) {
        $sql .= " AND l.status = '" . $conn->real_escape_string($status_filter) . "'";
    }
    
    if (!empty($type_filter)) {
        $sql .= " AND l.leave_type = '" . $conn->real_escape_string($type_filter) . "'";
    }
    
    $sql .= " ORDER BY l.created_date DESC";
    
    $result = $conn->query($sql);

    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['leave_id'],
            $row['employee_name'],
            $row['department_name'] ?? 'N/A',
            ucfirst($row['leave_type']),
            $row['start_date'],
            $row['end_date'],
            $row['days_count'],
            ucfirst($row['status']),
            date('Y-m-d', strtotime($row['created_date']))
        ]);
    }

    fclose($output);
    $conn->close();
    exit;
}

// ====================== NORMAL PAGE LOAD ======================
include_once 'frame.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "WISE";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get admin data
$admin_id = $_SESSION['employee_id'];
$admin_name = $_SESSION['first_name'] . " " . $_SESSION['last_name'];
$admin_email = $_SESSION['email'];
$admin_initial = strtoupper(substr($_SESSION['first_name'], 0, 1));

// Get notification count
$notif_sql = "SELECT COUNT(*) as count FROM NOTIFICATION WHERE employee_id = ? AND is_read = FALSE";
$notif_stmt = $conn->prepare($notif_sql);
$notif_stmt->bind_param("i", $admin_id);
$notif_stmt->execute();
$notif_result = $notif_stmt->get_result();
$notification_count = $notif_result->fetch_assoc()['count'];

// Get pending counts for badges
$pending_leaves_sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST WHERE status = 'pending'";
$pending_leaves_result = $conn->query($pending_leaves_sql);
$pending_leaves = $pending_leaves_result->fetch_assoc()['count'];

$pending_enrollments_sql = "SELECT COUNT(*) as count FROM ENROLLMENT WHERE status = 'pending'";
$pending_enrollments_result = $conn->query($pending_enrollments_sql);
$pending_enrollments = $pending_enrollments_result->fetch_assoc()['count'];

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Get leave statistics
$stats_sql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(CASE WHEN leave_type = 'annual' THEN days_count ELSE 0 END) as annual_days,
    SUM(CASE WHEN leave_type = 'sick' THEN days_count ELSE 0 END) as sick_days
    FROM LEAVE_REQUEST";
$stats_result = $conn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get leave requests with filters
$sql = "SELECT l.*, 
        e.first_name,
        e.last_name,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.email,
        d.department_name,
        CONCAT(a.first_name, ' ', a.last_name) as approver_name
        FROM LEAVE_REQUEST l
        INNER JOIN EMPLOYEE e ON l.employee_id = e.employee_id
        LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
        LEFT JOIN EMPLOYEE a ON l.approved_by = a.employee_id
        WHERE 1=1";


$params = [];
$types = "";

if (!empty($status_filter)) {
    $sql .= " AND l.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if (!empty($type_filter)) {
    $sql .= " AND l.leave_type = ?";
    $params[] = $type_filter;
    $types .= "s";
}

if (!empty($date_from)) {
    $sql .= " AND l.start_date >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if (!empty($date_to)) {
    $sql .= " AND l.end_date <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$sql .= " ORDER BY 
    CASE l.status 
        WHEN 'pending' THEN 1 
        WHEN 'approved' THEN 2 
        WHEN 'rejected' THEN 3 
        ELSE 4 
    END,
    l.created_date DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$leaves = $stmt->get_result();

// Get leave types for filter
$leave_types = ['annual', 'sick', 'maternity', 'paternity', 'unpaid', 'other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WISE · Leave Management</title>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- ApexCharts for beautiful charts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    
    <style>
        /* ========== GLOBAL STYLES (مطابقة لصفحة employees) ========== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #0f2b3c;
            --primary-light: #1e4a6b;
            --accent: #00b4b3;
            --accent-gradient: linear-gradient(145deg, #00b4b3, #006a6a);
            --success: #1f8b4c;
            --success-light: #e3f1e6;
            --warning: #e68a2e;
            --warning-light: #fff1dd;
            --danger: #c2413c;
            --danger-light: #ffe8e8;
            --info: #2c7da0;
            --purple: #7b4b9a;
            --gray-50: #fafcff;
            --gray-100: #f4f7fb;
            --gray-200: #e9ecf0;
            --gray-300: #dde1e6;
            --gray-400: #b0b7c2;
            --gray-500: #8a93a0;
            --gray-600: #6b7280;
            --gray-700: #4b5563;
            --gray-800: #1f2a41;
            --gray-900: #0b1a2a;
            --shadow: 0 8px 20px rgba(0,0,0,0.03);
            --shadow-lg: 0 20px 35px -8px rgba(0,180,179,0.1);
            --radius: 20px;
            --radius-lg: 30px;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f6fafd;
            color: var(--gray-800);
            line-height: 1.5;
        }

        /* ========== MAIN CONTENT ========== */
        .main-wrapper {
            max-width: 1600px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        /* Page Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-900);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-actions {
            display: flex;
            gap: 1rem;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: 24px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid var(--gray-200);
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-info h4 {
            font-size: 0.85rem;
            color: var(--gray-500);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-900);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            background: var(--gray-100);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--accent);
            font-size: 1.5rem;
        }

        /* Charts Row */
        .charts-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .chart-card {
            background: white;
            border-radius: 24px;
            padding: 1.5rem;
            border: 1px solid var(--gray-200);
            box-shadow: var(--shadow);
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .chart-header h3 {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .chart-container {
            height: 250px;
        }

        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: 20px;
            padding: 1.2rem 1.5rem;
            margin-bottom: 2rem;
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
            border: 1px solid var(--gray-200);
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--gray-100);
            padding: 0.3rem;
            border-radius: 40px;
            flex: 1;
            min-width: 150px;
        }

        .filter-group i {
            color: var(--gray-500);
            margin-left: 1rem;
        }

        .filter-select, .filter-input {
            background: transparent;
            border: none;
            padding: 0.7rem 1rem 0.7rem 0;
            font-size: 0.95rem;
            width: 100%;
            outline: none;
        }

        .date-range {
            display: flex;
            gap: 0.5rem;
            flex: 1.5;
        }

        .date-input {
            background: var(--gray-100);
            border-radius: 40px;
            padding: 0.3rem 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .date-input i {
            color: var(--gray-500);
        }

        .date-input input {
            background: transparent;
            border: none;
            padding: 0.7rem 0;
            font-size: 0.95rem;
            width: 120px;
            outline: none;
        }

        /* Action Bar */
        .action-bar {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .btn {
            padding: 0.7rem 1.5rem;
            border-radius: 40px;
            font-weight: 600;
            font-size: 0.9rem;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--accent-gradient);
            color: white;
        }

        .btn-outline {
            background: white;
            border: 1px solid var(--gray-300);
            color: var(--gray-700);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-danger {
            background: white;
            border: 1px solid var(--danger);
            color: var(--danger);
        }

        .btn-danger:hover {
            background: var(--danger);
            color: white;
        }

        .btn-primary:hover, .btn-outline:hover, .btn-success:hover, .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        /* Table */
        .table-container {
            background: white;
            border-radius: 30px;
            padding: 1.5rem;
            border: 1px solid var(--gray-200);
            box-shadow: var(--shadow);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1200px;
        }

        th {
            padding: 1rem;
            background: var(--gray-100);
            color: var(--gray-700);
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: left;
        }

        th:first-child { border-radius: 16px 0 0 16px; }
        th:last-child { border-radius: 0 16px 16px 0; }

        td {
            padding: 1rem;
            border-bottom: 1px solid var(--gray-200);
            color: var(--gray-700);
        }

        tr:hover td {
            background: var(--gray-50);
        }

        .employee-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .employee-avatar {
            width: 40px;
            height: 40px;
            background: var(--accent-gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1rem;
        }

        .status-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-badge.pending { 
            background: var(--warning-light); 
            color: var(--warning); 
            border: 1px solid var(--warning);
        }
        
        .status-badge.approved { 
            background: var(--success-light); 
            color: var(--success); 
            border: 1px solid var(--success);
        }
        
        .status-badge.rejected { 
            background: var(--danger-light); 
            color: var(--danger); 
            border: 1px solid var(--danger);
        }
        
        .status-badge.cancelled { 
            background: var(--gray-200); 
            color: var(--gray-600); 
            border: 1px solid var(--gray-400);
        }

        .type-badge {
            padding: 0.2rem 0.8rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            background: var(--gray-100);
            color: var(--gray-700);
        }

        .type-badge.annual { background: #e3f2fd; color: #1976d2; }
        .type-badge.sick { background: #fce4ec; color: #c2185b; }
        .type-badge.maternity { background: #f3e5f5; color: #7b1fa2; }
        .type-badge.paternity { background: #e8f5e8; color: #388e3c; }
        .type-badge.unpaid { background: #fff3e0; color: #f57c00; }
        .type-badge.other { background: #e0e0e0; color: #616161; }

        .action-group {
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .action-btn {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: none;
            background: var(--gray-100);
            color: var(--gray-700);
            cursor: pointer;
            transition: all 0.2s;
        }

        .action-btn:hover { transform: translateY(-2px); }
        .action-btn.view:hover { background: var(--info); color: white; }
        .action-btn.approve:hover { background: var(--success); color: white; }
        .action-btn.reject:hover { background: var(--danger); color: white; }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(5px);
            align-items: center;
            justify-content: center;
            z-index: 2000;
        }

        .modal-content {
            background: white;
            border-radius: 30px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 30px 60px rgba(0,0,0,0.2);
        }

        .modal-header {
            padding: 1.5rem 2rem;
            background: var(--accent-gradient);
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-radius: 30px 30px 0 0;
        }

        .modal-header h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.3rem;
        }

        .close-modal {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            font-size: 1.2rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-body {
            padding: 2rem;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            background: var(--gray-100);
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            border-radius: 0 0 30px 30px;
        }

        /* Leave Details */
        .leave-detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .detail-item {
            margin-bottom: 1rem;
        }

        .detail-label {
            font-size: 0.75rem;
            color: var(--gray-500);
            margin-bottom: 0.25rem;
        }

        .detail-value {
            font-weight: 600;
            color: var(--gray-800);
            font-size: 1rem;
        }

        .detail-value.large {
            font-size: 1.2rem;
            color: var(--accent);
        }

        .employee-profile {
            display: flex;
            align-items: center;
            gap: 1rem;
            background: var(--gray-100);
            padding: 1rem;
            border-radius: 16px;
            margin-bottom: 1.5rem;
        }

        .profile-avatar {
            width: 60px;
            height: 60px;
            background: var(--accent-gradient);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.5rem;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--gray-300);
            margin-bottom: 1rem;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--gray-600);
            margin-bottom: 1.5rem;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .charts-row { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .main-wrapper { padding: 0 1rem; }
            .date-range { flex-direction: column; }
        }

        /* Animation */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .stat-card, .chart-card, .table-container {
            animation: slideIn 0.5s ease-out;
        }

        /* Certificate link style */
        .certificate-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--gray-100);
            padding: 0.5rem 1rem;
            border-radius: 40px;
            text-decoration: none;
            color: var(--accent);
            font-weight: 500;
            transition: all 0.2s;
        }
        .certificate-link:hover {
            background: var(--accent);
            color: white;
            transform: translateY(-2px);
        }
    </style>
</head>
<body>

    <!-- ========== MAIN CONTENT ========== -->
    <div class="main-wrapper">
        
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-calendar-alt" style="color: var(--accent);"></i>
                Leave Management
            </h1>
            <div class="header-actions">
                <a href="?export=csv<?php 
                    $export_params = [];
                    if (!empty($status_filter)) $export_params[] = 'status=' . $status_filter;
                    if (!empty($type_filter)) $export_params[] = 'type=' . $type_filter;
                    echo !empty($export_params) ? '&' . implode('&', $export_params) : '';
                ?>" class="btn btn-outline">
                    <i class="fas fa-download"></i> Export CSV
                </a>
                <button class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print Report
                </button>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Total Requests</h4>
                    <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-file-alt"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Pending</h4>
                    <div class="stat-number" style="color: var(--warning);"><?php echo $stats['pending'] ?? 0; ?></div>
                </div>
                <div class="stat-icon" style="color: var(--warning);">
                    <i class="fas fa-clock"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Approved</h4>
                    <div class="stat-number" style="color: var(--success);"><?php echo $stats['approved'] ?? 0; ?></div>
                </div>
                <div class="stat-icon" style="color: var(--success);">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Total Days</h4>
                    <div class="stat-number"><?php echo ($stats['annual_days'] ?? 0) + ($stats['sick_days'] ?? 0); ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-sun"></i>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="charts-row">
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-pie" style="color: var(--accent);"></i> Leave Status Distribution</h3>
                    <span class="badge">Current</span>
                </div>
                <div id="statusChart" class="chart-container"></div>
            </div>
            
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-bar" style="color: var(--accent);"></i> Leave Types</h3>
                    <span class="badge">This Year</span>
                </div>
                <div id="typesChart" class="chart-container"></div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-group">
                <i class="fas fa-filter"></i>
                <select class="filter-select" id="statusFilter">
                    <option value="">All Status</option>
                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $status_filter == 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
            </div>
            
            <div class="filter-group">
                <i class="fas fa-tag"></i>
                <select class="filter-select" id="typeFilter">
                    <option value="">All Types</option>
                    <?php foreach ($leave_types as $type): ?>
                    <option value="<?php echo $type; ?>" <?php echo $type_filter == $type ? 'selected' : ''; ?>>
                        <?php echo ucfirst($type); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="date-range">
                <div class="date-input">
                    <i class="fas fa-calendar"></i>
                    <input type="date" id="dateFrom" value="<?php echo $date_from; ?>" placeholder="From">
                </div>
                <div class="date-input">
                    <i class="fas fa-calendar"></i>
                    <input type="date" id="dateTo" value="<?php echo $date_to; ?>" placeholder="To">
                </div>
            </div>
            
            <button class="btn btn-primary" onclick="applyFilters()">
                <i class="fas fa-search"></i> Apply
            </button>
            
            <button class="btn btn-outline" onclick="clearFilters()">
                <i class="fas fa-times"></i> Clear
            </button>
        </div>

        <!-- Leave Requests Table -->
        <div class="table-container">
            <?php if ($leaves && $leaves->num_rows > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Department</th>
                        <th>Leave Type</th>
                        <th>Duration</th>
                        <th>Days</th>
                        <th>Status</th>
                        <th>Applied</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($leave = $leaves->fetch_assoc()): 
                        $avatar = strtoupper(substr($leave['first_name'], 0, 1) . substr($leave['last_name'], 0, 1));
                        $start = new DateTime($leave['start_date']);
                        $end = new DateTime($leave['end_date']);
                        $duration = $start->format('M d') . ' - ' . $end->format('M d, Y');
                    ?>
                    <tr>
                        <td>
                            <div class="employee-info">
                                <div class="employee-avatar"><?php echo $avatar; ?></div>
                                <div>
                                    <div style="font-weight: 600;"><?php echo htmlspecialchars($leave['employee_name']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--gray-500);"><?php echo htmlspecialchars($leave['email']); ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($leave['department_name'] ?? 'N/A'); ?></td>
                        <td>
                            <span class="type-badge <?php echo $leave['leave_type']; ?>">
                                <?php echo ucfirst($leave['leave_type']); ?>
                            </span>
                        </td>
                        <td><?php echo $duration; ?></td>
                        <td><strong><?php echo $leave['days_count']; ?></strong> days</td>
                        <td>
                            <span class="status-badge <?php echo $leave['status']; ?>">
                                <i class="fas fa-<?php 
                                    echo $leave['status'] == 'pending' ? 'clock' : 
                                        ($leave['status'] == 'approved' ? 'check' : 
                                        ($leave['status'] == 'rejected' ? 'times' : 'ban')); 
                                ?>"></i>
                                <?php echo ucfirst($leave['status']); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($leave['created_date'])); ?></td>
                        <td style="text-align: center;">
                            <div class="action-group">
                                <button class="action-btn view" onclick="viewLeave(<?php echo $leave['leave_id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <?php if ($leave['status'] == 'pending'): ?>
                                <button class="action-btn approve" onclick="updateLeaveStatus(<?php echo $leave['leave_id']; ?>, 'approved')">
                                    <i class="fas fa-check"></i>
                                </button>
                                <button class="action-btn reject" onclick="updateLeaveStatus(<?php echo $leave['leave_id']; ?>, 'rejected')">
                                    <i class="fas fa-times"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No Leave Requests Found</h3>
                <p>There are no leave requests matching your criteria.</p>
                <button class="btn btn-primary" onclick="clearFilters()">
                    <i class="fas fa-redo"></i> Clear Filters
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ========== VIEW LEAVE MODAL ========== -->
    <div class="modal" id="viewModal">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
                <h3><i class="fas fa-calendar-check"></i> Leave Request Details</h3>
                <button class="close-modal" onclick="closeModal('viewModal')">&times;</button>
            </div>
            <div class="modal-body" id="viewContent">
                <!-- Loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal('viewModal')">Close</button>
                <div id="modalActionButtons"></div>
            </div>
        </div>
    </div>

    <!-- ========== CONFIRM STATUS UPDATE MODAL ========== -->
    <div class="modal" id="confirmModal">
        <div class="modal-content" style="max-width: 400px;">
            <div class="modal-header" style="background: linear-gradient(145deg, #e68a2e, #c2413c);">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirm Action</h3>
                <button class="close-modal" onclick="closeModal('confirmModal')">&times;</button>
            </div>
            <div class="modal-body" style="text-align: center;">
                <i class="fas fa-question-circle" style="font-size: 4rem; color: var(--warning); margin-bottom: 1rem;"></i>
                <h4 style="margin-bottom: 1rem;" id="confirmMessage">Are you sure?</h4>
                <input type="hidden" id="confirmLeaveId">
                <input type="hidden" id="confirmStatus">
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal('confirmModal')">Cancel</button>
                <button class="btn btn-primary" id="confirmActionBtn" onclick="executeStatusUpdate()">Confirm</button>
            </div>
        </div>
    </div>

    <script>
        // ========== MODAL FUNCTIONS ==========
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
        
        // ========== FILTER FUNCTIONS ==========
        function applyFilters() {
            let url = new URL(window.location.href);
            url.searchParams.set('status', document.getElementById('statusFilter').value);
            url.searchParams.set('type', document.getElementById('typeFilter').value);
            url.searchParams.set('date_from', document.getElementById('dateFrom').value);
            url.searchParams.set('date_to', document.getElementById('dateTo').value);
            window.location.href = url.toString();
        }
        
        function clearFilters() {
            window.location.href = window.location.pathname;
        }
        
        // ========== LEAVE FUNCTIONS ==========
        function viewLeave(id) {
            fetch(`?get_leave=${id}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        alert(data.error);
                        return;
                    }
                    
                    const avatar = (data.first_name[0] + data.last_name[0]).toUpperCase();
                    const startDate = new Date(data.start_date);
                    const endDate = new Date(data.end_date);
                    
                    // Build certificate link if exists (path already fixed by server)
                    let certificateHtml = '';
                    if (data.sick_certificate_path && data.sick_certificate_path !== null) {
                        certificateHtml = `
                            <div class="detail-item" style="grid-column: span 2;">
                                <div class="detail-label">Medical Certificate</div>
                                <div class="detail-value">
                                    <a href="${data.sick_certificate_path}" target="_blank" class="certificate-link">
                                        <i class="fas fa-file-medical"></i> Download / View Certificate
                                    </a>
                                </div>
                            </div>
                        `;
                    }
                    
                    const html = `
                        <div class="employee-profile">
                            <div class="profile-avatar">${avatar}</div>
                            <div>
                                <h4 style="font-weight: 700;">${data.first_name} ${data.last_name}</h4>
                                <p style="color: var(--gray-600); font-size: 0.85rem;">${data.email}</p>
                                <p style="color: var(--gray-600); font-size: 0.85rem;">${data.department_name || 'N/A'}</p>
                            </div>
                        </div>
                        
                        <div class="leave-detail-grid">
                            <div class="detail-item">
                                <div class="detail-label">Leave Type</div>
                                <div class="detail-value">
                                    <span class="type-badge ${data.leave_type}">${data.leave_type.charAt(0).toUpperCase() + data.leave_type.slice(1)}</span>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Status</div>
                                <div class="detail-value">
                                    <span class="status-badge ${data.status}">${data.status.charAt(0).toUpperCase() + data.status.slice(1)}</span>
                                </div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Start Date</div>
                                <div class="detail-value large">${startDate.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">End Date</div>
                                <div class="detail-value large">${endDate.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Duration</div>
                                <div class="detail-value"><strong>${data.days_count}</strong> days</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Applied On</div>
                                <div class="detail-value">${new Date(data.created_date).toLocaleDateString()}</div>
                            </div>
                            ${data.reason ? `
                            <div class="detail-item" style="grid-column: span 2;">
                                <div class="detail-label">Reason</div>
                                <div class="detail-value" style="background: var(--gray-100); padding: 1rem; border-radius: 12px;">${data.reason}</div>
                            </div>
                            ` : ''}
                            ${data.approver_name ? `
                            <div class="detail-item" style="grid-column: span 2;">
                                <div class="detail-label">Processed By</div>
                                <div class="detail-value">${data.approver_name} on ${new Date(data.approval_date).toLocaleDateString()}</div>
                            </div>
                            ` : ''}
                            ${certificateHtml}
                        </div>
                    `;
                    
                    document.getElementById('viewContent').innerHTML = html;
                    
                    // Add action buttons based on status
                    const actionButtons = document.getElementById('modalActionButtons');
                    if (data.status === 'pending') {
                        actionButtons.innerHTML = `
                            <button class="btn btn-success" onclick="updateLeaveStatus(${data.leave_id}, 'approved')">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            <button class="btn btn-danger" onclick="updateLeaveStatus(${data.leave_id}, 'rejected')">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        `;
                    } else {
                        actionButtons.innerHTML = '';
                    }
                    
                    openModal('viewModal');
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading leave details');
                });
        }
        
        function updateLeaveStatus(leaveId, status) {
            document.getElementById('confirmLeaveId').value = leaveId;
            document.getElementById('confirmStatus').value = status;
            document.getElementById('confirmMessage').innerHTML = `Are you sure you want to <strong>${status}</strong> this leave request?`;
            
            const confirmBtn = document.getElementById('confirmActionBtn');
            if (status === 'approved') {
                confirmBtn.className = 'btn btn-success';
                confirmBtn.innerHTML = '<i class="fas fa-check"></i> Approve';
            } else {
                confirmBtn.className = 'btn btn-danger';
                confirmBtn.innerHTML = '<i class="fas fa-times"></i> Reject';
            }
            
            openModal('confirmModal');
        }
        
        function executeStatusUpdate() {
            const leaveId = document.getElementById('confirmLeaveId').value;
            const status = document.getElementById('confirmStatus').value;
            const adminId = <?php echo $admin_id; ?>;
            
            const formData = new FormData();
            formData.append('action', 'update_leave_status');
            formData.append('leave_id', leaveId);
            formData.append('status', status);
            formData.append('admin_id', adminId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeModal('confirmModal');
                    closeModal('viewModal');
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert(data.message || 'Error updating leave status');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error updating leave status');
            });
        }
        
        // ========== CHARTS ==========
        document.addEventListener('DOMContentLoaded', function() {
            // Status Chart
            var statusOptions = {
                series: [<?php echo $stats['pending'] ?? 0; ?>, <?php echo $stats['approved'] ?? 0; ?>, <?php echo $stats['rejected'] ?? 0; ?>, <?php echo $stats['cancelled'] ?? 0; ?>],
                chart: {
                    type: 'donut',
                    height: 250,
                    fontFamily: 'Inter, sans-serif',
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 800
                    }
                },
                labels: ['Pending', 'Approved', 'Rejected', 'Cancelled'],
                colors: ['#e68a2e', '#1f8b4c', '#c2413c', '#6b7280'],
                legend: {
                    position: 'bottom',
                    fontSize: '12px'
                },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '70%',
                            labels: {
                                show: true,
                                total: {
                                    show: true,
                                    label: 'Total',
                                    fontSize: '14px',
                                    fontWeight: 600
                                }
                            }
                        }
                    }
                },
                dataLabels: {
                    enabled: false
                },
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            height: 200
                        }
                    }
                }]
            };

            var statusChart = new ApexCharts(document.querySelector("#statusChart"), statusOptions);
            statusChart.render();

            // Types Chart
            var typeOptions = {
                series: [{
                    name: 'Days',
                    data: [<?php echo $stats['annual_days'] ?? 0; ?>, <?php echo $stats['sick_days'] ?? 0; ?>]
                }],
                chart: {
                    type: 'bar',
                    height: 250,
                    fontFamily: 'Inter, sans-serif',
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 800
                    },
                    toolbar: {
                        show: false
                    }
                },
                plotOptions: {
                    bar: {
                        borderRadius: 8,
                        horizontal: false,
                        columnWidth: '50%'
                    }
                },
                dataLabels: {
                    enabled: false
                },
                xaxis: {
                    categories: ['Annual Leave', 'Sick Leave'],
                    labels: {
                        style: {
                            fontSize: '12px'
                        }
                    }
                },
                yaxis: {
                    title: {
                        text: 'Days'
                    }
                },
                colors: ['#00b4b3', '#7b4b9a'],
                legend: {
                    show: false
                }
            };

            var typesChart = new ApexCharts(document.querySelector("#typesChart"), typeOptions);
            typesChart.render();

            // Search on enter
            document.getElementById('dateFrom').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') applyFilters();
            });
            document.getElementById('dateTo').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') applyFilters();
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>