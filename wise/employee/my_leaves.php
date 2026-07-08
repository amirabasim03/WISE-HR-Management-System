<?php
// my_leaves.php - Employee Leave Management

session_start();

// Check if user is logged in and is an employee
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'employee') {
    header("Location: ../login.php");
    exit();
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "WISE";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Session data
$employee_id = $_SESSION['employee_id'] ?? 0;
$first_name = $_SESSION['first_name'] ?? 'Employee';
$last_name  = $_SESSION['last_name'] ?? '';

// ========== HANDLE AJAX REQUEST FOR LEAVE DETAILS ==========
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_leave_details' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');

    $leave_id = (int) $_GET['id'];

    $sql = "SELECT 
                l.leave_id,
                l.leave_type,
                l.start_date,
                l.end_date,
                l.days_count,
                l.reason,
                l.status,
                DATE_FORMAT(l.created_date, '%Y-%m-%d %H:%i') AS created_date,
                DATE_FORMAT(l.approval_date, '%Y-%m-%d') AS approval_date,
                l.sick_certificate_path,
                CONCAT(a.first_name, ' ', a.last_name) AS approver_name
            FROM LEAVE_REQUEST l
            LEFT JOIN EMPLOYEE a ON l.approved_by = a.employee_id
            WHERE l.leave_id = ? AND l.employee_id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        echo json_encode([
            'success' => false,
            'message' => 'SQL prepare failed: ' . $conn->error
        ]);
        exit;
    }

    $stmt->bind_param("ii", $leave_id, $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        echo json_encode([
            'success' => true,
            'leave_id' => $row['leave_id'],
            'leave_type' => ucfirst($row['leave_type']),
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'days_count' => $row['days_count'],
            'reason' => $row['reason'],
            'status' => $row['status'],
            'created_date' => $row['created_date'],
            'approval_date' => $row['approval_date'],
            'sick_certificate_path' => $row['sick_certificate_path'],
            'approver_name' => $row['approver_name'] ?: '-'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Leave request not found'
        ]);
    }

    exit;
}

// بعد ما يخلص AJAX فقط، نكمل الصفحة الطبيعية
require_once 'frame.php';

// Set current page for active state
$current_page = 'my_leaves.php';

// ========== HANDLE LEAVE SUBMISSION ==========
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'submit_leave') {
        // Validate inputs
        $leave_type = $_POST['leave_type'] ?? '';
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? '';
        $reason = $_POST['reason'] ?? '';
        
        // Calculate days count
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $interval = $start->diff($end);
        $days_count = $interval->days + 1;
        
        // Validate dates
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        
        if (empty($leave_type) || empty($start_date) || empty($end_date)) {
            $error_message = "All fields are required";
        } elseif ($start < $today) {
            $error_message = "Start date cannot be in the past";
        } elseif ($end < $start) {
            $error_message = "End date must be after start date";
        } elseif ($days_count > 30) {
            $error_message = "Leave cannot exceed 30 days";
        } else {
            
            $check_sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST 
                          WHERE employee_id = ? 
                          AND status IN ('pending', 'approved')
                          AND (
                              (start_date BETWEEN ? AND ?) 
                              OR (end_date BETWEEN ? AND ?)
                              OR (? BETWEEN start_date AND end_date)
                          )";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("isssss", 
                $employee_id, $start_date, $end_date,
                $start_date, $end_date, $start_date
            );
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            $overlap_count = $check_result->fetch_assoc()['count'];
            
            if ($overlap_count > 0) {
                $error_message = "You already have a pending or approved leave during this period";
            } else {
                // Handle file upload for sick leave
$certificate_path = null;

if (isset($_FILES['sick_certificate']) && $_FILES['sick_certificate']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/wise/uploads/sick_certificates/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    $file_name = time() . '_' . $employee_id . '_' . basename($_FILES['sick_certificate']['name']);
    $target_file = $upload_dir . $file_name;
    $file_type = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $allowed_types = ['pdf', 'jpg', 'jpeg', 'png'];

    if (in_array($file_type, $allowed_types) && $_FILES['sick_certificate']['size'] <= 5 * 1024 * 1024) {
        if (move_uploaded_file($_FILES['sick_certificate']['tmp_name'], $target_file)) {
            $certificate_path = 'uploads/sick_certificates/' . $file_name;
        } else {
            $error_message = "Failed to upload attachment.";
        }
    } else {
        $error_message = "Invalid file type or size. Allowed: PDF, JPG, PNG (max 5MB).";
    }
}
                
               if (empty($error_message)) {
                    // Insert leave request
                    $insert_sql = "INSERT INTO LEAVE_REQUEST 
                                  (employee_id, leave_type, start_date, end_date, days_count, reason, status, sick_certificate_path) 
                                  VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)";
                    $insert_stmt = $conn->prepare($insert_sql);
                    $insert_stmt->bind_param("isssiss", 
                        $employee_id, $leave_type, $start_date, $end_date,
                        $days_count, $reason, $certificate_path
                    );
                    
                    if ($insert_stmt->execute()) {
                        $leave_id = $conn->insert_id;
                        
                        // Create notification for admins
                        $notif_sql = "INSERT INTO NOTIFICATION 
                                     (employee_id, title, message, type, related_entity, related_entity_id)
                                     SELECT 
                                         e.employee_id,
                                         'New Leave Request',
                                         CONCAT(?, ' ', ?, ' has submitted a ', ?, ' leave request'),
                                         'info',
                                         'leave',
                                         ?
                                     FROM EMPLOYEE e
                                     WHERE e.role = 'admin'";
                        $notif_stmt = $conn->prepare($notif_sql);
                        $notif_stmt->bind_param("sssi", $first_name, $last_name, $leave_type, $leave_id);
                        $notif_stmt->execute();
                        
                        $success_message = "Leave request submitted successfully!";
                    } else {
                        $error_message = "Error submitting leave request";
                    }
                }
            }
        }
    }
    
    elseif ($_POST['action'] === 'cancel_leave') {
        $leave_id = intval($_POST['leave_id']);
        
        $check_sql = "SELECT status FROM LEAVE_REQUEST 
                      WHERE leave_id = ? AND employee_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ii", $leave_id, $employee_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $leave = $check_result->fetch_assoc();
        
        if ($leave && $leave['status'] == 'pending') {
            $update_sql = "UPDATE LEAVE_REQUEST 
                          SET status = 'cancelled' 
                          WHERE leave_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("i", $leave_id);
            
            if ($update_stmt->execute()) {
                $success_message = "Leave request cancelled successfully";
            } else {
                $error_message = "Error cancelling leave request";
            }
        } else {
            $error_message = "Cannot cancel this leave request";
        }
    }
}

// ========== FETCH LEAVES DATA (all original queries) ==========
// 1. Leave statistics
$stats_query = "SELECT 
                    COUNT(*) as total_leaves,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_leaves,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_leaves,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_leaves,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_leaves,
                    SUM(CASE WHEN status = 'approved' THEN days_count ELSE 0 END) as total_days_taken,
                    SUM(CASE WHEN leave_type = 'annual' AND status = 'approved' THEN days_count ELSE 0 END) as annual_days,
                    SUM(CASE WHEN leave_type = 'sick' AND status = 'approved' THEN days_count ELSE 0 END) as sick_days
                FROM LEAVE_REQUEST 
                WHERE employee_id = ?";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bind_param("i", $employee_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

if (!$stats) {
    $stats = [
        'total_leaves' => 0,
        'pending_leaves' => 0,
        'approved_leaves' => 0,
        'rejected_leaves' => 0,
        'cancelled_leaves' => 0,
        'total_days_taken' => 0,
        'annual_days' => 0,
        'sick_days' => 0
    ];
}

$leave_balance = [
    'annual' => 30 - ($stats['annual_days'] ?? 0),
    'sick' => 15 - ($stats['sick_days'] ?? 0),
    'remaining' => 45 - (($stats['annual_days'] ?? 0) + ($stats['sick_days'] ?? 0))
];

// 3. Upcoming leaves
$upcoming_query = "SELECT 
                    leave_id,
                    leave_type,
                    start_date,
                    end_date,
                    days_count,
                    status,
                    DATEDIFF(start_date, CURDATE()) as days_until_start
                  FROM LEAVE_REQUEST 
                  WHERE employee_id = ? 
                    AND status IN ('pending', 'approved')
                    AND start_date >= CURDATE()
                  ORDER BY start_date ASC
                  LIMIT 3";
$upcoming_stmt = $conn->prepare($upcoming_query);
$upcoming_stmt->bind_param("i", $employee_id);
$upcoming_stmt->execute();
$upcoming_leaves = $upcoming_stmt->get_result();

// 4. Leave history with pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';

$count_sql = "SELECT COUNT(*) as total FROM LEAVE_REQUEST WHERE employee_id = ?";
$count_params = [$employee_id];
$count_types = "i";
if (!empty($status_filter)) { $count_sql .= " AND status = ?"; $count_params[] = $status_filter; $count_types .= "s"; }
if (!empty($type_filter)) { $count_sql .= " AND leave_type = ?"; $count_params[] = $type_filter; $count_types .= "s"; }
$count_stmt = $conn->prepare($count_sql);
$count_stmt->bind_param($count_types, ...$count_params);
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

$history_sql = "SELECT 
                    l.*,
                    DATEDIFF(l.start_date, CURDATE()) as days_until,
                    CONCAT(a.first_name, ' ', a.last_name) as approver_name
                FROM LEAVE_REQUEST l
                LEFT JOIN EMPLOYEE a ON l.approved_by = a.employee_id
                WHERE l.employee_id = ?";
$history_params = [$employee_id];
$history_types = "i";
if (!empty($status_filter)) { $history_sql .= " AND l.status = ?"; $history_params[] = $status_filter; $history_types .= "s"; }
if (!empty($type_filter)) { $history_sql .= " AND l.leave_type = ?"; $history_params[] = $type_filter; $history_types .= "s"; }
$history_sql .= " ORDER BY 
                    CASE l.status 
                        WHEN 'pending' THEN 1
                        WHEN 'approved' THEN 2
                        WHEN 'rejected' THEN 3
                        ELSE 4
                    END,
                    l.created_date DESC
                  LIMIT ? OFFSET ?";
$history_params[] = $limit; $history_params[] = $offset;
$history_types .= "ii";
$history_stmt = $conn->prepare($history_sql);
$history_stmt->bind_param($history_types, ...$history_params);
$history_stmt->execute();
$leave_history = $history_stmt->get_result();

// 5. Monthly trend for chart
$trend_query = "SELECT 
                    DATE_FORMAT(start_date, '%b') as month,
                    MONTH(start_date) as month_num,
                    YEAR(start_date) as year,
                    SUM(CASE WHEN status = 'approved' THEN days_count ELSE 0 END) as approved_days,
                    COUNT(*) as total_requests
                FROM LEAVE_REQUEST 
                WHERE employee_id = ? 
                    AND start_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                GROUP BY YEAR(start_date), MONTH(start_date)
                ORDER BY YEAR(start_date) DESC, MONTH(start_date) DESC
                LIMIT 6";
$trend_stmt = $conn->prepare($trend_query);
$trend_stmt->bind_param("i", $employee_id);
$trend_stmt->execute();
$trend_data = $trend_stmt->get_result();
$chart_months = [];
$chart_days = [];
while ($row = $trend_data->fetch_assoc()) {
    array_unshift($chart_months, $row['month'] . ' ' . $row['year']);
    array_unshift($chart_days, (int)$row['approved_days']);
}
if (empty($chart_months)) {
    $chart_months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
    $chart_days = [0, 0, 0, 0, 0, 0];
}

// 6. Leave type distribution for chart
$type_dist_query = "SELECT 
                        leave_type,
                        SUM(days_count) as total_days,
                        COUNT(*) as request_count
                    FROM LEAVE_REQUEST 
                    WHERE employee_id = ? 
                        AND status = 'approved'
                        AND YEAR(start_date) = YEAR(CURDATE())
                    GROUP BY leave_type
                    ORDER BY total_days DESC";
$type_dist_stmt = $conn->prepare($type_dist_query);
$type_dist_stmt->bind_param("i", $employee_id);
$type_dist_stmt->execute();
$type_dist = $type_dist_stmt->get_result();
$type_labels = [];
$type_values = [];
while ($row = $type_dist->fetch_assoc()) {
    $type_labels[] = ucfirst($row['leave_type']);
    $type_values[] = (int)$row['total_days'];
}
if (empty($type_labels)) {
    $type_labels = ['Annual', 'Sick', 'Other'];
    $type_values = [0, 0, 0];
}
?>
<!-- Additional Styles for My Leaves Page (original plus file upload style) -->
<style>
    /* ========== MY LEAVES SPECIFIC STYLES ========== */
    .leaves-dashboard {
        display: grid;
        grid-template-columns: repeat(12, 1fr);
        gap: 1.5rem;
        margin-top: 1.5rem;
    }

    /* Welcome Card */
    .welcome-card {
        grid-column: span 12;
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        border-radius: var(--radius-lg);
        padding: 2rem;
        color: white;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: var(--shadow-lg);
        position: relative;
        overflow: hidden;
    }
    .welcome-card::before {
        content: '✈️';
        position: absolute;
        bottom: -20px;
        right: -20px;
        font-size: 10rem;
        opacity: 0.1;
        transform: rotate(-15deg);
    }
    .welcome-content h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
    }
    .welcome-content p {
        opacity: 0.9;
        font-size: 1rem;
    }
    .balance-pill {
        background: rgba(255,255,255,0.2);
        backdrop-filter: blur(10px);
        padding: 1rem 2rem;
        border-radius: 60px;
        display: flex;
        align-items: center;
        gap: 2rem;
        border: 1px solid rgba(255,255,255,0.3);
    }
    .balance-item {
        text-align: center;
    }
    .balance-label {
        font-size: 0.8rem;
        opacity: 0.8;
    }
    .balance-value {
        font-size: 1.8rem;
        font-weight: 700;
        line-height: 1.2;
    }

    /* Stats Cards */
    .stat-card-modern {
        grid-column: span 3;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    .stat-card-modern:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-lg);
    }
    .stat-card-modern::after {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        width: 80px;
        height: 80px;
        background: linear-gradient(135deg, transparent 50%, rgba(0,180,179,0.1) 50%);
        border-radius: 0 0 0 80px;
    }
    .stat-icon-modern {
        width: 50px;
        height: 50px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        margin-bottom: 1rem;
    }
    .stat-value-modern {
        font-size: 2.2rem;
        font-weight: 800;
        color: var(--gray-800);
        line-height: 1.2;
    }
    .stat-label-modern {
        color: var(--gray-600);
        font-weight: 500;
        font-size: 0.9rem;
    }

    /* Balance Card */
    .balance-card {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .balance-card h3 {
        font-size: 1.2rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .balance-card h3 i {
        color: var(--accent);
    }
    .balance-progress {
        margin: 1.5rem 0;
    }
    .progress-item {
        margin-bottom: 1.2rem;
    }
    .progress-header {
        display: flex;
        justify-content: space-between;
        margin-bottom: 0.3rem;
        font-size: 0.9rem;
    }
    .progress-bar-container {
        height: 8px;
        background: var(--gray-200);
        border-radius: 20px;
        overflow: hidden;
    }
    .progress-bar-fill {
        height: 100%;
        border-radius: 20px;
        transition: width 0.3s ease;
    }
    .progress-bar-fill.annual { background: var(--accent); }
    .progress-bar-fill.sick { background: var(--warning); }
    .progress-bar-fill.remaining { background: var(--success); }

    /* Quick Apply Card */
    .quick-apply-card {
        grid-column: span 4;
        background: linear-gradient(145deg, #ffffff, var(--gray-100));
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .quick-apply-card h3 {
        font-size: 1.2rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .quick-apply-card h3 i {
        color: var(--accent);
    }
    .quick-apply-card p {
        color: var(--gray-600);
        margin-bottom: 1rem;
    }
    .leave-type-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.8rem;
        margin: 1.2rem 0;
    }
    .leave-type-btn {
        padding: 1rem 0.5rem;
        background: white;
        border: 1px solid var(--gray-200);
        border-radius: 16px;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s;
    }
    .leave-type-btn:hover {
        transform: translateY(-3px);
        border-color: var(--accent);
        box-shadow: 0 8px 20px rgba(0,180,179,0.15);
    }
    .leave-type-btn.active {
        background: var(--accent);
        border-color: var(--accent);
        color: white;
    }
    .leave-type-btn i {
        font-size: 1.5rem;
        margin-bottom: 0.3rem;
        display: block;
    }
    .leave-type-btn span {
        font-size: 0.8rem;
        font-weight: 600;
    }

    /* Upcoming Card */
    .upcoming-card {
        grid-column: span 4;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
    }
    .upcoming-card h3 {
        font-size: 1.2rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .upcoming-card h3 i {
        color: var(--accent);
    }
    .upcoming-item {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1rem 0;
        border-bottom: 1px solid var(--gray-200);
    }
    .upcoming-item:last-child {
        border-bottom: none;
    }
    .upcoming-date {
        min-width: 60px;
        height: 60px;
        background: var(--primary-soft);
        border-radius: 16px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }
    .upcoming-date .day {
        font-size: 1.3rem;
        font-weight: 700;
        color: var(--primary);
        line-height: 1;
    }
    .upcoming-date .month {
        font-size: 0.7rem;
        color: var(--gray-600);
    }
    .upcoming-info {
        flex: 1;
    }
    .upcoming-info h4 {
        font-weight: 600;
        color: var(--gray-800);
        margin-bottom: 0.2rem;
    }
    .upcoming-info p {
        font-size: 0.8rem;
        color: var(--gray-600);
    }

    /* Charts Row */
    .charts-row {
        grid-column: span 12;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
    }
    .chart-card {
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        height: 300px;
        position: relative;
    }
    .chart-card h3 {
        font-size: 1.1rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .chart-card h3 i {
        color: var(--accent);
    }
    .chart-card canvas {
        height: 200px !important;
        width: 100% !important;
        display: block;
    }

    /* Filter Bar */
    .filter-bar {
        grid-column: span 12;
        background: white;
        border-radius: 60px;
        padding: 0.8rem 1.5rem;
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        align-items: center;
        border: 1px solid var(--gray-200);
        box-shadow: var(--shadow);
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
    .filter-select {
        background: transparent;
        border: none;
        padding: 0.7rem 1rem 0.7rem 0;
        font-size: 0.95rem;
        width: 100%;
        outline: none;
        cursor: pointer;
    }
    .filter-select option {
        padding: 0.5rem;
    }

    /* Table */
    .table-card {
        grid-column: span 12;
        background: white;
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        box-shadow: var(--shadow);
        border: 1px solid var(--gray-200);
        overflow-x: auto;
    }
    .table-card h3 {
        font-size: 1.2rem;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .table-card h3 i {
        color: var(--accent);
    }
    .leaves-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 900px;
    }
    .leaves-table th {
        padding: 1rem;
        background: var(--gray-100);
        color: var(--gray-700);
        font-weight: 600;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        text-align: left;
    }
    .leaves-table td {
        padding: 1rem;
        border-bottom: 1px solid var(--gray-200);
        color: var(--gray-700);
        vertical-align: middle;
    }
    .leaves-table tr:hover td {
        background: var(--gray-50);
    }
    .leaves-table td strong {
        font-weight: 700;
        color: var(--gray-800);
    }

    /* Action Buttons in Table */
    .action-btn {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        border: none;
        background: var(--gray-100);
        color: var(--gray-700);
        cursor: pointer;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin: 0 2px;
    }
    .action-btn.view:hover {
        background: var(--info);
        color: white;
        transform: translateY(-2px);
    }
    .action-btn.approve:hover {
        background: var(--success);
        color: white;
        transform: translateY(-2px);
    }
    .action-btn.reject:hover {
        background: var(--danger);
        color: white;
        transform: translateY(-2px);
    }
    .action-btn i {
        font-size: 1rem;
    }

    /* Status Badges */
    .status-badge-modern {
        padding: 0.4rem 1rem;
        border-radius: 30px;
        font-size: 0.75rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: none;
    }
    .status-badge-modern.pending { 
        background: var(--warning-light); 
        color: var(--warning); 
    }
    .status-badge-modern.approved { 
        background: var(--success-light); 
        color: var(--success); 
    }
    .status-badge-modern.rejected { 
        background: var(--danger-light); 
        color: var(--danger); 
    }
    .status-badge-modern.cancelled { 
        background: var(--gray-200); 
        color: var(--gray-600); 
    }

    /* Type Badges */
    .type-badge-modern {
        padding: 0.2rem 0.8rem;
        border-radius: 20px;
        font-size: 0.7rem;
        font-weight: 600;
        display: inline-block;
    }
    .type-badge-modern.annual { background: #e3f2fd; color: #1976d2; }
    .type-badge-modern.sick { background: #fce4ec; color: #c2185b; }
    .type-badge-modern.maternity { background: #f3e5f5; color: #7b1fa2; }
    .type-badge-modern.paternity { background: #e8f5e8; color: #388e3c; }
    .type-badge-modern.unpaid { background: #fff3e0; color: #f57c00; }
    .type-badge-modern.other { background: #e0e0e0; color: #616161; }

    /* Pagination */
    .pagination {
        display: flex;
        gap: 0.5rem;
        justify-content: flex-end;
        margin-top: 1.5rem;
    }
    .page-link {
        padding: 0.5rem 1rem;
        border-radius: 40px;
        background: white;
        border: 1px solid var(--gray-200);
        color: var(--gray-700);
        text-decoration: none;
        transition: all 0.2s;
        font-weight: 500;
        min-width: 40px;
        text-align: center;
    }
    .page-link:hover {
        background: var(--accent);
        color: white;
        border-color: var(--accent);
        transform: translateY(-2px);
    }
    .page-link.active {
        background: var(--accent);
        color: white;
        border-color: var(--accent);
    }

    /* Modal */
    .apply-modal {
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
    .modal-content-modern {
        background: white;
        border-radius: 30px;
        width: 90%;
        max-width: 500px;
        max-height: 90vh;
        overflow-y: auto;
        animation: modalSlideIn 0.3s ease;
        box-shadow: 0 30px 60px rgba(0,0,0,0.3);
    }
    @keyframes modalSlideIn {
        from {
            opacity: 0;
            transform: translateY(-30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    .modal-header-modern {
        padding: 1.5rem 2rem;
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        color: white;
        border-radius: 30px 30px 0 0;
    }
    .modal-header-modern h3 {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 1.3rem;
    }
    .modal-body-modern {
        padding: 2rem;
    }
    .form-group {
        margin-bottom: 1.5rem;
    }
    .form-group label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 600;
        color: var(--gray-700);
    }
    .form-group label i {
        color: var(--accent);
        margin-right: 5px;
    }
    .form-control-modern {
        width: 100%;
        padding: 0.8rem 1rem;
        border: 1.5px solid var(--gray-200);
        border-radius: 16px;
        font-size: 1rem;
        transition: all 0.2s;
        font-family: 'Inter', sans-serif;
    }
    .form-control-modern:focus {
        border-color: var(--accent);
        outline: none;
        box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
    }
    textarea.form-control-modern {
        min-height: 100px;
        resize: vertical;
    }
    select.form-control-modern {
        cursor: pointer;
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%236b7280' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 1rem center;
        background-size: 16px;
    }
    .modal-footer-modern {
        padding: 1.5rem 2rem;
        background: var(--gray-100);
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
        border-radius: 0 0 30px 30px;
    }

    /* Buttons */
    .btn {
        padding: 0.7rem 1.8rem;
        border-radius: 50px;
        font-weight: 600;
        font-size: 0.9rem;
        border: 1px solid transparent;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        text-decoration: none;
        font-family: 'Inter', sans-serif;
    }
    .btn-primary {
        background: var(--accent-gradient);
        color: white;
        box-shadow: 0 8px 16px rgba(0,180,179,0.25);
    }
    .btn-primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 16px 25px rgba(0,180,179,0.35);
    }
    .btn-outline {
        background: white;
        border: 1px solid var(--gray-300);
        color: var(--gray-700);
    }
    .btn-outline:hover {
        background: var(--gray-100);
        border-color: var(--gray-400);
        transform: translateY(-2px);
    }
    .btn-success {
        background: var(--success);
        color: white;
    }
    .btn-success:hover {
        background: #1e6b3f;
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(31,139,76,0.3);
    }
    .btn-warning {
        background: var(--warning);
        color: white;
    }
    .btn-warning:hover {
        background: #b24f1a;
        transform: translateY(-2px);
    }

    /* Badge */
    .badge {
        padding: 0.3rem 1rem;
        border-radius: 30px;
        font-size: 0.7rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .badge-info {
        background: var(--info-light);
        color: var(--info);
        border: 1px solid var(--info);
    }
    .badge-warning {
        background: var(--warning-light);
        color: var(--warning);
        border: 1px solid var(--warning);
    }
    .badge-success {
        background: var(--success-light);
        color: var(--success);
        border: 1px solid var(--success);
    }

    /* Empty State */
    .empty-state-modern {
        text-align: center;
        padding: 3rem;
        color: var(--gray-500);
    }
    .empty-state-modern i {
        font-size: 4rem;
        margin-bottom: 1rem;
        opacity: 0.3;
        color: var(--gray-400);
    }
    .empty-state-modern h4 {
        margin-bottom: 0.5rem;
        color: var(--gray-700);
    }
    .empty-state-modern p {
        color: var(--gray-600);
        margin-bottom: 1.5rem;
    }

    /* Days Preview */
    #daysPreview {
        background: var(--gray-50);
        padding: 1rem;
        border-radius: 16px;
        margin-top: 1rem;
    }
    #daysPreview label {
        color: var(--gray-700);
        font-weight: 600;
    }
    #daysCount {
        font-weight: 700;
        color: var(--accent);
        font-size: 1.2rem;
    }

    /* Leave Balance in Modal */
    #leaveBalanceInfo {
        background: var(--gray-100);
        padding: 1rem;
        border-radius: 16px;
        margin-top: 1rem;
    }
    #leaveBalanceInfo div {
        display: flex;
        justify-content: space-between;
        margin-bottom: 0.5rem;
    }
    #leaveBalanceInfo div:last-child {
        margin-bottom: 0;
    }

    /* File upload group */
    .file-upload-group {
        margin-top: 1rem;
        padding: 1rem;
        background: #f8f9fa;
        border-radius: 16px;
        border: 1px dashed var(--gray-300);
    }
    .file-info {
        font-size: 0.8rem;
        color: var(--gray-500);
        margin-top: 0.3rem;
    }

    /* Responsive */
    @media (max-width: 1200px) {
        .stat-card-modern { grid-column: span 6; }
        .balance-card { grid-column: span 6; }
        .quick-apply-card { grid-column: span 6; }
        .upcoming-card { grid-column: span 6; }
        .filter-bar { border-radius: 30px; }
    }
    @media (max-width: 992px) {
        .welcome-card { flex-direction: column; gap: 1.5rem; }
        .balance-pill { width: 100%; justify-content: center; }
    }
    @media (max-width: 768px) {
        .stat-card-modern { grid-column: span 12; }
        .balance-card { grid-column: span 12; }
        .quick-apply-card { grid-column: span 12; }
        .upcoming-card { grid-column: span 12; }
        .charts-row { grid-template-columns: 1fr; }
        .filter-bar { flex-direction: column; align-items: stretch; }
        .filter-group { min-width: 100%; }
        .btn { width: 100%; justify-content: center; }
        .modal-content-modern { width: 95%; }
    }
    @media (max-width: 480px) {
        .balance-pill { flex-direction: column; gap: 1rem; }
        .balance-item { width: 100%; }
        .leave-type-grid { grid-template-columns: 1fr; }
    }

    /* Toast Notifications */
    .toast-notification {
        position: fixed;
        top: 90px;
        right: 30px;
        color: white;
        padding: 1rem 1.5rem;
        border-radius: 50px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        z-index: 9999;
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 500;
        animation: slideInRight 0.3s ease;
    }
    .toast-success {
        background: var(--success);
        border-left: 4px solid #0a4620;
    }
    .toast-error {
        background: var(--danger);
        border-left: 4px solid #8b2e2e;
    }
    .toast-warning {
        background: var(--warning);
        border-left: 4px solid #8b4e1a;
    }
    .toast-info {
        background: var(--info);
        border-left: 4px solid #1a4b6e;
    }
    @keyframes slideInRight {
        from {
            opacity: 0;
            transform: translateX(30px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    @keyframes slideOutRight {
        from {
            opacity: 1;
            transform: translateX(0);
        }
        to {
            opacity: 0;
            transform: translateX(30px);
        }
    }

    /* Additional Utility Classes */
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .mt-2 { margin-top: 0.5rem; }
    .mt-3 { margin-top: 1rem; }
    .mt-4 { margin-top: 1.5rem; }
    .mb-2 { margin-bottom: 0.5rem; }
    .mb-3 { margin-bottom: 1rem; }
    .mb-4 { margin-bottom: 1.5rem; }
    .w-100 { width: 100%; }
    .d-flex { display: flex; }
    .align-center { align-items: center; }
    .justify-between { justify-content: space-between; }
    .gap-2 { gap: 0.5rem; }
    .gap-3 { gap: 1rem; }
</style>


<!-- ========== MY LEAVES DASHBOARD ========== -->
<div class="leaves-dashboard">

    <!-- Welcome Card with Leave Balance -->
    <div class="welcome-card">
        <div class="welcome-content">
            <h1>My Leave Requests</h1>
            <p>Manage your time off and track your leave balance</p>
        </div>
        <div class="balance-pill">
            <div class="balance-item">
                <div class="balance-label">Annual Left</div>
                <div class="balance-value"><?php echo max(0, $leave_balance['annual']); ?></div>
            </div>
            <div class="balance-item">
                <div class="balance-label">Sick Left</div>
                <div class="balance-value"><?php echo max(0, $leave_balance['sick']); ?></div>
            </div>
            <div class="balance-item">
                <div class="balance-label">Total Left</div>
                <div class="balance-value"><?php echo max(0, $leave_balance['remaining']); ?></div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #E8F0FE; color: var(--primary);">
            <i class="fas fa-calendar-alt"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['total_leaves'] ?? 0; ?></div>
        <div class="stat-label-modern">Total Requests</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #FEF2E0; color: var(--warning);">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['pending_leaves'] ?? 0; ?></div>
        <div class="stat-label-modern">Pending</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #E6F7EC; color: var(--success);">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['approved_leaves'] ?? 0; ?></div>
        <div class="stat-label-modern">Approved</div>
    </div>

    <div class="stat-card-modern">
        <div class="stat-icon-modern" style="background: #F0E7FF; color: var(--purple);">
            <i class="fas fa-sun"></i>
        </div>
        <div class="stat-value-modern"><?php echo $stats['total_days_taken'] ?? 0; ?></div>
        <div class="stat-label-modern">Days Taken</div>
    </div>

    <!-- Leave Balance Progress -->
    <div class="balance-card">
        <h3 style="font-size: 1.2rem; margin-bottom: 1rem;">
            <i class="fas fa-chart-pie" style="color: var(--accent);"></i> Leave Balance
        </h3>
        <div class="balance-progress">
            <div class="progress-item">
                <div class="progress-header">
                    <span>Annual Leave</span>
                    <span><?php echo $stats['annual_days'] ?? 0; ?> / 30 days</span>
                </div>
                <div class="progress-bar-container">
                    <div class="progress-bar-fill annual" style="width: <?php echo min(100, (($stats['annual_days'] ?? 0) / 30 * 100)); ?>%"></div>
                </div>
            </div>
            <div class="progress-item">
                <div class="progress-header">
                    <span>Sick Leave</span>
                    <span><?php echo $stats['sick_days'] ?? 0; ?> / 15 days</span>
                </div>
                <div class="progress-bar-container">
                    <div class="progress-bar-fill sick" style="width: <?php echo min(100, (($stats['sick_days'] ?? 0) / 15 * 100)); ?>%"></div>
                </div>
            </div>
            <div class="progress-item">
                <div class="progress-header">
                    <span>Remaining</span>
                    <span><?php echo max(0, $leave_balance['remaining']); ?> / 45 days</span>
                </div>
                <div class="progress-bar-container">
                    <div class="progress-bar-fill remaining" style="width: <?php echo max(0, ($leave_balance['remaining'] / 45 * 100)); ?>%"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Apply Card -->
    <div class="quick-apply-card">
        <h3 style="font-size: 1.2rem; margin-bottom: 1rem;">
            <i class="fas fa-bolt" style="color: var(--accent);"></i> Quick Apply
        </h3>
        <p style="color: var(--gray-600); margin-bottom: 1rem;">Select leave type to apply</p>
        
        <div class="leave-type-grid">
            <div class="leave-type-btn" onclick="openApplyModal('annual')">
                <i class="fas fa-umbrella-beach"></i>
                <span>Annual</span>
            </div>
            <div class="leave-type-btn" onclick="openApplyModal('sick')">
                <i class="fas fa-thermometer-half"></i>
                <span>Sick</span>
            </div>
            <div class="leave-type-btn" onclick="openApplyModal('maternity')">
                <i class="fas fa-baby"></i>
                <span>Maternity</span>
            </div>
            <div class="leave-type-btn" onclick="openApplyModal('paternity')">
                <i class="fas fa-father"></i>
                <span>Paternity</span>
            </div>
            <div class="leave-type-btn" onclick="openApplyModal('unpaid')">
                <i class="fas fa-coins"></i>
                <span>Unpaid</span>
            </div>
            <div class="leave-type-btn" onclick="openApplyModal('other')">
                <i class="fas fa-ellipsis-h"></i>
                <span>Other</span>
            </div>
        </div>
        
        <button class="btn btn-primary" style="width: 100%; margin-top: 1rem;" onclick="openApplyModal()">
            <i class="fas fa-plus"></i> New Leave Request
        </button>
    </div>

    <!-- Upcoming Leaves -->
    <div class="upcoming-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h3 style="font-size: 1.2rem;">
                <i class="fas fa-calendar-check" style="color: var(--accent);"></i> Upcoming Leaves
            </h3>
            <span class="badge-info badge">Next 3</span>
        </div>
        
        <?php if ($upcoming_leaves && $upcoming_leaves->num_rows > 0): ?>
            <?php while($leave = $upcoming_leaves->fetch_assoc()): 
                $start = new DateTime($leave['start_date']);
            ?>
            <div class="upcoming-item">
                <div class="upcoming-date">
                    <span class="day"><?php echo $start->format('d'); ?></span>
                    <span class="month"><?php echo $start->format('M'); ?></span>
                </div>
                <div class="upcoming-info">
                    <h4><?php echo ucfirst($leave['leave_type']); ?> Leave</h4>
                    <p><?php echo $leave['days_count']; ?> days • 
                        <?php echo $leave['days_until_start'] > 0 ? "Starts in {$leave['days_until_start']} days" : 'Starting soon'; ?>
                    </p>
                </div>
                <span class="status-badge-modern <?php echo $leave['status']; ?>">
                    <?php echo ucfirst($leave['status']); ?>
                </span>
            </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="empty-state-modern">
                <i class="fas fa-calendar-times"></i>
                <p>No upcoming leaves</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Charts Row -->
    <div class="charts-row">
        <div class="chart-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3 style="font-size: 1.1rem;">
                    <i class="fas fa-chart-line" style="color: var(--accent);"></i> Leave Trend
                </h3>
                <span class="badge">Last 6 months</span>
            </div>
            <canvas id="trendChart" style="width: 100%; height: 200px;"></canvas>
        </div>
        
        <div class="chart-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3 style="font-size: 1.1rem;">
                    <i class="fas fa-chart-pie" style="color: var(--accent);"></i> Leave Distribution
                </h3>
                <span class="badge">This year</span>
            </div>
            <canvas id="distributionChart" style="width: 100%; height: 200px;"></canvas>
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
                <option value="annual" <?php echo $type_filter == 'annual' ? 'selected' : ''; ?>>Annual</option>
                <option value="sick" <?php echo $type_filter == 'sick' ? 'selected' : ''; ?>>Sick</option>
                <option value="maternity" <?php echo $type_filter == 'maternity' ? 'selected' : ''; ?>>Maternity</option>
                <option value="paternity" <?php echo $type_filter == 'paternity' ? 'selected' : ''; ?>>Paternity</option>
                <option value="unpaid" <?php echo $type_filter == 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                <option value="other" <?php echo $type_filter == 'other' ? 'selected' : ''; ?>>Other</option>
            </select>
        </div>
        
        <button class="btn btn-primary" onclick="applyFilters()">
            <i class="fas fa-search"></i> Apply Filters
        </button>
        
        <button class="btn btn-outline" onclick="clearFilters()">
            <i class="fas fa-redo"></i> Reset
        </button>
        
        <a href="?export=csv<?php 
            echo !empty($status_filter) ? '&status=' . $status_filter : '';
            echo !empty($type_filter) ? '&type=' . $type_filter : '';
        ?>" class="btn btn-outline" style="margin-left: auto;">
            <i class="fas fa-download"></i> Export
        </a>
    </div>

    <!-- Leave History Table -->
    <div class="table-card">
        <h3 style="font-size: 1.2rem; margin-bottom: 1.5rem;">
            <i class="fas fa-history" style="color: var(--accent);"></i> Leave History
        </h3>
        
        <?php if ($leave_history && $leave_history->num_rows > 0): ?>
        <table class="leaves-table">
            <thead>
                <tr>
                    <th>Leave Type</th>
                    <th>Duration</th>
                    <th>Days</th>
                    <th>Status</th>
                    <th>Applied On</th>
                    <th>Processed By</th>
                    <th style="text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while($leave = $leave_history->fetch_assoc()): 
                    $start = new DateTime($leave['start_date']);
                    $end = new DateTime($leave['end_date']);
                    $duration = $start->format('M d') . ' - ' . $end->format('M d, Y');
                ?>
                <tr>
                    <td>
                        <span class="type-badge-modern <?php echo $leave['leave_type']; ?>">
                            <?php echo ucfirst($leave['leave_type']); ?>
                        </span>
                    </td>
                    <td><?php echo $duration; ?></td>
                    <td><strong><?php echo $leave['days_count']; ?></strong></td>
                    <td>
                        <span class="status-badge-modern <?php echo $leave['status']; ?>">
                            <i class="fas fa-<?php 
                                echo $leave['status'] == 'pending' ? 'clock' : 
                                    ($leave['status'] == 'approved' ? 'check' : 
                                    ($leave['status'] == 'rejected' ? 'times' : 'ban')); 
                            ?>"></i>
                            <?php echo ucfirst($leave['status']); ?>
                        </span>
                    </td>
                    <td><?php echo date('M d, Y', strtotime($leave['created_date'])); ?></td>
                    <td>
                        <?php echo $leave['approver_name'] ? htmlspecialchars($leave['approver_name']) : '-'; ?>
                    </td>
                    <td style="text-align: center;">
                        <button class="action-btn view" onclick="viewLeaveDetails(<?php echo $leave['leave_id']; ?>)" title="View Details">
                            <i class="fas fa-eye"></i>
                        </button>
                        <?php if ($leave['status'] == 'pending'): ?>
                        <button class="action-btn reject" onclick="cancelLeave(<?php echo $leave['leave_id']; ?>)" title="Cancel Request">
                            <i class="fas fa-times"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?page=<?php echo $i; ?><?php 
                echo !empty($status_filter) ? '&status=' . $status_filter : '';
                echo !empty($type_filter) ? '&type=' . $type_filter : '';
            ?>" class="page-link <?php echo $page == $i ? 'active' : ''; ?>">
                <?php echo $i; ?>
            </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
        
        <?php else: ?>
        <div class="empty-state-modern">
            <i class="fas fa-calendar-times"></i>
            <h4 style="margin-bottom: 0.5rem;">No Leave Requests Found</h4>
            <p style="color: var(--gray-600); margin-bottom: 1rem;">You haven't submitted any leave requests yet.</p>
            <button class="btn btn-primary" onclick="openApplyModal()">
                <i class="fas fa-plus"></i> Apply for Leave
            </button>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========== APPLY LEAVE MODAL (with file upload) ========== -->
<div class="apply-modal" id="applyModal">
    <div class="modal-content-modern">
        <div class="modal-header-modern">
            <h3 style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-calendar-plus"></i> New Leave Request
            </h3>
        </div>
        <form method="POST" id="leaveForm" enctype="multipart/form-data">
            <input type="hidden" name="action" value="submit_leave">
            <div class="modal-body-modern">
                <div class="form-group">
                    <label><i class="fas fa-tag" style="color: var(--accent); margin-right: 5px;"></i> Leave Type</label>
                    <select name="leave_type" id="modalLeaveType" class="form-control-modern" required>
                        <option value="annual">Annual Leave</option>
                        <option value="sick">Sick Leave</option>
                        <option value="maternity">Maternity Leave</option>
                        <option value="paternity">Paternity Leave</option>
                        <option value="unpaid">Unpaid Leave</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-calendar-alt" style="color: var(--accent); margin-right: 5px;"></i> Start Date</label>
                    <input type="date" name="start_date" id="startDate" class="form-control-modern" min="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-calendar-alt" style="color: var(--accent); margin-right: 5px;"></i> End Date</label>
                    <input type="date" name="end_date" id="endDate" class="form-control-modern" min="<?php echo date('Y-m-d'); ?>" required>
                </div>
                
                <div class="form-group" id="daysPreview" style="display: none;">
                    <label><i class="fas fa-calculator" style="color: var(--accent); margin-right: 5px;"></i> Days Count</label>
                    <div class="form-control-modern" style="background: var(--gray-100);" id="daysCount">0 days</div>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-align-left" style="color: var(--accent); margin-right: 5px;"></i> Reason</label>
                    <textarea name="reason" class="form-control-modern" rows="3" placeholder="Please provide a reason for your leave request..." required></textarea>
                </div>
                
                <!-- File upload for sick leave (hidden by default) -->
<div class="form-group file-upload-group" id="sickCertificateGroup">
    <label><i class="fas fa-file-medical"></i> Attachment (PDF, JPG, PNG - max 5MB)</label>
    <input type="file" name="sick_certificate" id="sickCertificate" class="form-control-modern" accept=".pdf,.jpg,.jpeg,.png">
    <div class="file-info">Optional for all leave types.</div>
</div>
                
                <div class="form-group">
                    <label><i class="fas fa-info-circle" style="color: var(--accent); margin-right: 5px;"></i> Leave Balance</label>
                    <div style="background: var(--gray-100); padding: 1rem; border-radius: 16px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                            <span>Annual:</span>
                            <span id="annualBalance"><?php echo max(0, $leave_balance['annual']); ?> days left</span>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <span>Sick:</span>
                            <span id="sickBalance"><?php echo max(0, $leave_balance['sick']); ?> days left</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer-modern">
                <button type="button" class="btn btn-outline" onclick="closeApplyModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========== VIEW DETAILS MODAL (ENHANCED) ========== -->
<div class="apply-modal" id="viewDetailsModal">
    <div class="modal-content-modern" style="max-width: 550px;">
        <div class="modal-header-modern" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
            <h3 style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-calendar-check"></i> Leave Details
            </h3>
        </div>
        <div class="modal-body-modern" id="detailsContent">
            <!-- Loaded dynamically via AJAX -->
        </div>
        <div class="modal-footer-modern">
            <button type="button" class="btn btn-outline" onclick="closeViewModal()">
                <i class="fas fa-times"></i> Close
            </button>
        </div>
    </div>
</div>

<!-- Chart Scripts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
  // Global functions
  window.openApplyModal = function(type = '') {
    const t = document.getElementById('modalLeaveType');
    if (type && t) t.value = type;
    // Trigger change to show/hide file upload
    if (t) {
        const event = new Event('change');
        t.dispatchEvent(event);
    }
    const m = document.getElementById('applyModal');
    if (m) m.style.display = 'flex';
  };

  window.closeApplyModal = function() {
    const m = document.getElementById('applyModal');
    if (m) m.style.display = 'none';
    const f = document.getElementById('leaveForm');
    if (f) f.reset();
    const p = document.getElementById('daysPreview');
    if (p) p.style.display = 'none';
  };

  window.closeViewModal = function() {
    const m = document.getElementById('viewDetailsModal');
    if (m) m.style.display = 'none';
  };

  window.applyFilters = function() {
    const statusEl = document.getElementById('statusFilter');
    const typeEl = document.getElementById('typeFilter');
    let url = new URL(window.location.href);
    url.searchParams.set('status', statusEl ? statusEl.value : '');
    url.searchParams.set('type', typeEl ? typeEl.value : '');
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
  };

  window.clearFilters = function() {
    window.location.href = window.location.pathname;
  };

  // Enhanced viewLeaveDetails with certificate and extra info
  window.viewLeaveDetails = function(id) {
    const c = document.getElementById('detailsContent');
    if (c) {
      c.innerHTML = `
        <div style="text-align: center;">
          <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--accent);"></i>
          <p style="margin-top: 1rem;">Loading details...</p>
        </div>
      `;
    }
    const m = document.getElementById('viewDetailsModal');
    if (m) m.style.display = 'flex';

    fetch(`?ajax=get_leave_details&id=${id}`)
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          let certHtml = '';
          if (data.sick_certificate_path) {
            const fileName = data.sick_certificate_path.split('/').pop();
            certHtml = `
              <div class="form-group">
                <label><i class="fas fa-file-medical" style="color: var(--accent);"></i> Medical Certificate</label>
                <div>
                  <iframe src="/wise/${data.sick_certificate_path}" width="100%" height="400px"></iframe>
                    <i class="fas fa-download"></i> View / Download (${fileName})
                  </a>
                </div>
              </div>
            `;
          } else {
            certHtml = `
              <div class="form-group">
                <label><i class="fas fa-file-medical" style="color: var(--gray-500);"></i> Medical Certificate</label>
                <div><span class="badge" style="background:#f3f4f6;">Not uploaded</span></div>
              </div>
            `;
          }
          
          let approverHtml = '';
          if (data.approver_name && data.approver_name !== '-') {
            approverHtml = `
              <div class="form-group">
                <label><i class="fas fa-user-check"></i> Processed By</label>
                <div>${data.approver_name}</div>
              </div>
            `;
          }
          
          let approvedDateHtml = '';
          if (data.approved_date) {
            approvedDateHtml = `
              <div class="form-group">
                <label><i class="fas fa-calendar-day"></i> Approval Date</label>
                <div>${data.approved_date}</div>
              </div>
            `;
          }
          
          let remarksHtml = '';
          if (data.remarks) {
            remarksHtml = `
              <div class="form-group">
                <label><i class="fas fa-comment-dots"></i> Admin Remarks</label>
                <div style="background: #f8f9fa; padding: 0.7rem; border-radius: 12px;">${data.remarks}</div>
              </div>
            `;
          }
          
          c.innerHTML = `
            <div class="form-group">
              <label><i class="fas fa-tag"></i> Leave Type</label>
              <div><span class="type-badge-modern ${data.leave_type.toLowerCase()}">${data.leave_type}</span></div>
            </div>
            <div class="form-group">
              <label><i class="fas fa-calendar-week"></i> Duration</label>
              <div>${data.start_date} → ${data.end_date} (${data.days_count} days)</div>
            </div>
            <div class="form-group">
              <label><i class="fas fa-align-left"></i> Reason</label>
              <div style="background: #f8f9fa; padding: 0.7rem; border-radius: 12px;">${data.reason || 'No reason provided'}</div>
            </div>
            <div class="form-group">
              <label><i class="fas fa-flag-checkered"></i> Status</label>
              <div><span class="status-badge-modern ${data.status}">${data.status}</span></div>
            </div>
            <div class="form-group">
              <label><i class="fas fa-calendar-plus"></i> Applied On</label>
              <div>${data.created_date}</div>
            </div>
            ${approverHtml}
            ${approvedDateHtml}
            ${remarksHtml}
            ${certHtml}
          `;
        } else {
          c.innerHTML = `<div class="error" style="color: var(--danger); text-align: center; padding: 2rem;">
            <i class="fas fa-exclamation-triangle" style="font-size: 2rem;"></i>
            <p>${data.message || 'Could not load details. Please try again.'}</p>
          </div>`;
        }
      })
      .catch(err => {
        console.error(err);
        c.innerHTML = `<div class="error" style="color: var(--danger); text-align: center; padding: 2rem;">
          <i class="fas fa-bug" style="font-size: 2rem;"></i>
          <p>Error loading details. Please refresh and try again.</p>
        </div>`;
      });
  };

  window.cancelLeave = function(id) {
    if (confirm('Are you sure you want to cancel this leave request?')) {
      const form = document.createElement('form');
      form.method = 'POST';
      form.innerHTML = `
        <input type="hidden" name="action" value="cancel_leave">
        <input type="hidden" name="leave_id" value="${id}">
      `;
      document.body.appendChild(form);
      form.submit();
    }
  };

  // Close modal when clicking outside
  window.addEventListener('click', function(event) {
    if (event.target && event.target.classList && event.target.classList.contains('apply-modal')) {
      event.target.style.display = 'none';
    }
  });

  // Show/hide file upload based on leave type

  // DATE CALCULATION
  (function initDates(){
    const startEl = document.getElementById('startDate');
    const endEl = document.getElementById('endDate');
    if (!startEl || !endEl) return;

    function calculateDays() {
      if (!startEl.value || !endEl.value) {
        const pv = document.getElementById('daysPreview');
        if (pv) pv.style.display = 'none';
        return;
      }
      const start = new Date(startEl.value);
      const end = new Date(endEl.value);

      if (end >= start) {
        const diffTime = Math.abs(end - start);
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
        const dc = document.getElementById('daysCount');
        const pv = document.getElementById('daysPreview');
        if (dc) dc.innerHTML = diffDays + ' days';
        if (pv) pv.style.display = 'block';
      } else {
        const pv = document.getElementById('daysPreview');
        if (pv) pv.style.display = 'none';
      }
    }

    startEl.addEventListener('change', calculateDays);
    endEl.addEventListener('change', calculateDays);
  })();

  // CHARTS (once only)
  (function initChartsOnce(){
    if (window.__LEAVES_CHARTS_DONE__) return;
    window.__LEAVES_CHARTS_DONE__ = true;

    if (!window.Chart) return;

    try {
      const trendCanvas = document.getElementById('trendChart');
      if (trendCanvas) {
        const old = Chart.getChart(trendCanvas);
        if (old) old.destroy();

        new Chart(trendCanvas.getContext('2d'), {
          type: 'line',
          data: {
            labels: <?php echo json_encode($chart_months ?: ['Jan','Feb','Mar','Apr','May','Jun']); ?>,
            datasets: [{
              label: 'Days Taken',
              data: <?php echo json_encode($chart_days ?: [2,3,1,4,2,3]); ?>,
              borderColor: '#2c5282',
              backgroundColor: 'rgba(44, 82, 130, 0.1)',
              borderWidth: 3,
              pointBackgroundColor: '#2c5282',
              pointBorderColor: '#fff',
              pointBorderWidth: 2,
              pointRadius: 5,
              pointHoverRadius: 7,
              tension: 0.3,
              fill: true
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: { legend: { display: false } },
            scales: {
              y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' } },
              x: { grid: { display: false } }
            }
          }
        });
      }

      const distCanvas = document.getElementById('distributionChart');
      if (distCanvas) {
        const old = Chart.getChart(distCanvas);
        if (old) old.destroy();

        new Chart(distCanvas.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: <?php echo json_encode($type_labels ?: ['Annual','Sick','Other']); ?>,
            datasets: [{
              data: <?php echo json_encode($type_values ?: [15,5,2]); ?>,
              backgroundColor: ['#2c5282','#c05621','#6b46c1','#00b4b3','#c53030','#718096'],
              borderWidth: 0
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: { legend: { position: 'bottom' } },
            cutout: '60%'
          }
        });
      }
    } catch (e) {
      console.error('Chart init error:', e);
    }
  })();

  // TOAST MESSAGES
  <?php if ($success_message): ?>
    showToast('<?php echo addslashes($success_message); ?>', 'success');
  <?php elseif ($error_message): ?>
    showToast('<?php echo addslashes($error_message); ?>', 'error');
  <?php endif; ?>

function showToast(message, type) {
  const toast = document.createElement('div');
  toast.className = `toast-notification toast-${type}`;
  toast.innerHTML = `
    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
    <span style="flex:1;">${message}</span>
    <button onclick="this.parentElement.remove()" 
            style="background:none;border:none;color:white;font-size:18px;cursor:pointer;margin-left:10px;">×</button>
  `;
  toast.style.cssText = `
    position: fixed;
    top: 20px;
    right: 20px;
    background: ${type === 'success' ? '#2f855a' : '#c53030'};
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 16px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    z-index: 9999;
    animation: slideInRight 0.3s ease;
    display: flex;
    align-items: center;
    gap: 10px;
    max-width: 420px;
  `;
  document.body.appendChild(toast);
}

  if (!document.getElementById('toast-anim-style')) {
    const style = document.createElement('style');
    style.id = 'toast-anim-style';
    style.innerHTML = `
      @keyframes slideInRight { from {opacity:0; transform:translateX(30px);} to {opacity:1; transform:translateX(0);} }
      @keyframes slideOutRight { from {opacity:1; transform:translateX(0);} to {opacity:0; transform:translateX(30px);} }
    `;
    document.head.appendChild(style);
  }
</script>
<?php $conn->close(); ?>