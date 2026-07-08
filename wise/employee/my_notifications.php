<?php
require_once 'frame.php';

// Check if user is logged in and is an employee
if (!isset($_SESSION['loggedin']) || $_SESSION['role'] !== 'employee') {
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

// Get employee data from session
$employee_id = $_SESSION['employee_id'] ?? 0;
$first_name = $_SESSION['first_name'] ?? 'Employee';
$last_name = $_SESSION['last_name'] ?? '';
$employee_name = $first_name . " " . $last_name;
$employee_email = $_SESSION['email'] ?? '';
$employee_initial = strtoupper(substr($first_name, 0, 1)) ?: 'E';

// Initialize variables
$notification_count = 0;
$my_leaves_count = 0;
$pending_leaves_count = 0;
$my_trainings_count = 0;
$department_name = 'Not Assigned';

// Get notification count with error handling
$notif_sql = "SELECT COUNT(*) as count FROM NOTIFICATION WHERE employee_id = ? AND is_read = FALSE";
$notif_stmt = $conn->prepare($notif_sql);
if ($notif_stmt) {
    $notif_stmt->bind_param("i", $employee_id);
    $notif_stmt->execute();
    $notif_result = $notif_stmt->get_result();
    $notification_count = $notif_result->fetch_assoc()['count'] ?? 0;
    $notif_stmt->close();
}

// Get my leaves count
$my_leaves_sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST WHERE employee_id = ?";
$my_leaves_stmt = $conn->prepare($my_leaves_sql);
if ($my_leaves_stmt) {
    $my_leaves_stmt->bind_param("i", $employee_id);
    $my_leaves_stmt->execute();
    $my_leaves_result = $my_leaves_stmt->get_result();
    $my_leaves_count = $my_leaves_result->fetch_assoc()['count'] ?? 0;
    $my_leaves_stmt->close();
}

// Get pending leaves count
$pending_leaves_sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST WHERE employee_id = ? AND status = 'pending'";
$pending_leaves_stmt = $conn->prepare($pending_leaves_sql);
if ($pending_leaves_stmt) {
    $pending_leaves_stmt->bind_param("i", $employee_id);
    $pending_leaves_stmt->execute();
    $pending_leaves_result = $pending_leaves_stmt->get_result();
    $pending_leaves_count = $pending_leaves_result->fetch_assoc()['count'] ?? 0;
    $pending_leaves_stmt->close();
}

// Get my trainings count
$my_trainings_sql = "SELECT COUNT(*) as count FROM ENROLLMENT e 
                     JOIN TRAINING_PROGRAM t ON e.training_id = t.training_id 
                     WHERE e.employee_id = ? AND t.end_date >= CURDATE()";
$my_trainings_stmt = $conn->prepare($my_trainings_sql);
if ($my_trainings_stmt) {
    $my_trainings_stmt->bind_param("i", $employee_id);
    $my_trainings_stmt->execute();
    $my_trainings_result = $my_trainings_stmt->get_result();
    $my_trainings_count = $my_trainings_result->fetch_assoc()['count'] ?? 0;
    $my_trainings_stmt->close();
}

// Get employee department
$dept_sql = "SELECT d.department_name 
             FROM EMPLOYEE e 
             LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id 
             WHERE e.employee_id = ?";
$dept_stmt = $conn->prepare($dept_sql);
if ($dept_stmt) {
    $dept_stmt->bind_param("i", $employee_id);
    $dept_stmt->execute();
    $dept_result = $dept_stmt->get_result();
    $department = $dept_result->fetch_assoc();
    $department_name = $department ? $department['department_name'] : 'Not Assigned';
    $dept_stmt->close();
}

// Get latest active training id for "My Progress" link
$progress_training_id = 0;
$prog_sql = "SELECT training_id 
             FROM ENROLLMENT 
             WHERE employee_id = ? AND status IN ('approved','completed')
             ORDER BY enrollment_date DESC
             LIMIT 1";
$prog_stmt = $conn->prepare($prog_sql);
if ($prog_stmt) {
    $prog_stmt->bind_param("i", $employee_id);
    $prog_stmt->execute();
    $progress_training_id = $prog_stmt->get_result()->fetch_assoc()['training_id'] ?? 0;
    $prog_stmt->close();
}

// ====================== NOTIFICATIONS HANDLER ======================
// AJAX request to mark one notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_mark_read'])) {
    header('Content-Type: application/json; charset=utf-8');

    $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;

    if ($notification_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid notification id']);
        exit;
    }

    $sql = "UPDATE NOTIFICATION 
            SET is_read = 1 
            WHERE notification_id = ? AND employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $employee_id);
    $stmt->execute();

    echo json_encode([
        'ok' => true,
        'affected' => $stmt->affected_rows
    ]);
    exit;
}

// ====================== NOTIFICATION FUNCTIONS ======================

// Get notifications for current employee with filters
function getEmployeeNotifications($conn, $employee_id, $filter = 'all', $type = '', $limit = 20, $offset = 0) {
    $sql = "SELECT n.*, 
            (SELECT COUNT(*) FROM NOTIFICATION WHERE employee_id = ? AND is_read = 0) as unread_count
            FROM NOTIFICATION n 
            WHERE n.employee_id = ?";
    $params = [$employee_id, $employee_id];
    $types = "ii";
    
    if ($filter === 'unread') {
        $sql .= " AND n.is_read = 0";
    } elseif ($filter === 'read') {
        $sql .= " AND n.is_read = 1";
    }
    
    if ($type && in_array($type, ['info', 'warning', 'success', 'error', 'reminder'])) {
        $sql .= " AND n.type = ?";
        $params[] = $type;
        $types .= "s";
    }
    
    $sql .= " ORDER BY n.created_date DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result();
}

// Get single notification
function getNotificationById($conn, $notification_id, $employee_id) {
    $sql = "SELECT * FROM NOTIFICATION WHERE notification_id = ? AND employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $employee_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Mark notification as read
function markAsRead($conn, $notification_id, $employee_id) {
    $sql = "UPDATE NOTIFICATION SET is_read = TRUE WHERE notification_id = ? AND employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $employee_id);
    return $stmt->execute();
}

// Mark all as read
function markAllAsRead($conn, $employee_id) {
    $sql = "UPDATE NOTIFICATION SET is_read = TRUE WHERE employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $employee_id);
    return $stmt->execute();
}

// Delete notification
function deleteNotification($conn, $notification_id, $employee_id) {
    $sql = "DELETE FROM NOTIFICATION WHERE notification_id = ? AND employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $notification_id, $employee_id);
    return $stmt->execute();
}

// Get notification statistics for employee
function getNotificationStats($conn, $employee_id) {
    $stats = [];
    
    $sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread,
            SUM(CASE WHEN type = 'info' THEN 1 ELSE 0 END) as info,
            SUM(CASE WHEN type = 'success' THEN 1 ELSE 0 END) as success,
            SUM(CASE WHEN type = 'warning' THEN 1 ELSE 0 END) as warning,
            SUM(CASE WHEN type = 'error' THEN 1 ELSE 0 END) as error,
            SUM(CASE WHEN type = 'reminder' THEN 1 ELSE 0 END) as reminder
            FROM NOTIFICATION WHERE employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    $stats['total'] = (int)$result['total'];
    $stats['unread'] = (int)$result['unread'];
    $stats['by_type'] = [
        'info' => (int)$result['info'],
        'success' => (int)$result['success'],
        'warning' => (int)$result['warning'],
        'error' => (int)$result['error'],
        'reminder' => (int)$result['reminder']
    ];
    
    return $stats;
}

// ====================== HANDLE POST REQUESTS ======================
$message = '';
$message_type = '';

// Handle marking notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    $notification_id = $_POST['notification_id'];
    if (markAsRead($conn, $notification_id, $employee_id)) {
        $message = '✅ Notification marked as read.';
        $message_type = 'success';
    }
}

// Handle marking all as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    if (markAllAsRead($conn, $employee_id)) {
        $message = '✅ All notifications marked as read.';
        $message_type = 'success';
    }
}

// Handle deleting notification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notification'])) {
    $notification_id = $_POST['notification_id'];
    if (deleteNotification($conn, $notification_id, $employee_id)) {
        $message = '✅ Notification deleted successfully.';
        $message_type = 'success';
    }
}

// ====================== GET NOTIFICATIONS ======================
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$type_filter = isset($_GET['type']) ? $_GET['type'] : '';

$notifications = getEmployeeNotifications($conn, $employee_id, $filter, $type_filter, $limit, $offset);

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM NOTIFICATION WHERE employee_id = ?";
$count_params = [$employee_id];
$count_types = "i";

if ($filter === 'unread') {
    $count_sql .= " AND is_read = 0";
} elseif ($filter === 'read') {
    $count_sql .= " AND is_read = 1";
}

if ($type_filter && in_array($type_filter, ['info', 'warning', 'success', 'error', 'reminder'])) {
    $count_sql .= " AND type = ?";
    $count_params[] = $type_filter;
    $count_types .= "s";
}

$count_stmt = $conn->prepare($count_sql);
$count_stmt->bind_param($count_types, ...$count_params);
$count_stmt->execute();
$total_notifications = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_notifications / $limit);

// Get statistics
$stats = getNotificationStats($conn, $employee_id);

// Check for selected notification to view
$selected_notification = null;
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $selected_notification = getNotificationById($conn, $_GET['view'], $employee_id);
    if ($selected_notification) {
        // Mark as read when viewed
        markAsRead($conn, $_GET['view'], $employee_id);
        // Refresh stats and count
        $stats = getNotificationStats($conn, $employee_id);
        $notification_count = $stats['unread']; // update top badge
    }
}

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <title>WISE · My Notifications</title>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Global Styles (same as frame) -->
    <style>
        /* ---------- GLOBAL RESET & VARIABLES ---------- */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #1e3a5f;
            --primary-light: #2b4c7c;
            --primary-soft: #e8f0fe;
            --accent: #3a6ea5;
            --accent-gradient: linear-gradient(145deg, #2c5282, #1a365d);
            --accent-soft: #d4e2f0;
            --secondary: #4a5568;
            --success: #2f855a;
            --success-light: #e6f7ec;
            --warning: #c05621;
            --warning-light: #feebd0;
            --danger: #c53030;
            --danger-light: #fee2e2;
            --info: #3182ce;
            --info-light: #e1f0fa;
            --purple: #6b46c1;
            --purple-light: #f0e7ff;
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e0;
            --gray-400: #a0aec0;
            --gray-500: #718096;
            --gray-600: #4a5568;
            --gray-700: #2d3748;
            --gray-800: #1a202c;
            --gray-900: #0f1622;
            --shadow-sm: 0 2px 8px rgba(0,0,0,0.02);
            --shadow: 0 8px 20px rgba(0,0,0,0.03);
            --shadow-lg: 0 20px 35px -8px rgba(26,54,93,0.15), 0 10px 15px -6px rgba(0,0,0,0.02);
            --shadow-xl: 0 30px 50px -15px rgba(26,54,93,0.2);
            --radius-md: 16px;
            --radius-lg: 24px;
            --radius-xl: 32px;
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f0f5fa;
            color: var(--gray-800);
            line-height: 1.5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* ---------- TOP NAVIGATION ---------- */
        .top-nav {
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(44,82,130,0.1);
            padding: 0.2rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            height: 80px;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-icon {
            background: var(--accent-gradient);
            width: 48px;
            height: 48px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 800;
            font-size: 26px;
            box-shadow: 0 8px 18px rgba(44,82,130,0.3);
            transform: rotate(2deg);
            transition: 0.3s;
        }
        .brand-icon:hover {
            transform: rotate(5deg) scale(1.05);
        }

        .brand-text {
            font-size: 1.7rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: var(--gray-900);
        }
        .brand-text span {
            background: var(--accent-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Navigation Menu */
        .nav-menu {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            background: var(--gray-100);
            padding: 0.35rem;
            border-radius: 60px;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.02);
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0.65rem 1.4rem;
            border-radius: 50px;
            font-weight: 600;
            color: var(--gray-700);
            transition: var(--transition);
            cursor: pointer;
            font-size: 0.95rem;
            border: 1px solid transparent;
            text-decoration: none;
        }

        .nav-item i {
            font-size: 1.1rem;
            color: var(--gray-500);
        }

        .nav-item:hover {
            background: white;
            border-color: var(--gray-200);
            color: var(--primary);
            box-shadow: var(--shadow-sm);
        }

        .nav-item.active {
            background: var(--accent-gradient);
            color: white;
            border: none;
            box-shadow: 0 8px 14px rgba(44,82,130,0.25);
        }
        .nav-item.active i {
            color: white;
        }

        .badge-nav {
            background: rgba(255,255,255,0.3);
            padding: 2px 10px;
            border-radius: 30px;
            font-size: 0.75rem;
            margin-left: 6px;
        }
        .nav-item.active .badge-nav {
            background: rgba(255,255,255,0.2);
        }

        /* Profile & Actions */
        .nav-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .nav-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0.3rem 0.3rem 0.3rem 1.2rem;
            background: white;
            border-radius: 50px;
            border: 1px solid var(--gray-200);
            box-shadow: var(--shadow-sm);
            text-decoration: none;
            color: inherit;
        }

        .profile-detail {
            text-align: right;
        }
        .profile-name {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--gray-800);
        }
        .profile-role {
            font-size: 0.7rem;
            color: var(--accent);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .avatar {
            width: 46px;
            height: 46px;
            background: var(--accent-gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.3rem;
            box-shadow: 0 6px 12px rgba(44,82,130,0.25);
            border: 2px solid white;
        }

        .notification-badge {
            position: relative;
            display: inline-block;
        }
        
        .notification-badge .badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--danger);
            color: white;
            border-radius: 50%;
            padding: 4px 6px;
            font-size: 0.65rem;
            min-width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            background: white;
            border: 1px solid var(--danger-light);
            color: var(--danger);
            padding: 0.65rem 1.4rem;
            border-radius: 40px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: var(--transition);
            text-decoration: none;
        }
        .logout-btn:hover {
            background: var(--danger);
            color: white;
            border-color: var(--danger);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(197,48,48,0.2);
        }

        /* ---------- MAIN WRAPPER ---------- */
        .main-wrapper {
            max-width: 1600px;
            margin: 2rem auto;
            padding: 0 2rem;
            flex: 1;
            width: 100%;
        }

        /* ---------- ALERTS ---------- */
        .alert-modern {
            padding: 1rem 1.8rem;
            border-radius: 60px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 14px;
            font-weight: 500;
            background: white;
            box-shadow: var(--shadow-lg);
            border-left: 6px solid transparent;
            animation: slideIn 0.3s ease;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .alert-success { border-left-color: var(--success); background: var(--success-light); color: #1f4f2b; }
        .alert-danger { border-left-color: var(--danger); background: var(--danger-light); color: #742a2a; }
        .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e4b77; }
        .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #9e4a1a; }

        /* Toast Notification */
        .toast-notification {
            position: fixed;
            top: 90px;
            right: 30px;
            background: var(--primary);
            color: white;
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.25);
            opacity: 0;
            transform: translateY(-20px);
            transition: all 0.4s ease;
            z-index: 9999;
            min-width: 280px;
            font-size: 14px;
            border-left: 4px solid var(--accent-soft);
            cursor: pointer;
        }

        .toast-notification.show {
            opacity: 1;
            transform: translateY(0);
        }

        /* Buttons */
        .btn {
            padding: 0.7rem 1.8rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            border: 1px solid transparent;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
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
        .btn-danger {
            background: var(--danger);
            color: white;
            border: none;
        }
        .btn-danger:hover {
            background: #b91c1c;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(197,48,48,0.25);
        }
        .btn-sm {
            padding: 0.4rem 1.2rem;
            font-size: 0.8rem;
        }
        .btn:disabled, .btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* ---------- NOTIFICATION PAGE SPECIFIC STYLES ---------- */
        .notifications-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-left h1 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-subtitle {
            display: flex;
            gap: 8px;
        }

        .badge {
            padding: 0.4rem 1rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        .badge-warning {
            background: rgba(230, 138, 46, 0.15);
            color: #e68a2e;
        }
        .badge-secondary {
            background: var(--gray-200);
            color: var(--gray-600);
        }

        .notifications-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        /* Sidebar */
        .notifications-sidebar {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .sidebar-card {
            background: white;
            border-radius: 28px;
            padding: 1.5rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            transition: 0.3s;
        }
        .sidebar-card:hover {
            box-shadow: var(--shadow-lg);
        }
        .sidebar-card h3 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-700);
            margin-bottom: 1.2rem;
            display: flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stats-mini {
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }
        .stat-mini-item {
            text-align: center;
            flex: 1;
            padding: 0.8rem 0.5rem;
            background: var(--gray-50);
            border-radius: 20px;
        }
        .stat-mini-label {
            display: block;
            font-size: 0.7rem;
            color: var(--gray-500);
            margin-bottom: 4px;
        }
        .stat-mini-value {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        .filter-buttons {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .filter-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0.8rem 1rem;
            border-radius: 20px;
            color: var(--gray-700);
            text-decoration: none;
            transition: 0.2s;
            font-size: 0.9rem;
            position: relative;
        }
        .filter-btn:hover {
            background: var(--gray-100);
        }
        .filter-btn.active {
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 600;
        }
        .filter-btn .count {
            margin-left: auto;
            background: var(--gray-200);
            padding: 2px 8px;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .filter-btn.type-info.active { background: rgba(49, 130, 206, 0.1); color: #3182ce; }
        .filter-btn.type-success.active { background: rgba(47, 133, 90, 0.1); color: #2f855a; }
        .filter-btn.type-warning.active { background: rgba(192, 86, 33, 0.1); color: #c05621; }
        .filter-btn.type-error.active { background: rgba(197, 48, 48, 0.1); color: #c53030; }
        .filter-btn.type-reminder.active { background: rgba(107, 70, 193, 0.1); color: #6b46c1; }

        .filter-links {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .filter-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0.8rem 1rem;
            border-radius: 20px;
            color: var(--gray-700);
            text-decoration: none;
            transition: 0.2s;
        }
        .filter-link:hover {
            background: var(--gray-100);
        }
        .filter-link.active {
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 600;
        }
        .filter-link .count {
            margin-left: auto;
            color: var(--gray-500);
            font-size: 0.8rem;
        }

        /* Main list */
        .notifications-main {
            background: white;
            border-radius: 36px;
            padding: 1.8rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
        }

        .list-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gray-100);
        }
        .list-header h3 {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--gray-800);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-indicator {
            font-size: 0.8rem;
            background: var(--gray-100);
            padding: 4px 10px;
            border-radius: 30px;
            color: var(--gray-600);
            font-weight: normal;
        }
        .list-count {
            color: var(--gray-500);
            font-size: 0.85rem;
        }

        .notification-item {
            display: flex;
            gap: 1.2rem;
            padding: 1.2rem;
            border-radius: 24px;
            background: white;
            border: 1px solid var(--gray-200);
            margin-bottom: 1rem;
            transition: all 0.3s;
            cursor: pointer;
            position: relative;
        }
        .notification-item:hover {
            transform: translateX(4px);
            box-shadow: var(--shadow);
            border-color: var(--accent);
        }
        .notification-item.unread {
            background: linear-gradient(to right, rgba(58, 110, 165, 0.02), white);
            border-left: 4px solid var(--accent);
        }

        .notif-icon {
            width: 50px;
            height: 50px;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            flex-shrink: 0;
        }
        .notif-icon.type-info { background: rgba(49, 130, 206, 0.15); color: #3182ce; }
        .notif-icon.type-success { background: rgba(47, 133, 90, 0.15); color: #2f855a; }
        .notif-icon.type-warning { background: rgba(192, 86, 33, 0.15); color: #c05621; }
        .notif-icon.type-error { background: rgba(197, 48, 48, 0.15); color: #c53030; }
        .notif-icon.type-reminder { background: rgba(107, 70, 193, 0.15); color: #6b46c1; }

        .notif-content {
            flex: 1;
        }
        .notif-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 0.5rem;
        }
        .notif-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-800);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .unread-dot {
            width: 8px;
            height: 8px;
            background: var(--accent);
            border-radius: 50%;
            display: inline-block;
        }
        .notif-time {
            font-size: 0.75rem;
            color: var(--gray-500);
        }
        .notif-message {
            font-size: 0.9rem;
            color: var(--gray-600);
            margin-bottom: 0.8rem;
            line-height: 1.5;
        }
        .notif-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .notif-actions {
            display: flex;
            gap: 6px;
            opacity: 0;
            transition: opacity 0.2s;
        }
        .notification-item:hover .notif-actions {
            opacity: 1;
        }
        .action-btn {
            width: 32px;
            height: 32px;
            border-radius: 12px;
            border: 1px solid var(--gray-200);
            background: white;
            color: var(--gray-600);
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .action-btn:hover {
            background: var(--accent);
            color: white;
            border-color: var(--accent);
        }
        .action-btn[type="submit"]:hover[name="delete_notification"] {
            background: var(--danger);
            border-color: var(--danger);
        }

        /* Detail view */
        .notification-detail-view {
            margin-bottom: 2rem;
        }
        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        .detail-header h2 {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--gray-800);
        }
        .detail-card {
            background: var(--gray-50);
            border-radius: 32px;
            padding: 2rem;
            border: 1px solid var(--gray-200);
        }
        .detail-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 0.5rem 1.2rem;
            border-radius: 50px;
            font-weight: 600;
            margin-bottom: 1.5rem;
        }
        .detail-type-badge.type-info { background: rgba(49, 130, 206, 0.15); color: #3182ce; }
        .detail-type-badge.type-success { background: rgba(47, 133, 90, 0.15); color: #2f855a; }
        .detail-type-badge.type-warning { background: rgba(192, 86, 33, 0.15); color: #c05621; }
        .detail-type-badge.type-error { background: rgba(197, 48, 48, 0.15); color: #c53030; }
        .detail-type-badge.type-reminder { background: rgba(107, 70, 193, 0.15); color: #6b46c1; }
        .detail-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 1rem;
        }
        .detail-meta {
            display: flex;
            gap: 2rem;
            margin-bottom: 2rem;
            color: var(--gray-600);
            font-size: 0.9rem;
            flex-wrap: wrap;
        }
        .detail-meta span {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .detail-message {
            font-size: 1.1rem;
            line-height: 1.8;
            color: var(--gray-700);
            background: white;
            padding: 2rem;
            border-radius: 24px;
            margin-bottom: 2rem;
            white-space: pre-wrap;
        }
        .detail-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
        }
        .empty-icon {
            width: 100px;
            height: 100px;
            background: var(--gray-100);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: var(--gray-400);
            margin: 0 auto 1.5rem;
        }
        .empty-state h3 {
            font-size: 1.4rem;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }
        .empty-state p {
            color: var(--gray-500);
            margin-bottom: 2rem;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--gray-200);
        }
        .page-btn {
            min-width: 40px;
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 12px;
            border-radius: 14px;
            background: white;
            border: 1px solid var(--gray-200);
            color: var(--gray-700);
            text-decoration: none;
            font-size: 0.9rem;
            transition: 0.2s;
        }
        .page-btn:hover {
            background: var(--gray-100);
            border-color: var(--gray-300);
        }
        .page-btn.active {
            background: var(--accent);
            color: white;
            border-color: var(--accent);
        }
        .page-dots {
            color: var(--gray-500);
            padding: 0 4px;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .notifications-layout {
                grid-template-columns: 240px 1fr;
                gap: 1.5rem;
            }
        }
        @media (max-width: 992px) {
            .notifications-layout {
                grid-template-columns: 1fr;
            }
            .notifications-sidebar {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
            }
        }
        @media (max-width: 768px) {
            .notifications-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .header-actions {
                width: 100%;
                flex-direction: column;
            }
            .header-actions .btn {
                width: 100%;
            }
            .notifications-sidebar {
                grid-template-columns: 1fr;
            }
            .detail-meta {
                flex-direction: column;
                gap: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- ========== TOP NAVIGATION ========== -->
    

    <!-- ========== MAIN CONTENT AREA ========== -->
    <div class="main-wrapper">
        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert-modern alert-<?php echo $message_type; ?>">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
            <span><?php echo $message; ?></span>
            <button class="alert-close" onclick="this.parentElement.remove()" style="margin-left: auto; background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
        </div>
        <?php endif; ?>

        <!-- Toast Container (for dynamic toasts) -->
        <div id="toast-container"></div>

        <!-- ========== NOTIFICATIONS PAGE CONTENT ========== -->
        <div class="notifications-header">
            <div class="header-left">
                <h1>
                    <i class="fas fa-bell" style="color: var(--accent);"></i> 
                    My Notifications
                </h1>
                <p class="header-subtitle">
                    <span class="badge badge-warning"><?php echo $stats['unread']; ?> unread</span>
                    <span class="badge badge-secondary"><?php echo $stats['total']; ?> total</span>
                </p>
            </div>
            <div class="header-actions">
                <form method="POST" style="display: inline;">
                    <button type="submit" name="mark_all_read" class="btn btn-outline">
                        <i class="fas fa-check-double"></i> Mark All Read
                    </button>
                </form>
            </div>
        </div>

        <!-- Notifications Layout -->
        <div class="notifications-layout">
            <!-- Sidebar with filters and stats -->
            <div class="notifications-sidebar">
                <!-- Quick Stats -->
                <div class="sidebar-card">
                    <h3><i class="fas fa-chart-pie"></i> Overview</h3>
                    <div class="stats-mini">
                        <div class="stat-mini-item">
                            <span class="stat-mini-label">Total</span>
                            <span class="stat-mini-value"><?php echo $stats['total']; ?></span>
                        </div>
                        <div class="stat-mini-item">
                            <span class="stat-mini-label">Unread</span>
                            <span class="stat-mini-value" style="color: var(--warning);"><?php echo $stats['unread']; ?></span>
                        </div>
                        <div class="stat-mini-item">
                            <span class="stat-mini-label">Read</span>
                            <span class="stat-mini-value" style="color: var(--success);"><?php echo $stats['total'] - $stats['unread']; ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Filter by Type -->
                <div class="sidebar-card">
                    <h3><i class="fas fa-filter"></i> Filter by Type</h3>
                    <div class="filter-buttons">
                        <a href="?filter=<?php echo $filter; ?>" class="filter-btn <?php echo !$type_filter ? 'active' : ''; ?>">
                            All Types
                        </a>
                        <a href="?filter=<?php echo $filter; ?>&type=info" class="filter-btn type-info <?php echo $type_filter === 'info' ? 'active' : ''; ?>">
                            <i class="fas fa-info-circle"></i> Info
                            <span class="count"><?php echo $stats['by_type']['info']; ?></span>
                        </a>
                        <a href="?filter=<?php echo $filter; ?>&type=success" class="filter-btn type-success <?php echo $type_filter === 'success' ? 'active' : ''; ?>">
                            <i class="fas fa-check-circle"></i> Success
                            <span class="count"><?php echo $stats['by_type']['success']; ?></span>
                        </a>
                        <a href="?filter=<?php echo $filter; ?>&type=warning" class="filter-btn type-warning <?php echo $type_filter === 'warning' ? 'active' : ''; ?>">
                            <i class="fas fa-exclamation-triangle"></i> Warning
                            <span class="count"><?php echo $stats['by_type']['warning']; ?></span>
                        </a>
                        <a href="?filter=<?php echo $filter; ?>&type=error" class="filter-btn type-error <?php echo $type_filter === 'error' ? 'active' : ''; ?>">
                            <i class="fas fa-times-circle"></i> Error
                            <span class="count"><?php echo $stats['by_type']['error']; ?></span>
                        </a>
                        <a href="?filter=<?php echo $filter; ?>&type=reminder" class="filter-btn type-reminder <?php echo $type_filter === 'reminder' ? 'active' : ''; ?>">
                            <i class="fas fa-clock"></i> Reminder
                            <span class="count"><?php echo $stats['by_type']['reminder']; ?></span>
                        </a>
                    </div>
                </div>
                
                <!-- Filter by Status -->
                <div class="sidebar-card">
                    <h3><i class="fas fa-bookmark"></i> Filter by Status</h3>
                    <div class="filter-links">
                        <a href="?filter=all" class="filter-link <?php echo $filter === 'all' ? 'active' : ''; ?>">
                            <i class="fas fa-list"></i> All Notifications
                            <span class="count"><?php echo $stats['total']; ?></span>
                        </a>
                        <a href="?filter=unread" class="filter-link <?php echo $filter === 'unread' ? 'active' : ''; ?>">
                            <i class="fas fa-envelope"></i> Unread
                            <span class="count"><?php echo $stats['unread']; ?></span>
                        </a>
                        <a href="?filter=read" class="filter-link <?php echo $filter === 'read' ? 'active' : ''; ?>">
                            <i class="fas fa-envelope-open"></i> Read
                            <span class="count"><?php echo $stats['total'] - $stats['unread']; ?></span>
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Main Content - Notifications List -->
            <div class="notifications-main">
                <?php if ($selected_notification): ?>
                <!-- Selected Notification Detail View -->
                <div class="notification-detail-view">
                    <div class="detail-header">
                        <h2>Notification Details</h2>
                        <a href="my_notifications.php?filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="btn btn-outline btn-sm">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                    <div class="detail-card">
                        <div class="detail-type-badge type-<?php echo $selected_notification['type']; ?>">
                            <i class="fas fa-<?php 
                                echo $selected_notification['type'] == 'success' ? 'check-circle' : 
                                    ($selected_notification['type'] == 'warning' ? 'exclamation-triangle' : 
                                    ($selected_notification['type'] == 'error' ? 'times-circle' : 
                                    ($selected_notification['type'] == 'reminder' ? 'clock' : 'info-circle'))); 
                            ?>"></i>
                            <?php echo ucfirst($selected_notification['type']); ?>
                        </div>
                        
                        <h3 class="detail-title"><?php echo htmlspecialchars($selected_notification['title']); ?></h3>
                        
                        <div class="detail-meta">
                            <span><i class="fas fa-clock"></i> <?php echo date('F j, Y, g:i a', strtotime($selected_notification['created_date'])); ?></span>
                            <?php if ($selected_notification['related_entity']): ?>
                            <span><i class="fas fa-link"></i> Related: <?php echo ucfirst($selected_notification['related_entity']); ?> #<?php echo $selected_notification['related_entity_id']; ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="detail-message">
                            <?php echo nl2br(htmlspecialchars($selected_notification['message'])); ?>
                        </div>
                        
                        <div class="detail-actions">
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="notification_id" value="<?php echo $selected_notification['notification_id']; ?>">
                                <button type="submit" name="delete_notification" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this notification?')">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                            <a href="my_notifications.php?filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="btn btn-outline">Back to List</a>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <!-- Notifications List -->
                <div class="list-header">
                    <h3>
                        <i class="fas fa-list-ul"></i> 
                        Notifications 
                        <?php if ($filter !== 'all'): ?>
                        <span class="filter-indicator">(<?php echo ucfirst($filter); ?>)</span>
                        <?php endif; ?>
                        <?php if ($type_filter): ?>
                        <span class="filter-indicator">(Type: <?php echo ucfirst($type_filter); ?>)</span>
                        <?php endif; ?>
                    </h3>
                    <span class="list-count"><?php echo $total_notifications; ?> items</span>
                </div>
                
                <?php if ($notifications && $notifications->num_rows > 0): ?>
                    <?php while($notif = $notifications->fetch_assoc()): ?>
                    <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" 
                         onclick="window.location.href='my_notifications.php?view=<?php echo $notif['notification_id']; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>'">
                        
                        <!-- Notification Icon -->
                        <div class="notif-icon type-<?php echo $notif['type']; ?>">
                            <i class="fas fa-<?php 
                                echo $notif['type'] == 'success' ? 'check-circle' : 
                                    ($notif['type'] == 'warning' ? 'exclamation-triangle' : 
                                    ($notif['type'] == 'error' ? 'times-circle' : 
                                    ($notif['type'] == 'reminder' ? 'clock' : 'info-circle'))); 
                            ?>"></i>
                        </div>
                        
                        <!-- Notification Content -->
                        <div class="notif-content">
                            <div class="notif-header">
                                <h4 class="notif-title">
                                    <?php echo htmlspecialchars($notif['title']); ?>
                                    <?php if (!$notif['is_read']): ?>
                                    <span class="unread-dot"></span>
                                    <?php endif; ?>
                                </h4>
                                <span class="notif-time">
                                    <?php 
                                    $time = strtotime($notif['created_date']);
                                    $now = time();
                                    $diff = $now - $time;
                                    
                                    if ($diff < 60) {
                                        echo 'Just now';
                                    } elseif ($diff < 3600) {
                                        echo floor($diff / 60) . ' min ago';
                                    } elseif ($diff < 86400) {
                                        echo floor($diff / 3600) . ' hours ago';
                                    } elseif ($diff < 604800) {
                                        echo floor($diff / 86400) . ' days ago';
                                    } else {
                                        echo date('M d', $time);
                                    }
                                    ?>
                                </span>
                            </div>
                            
                            <p class="notif-message">
                                <?php 
                                $message = htmlspecialchars($notif['message']);
                                echo strlen($message) > 100 ? substr($message, 0, 100) . '...' : $message;
                                ?>
                            </p>
                            
                            <div class="notif-footer">
                                <div class="notif-actions" onclick="event.stopPropagation()">
                                    <?php if (!$notif['is_read']): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                        <button type="submit" name="mark_read" class="action-btn" title="Mark as read">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this notification?')">
                                        <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                        <button type="submit" name="delete_notification" class="action-btn" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                        <a href="?page=<?php echo ($page - 1); ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                        <?php endif; ?>
                        
                        <?php 
                        $start = max(1, $page - 2);
                        $end = min($total_pages, $page + 2);
                        
                        if ($start > 1) {
                            echo '<a href="?page=1&filter=' . $filter . '&type=' . $type_filter . '" class="page-btn">1</a>';
                            if ($start > 2) {
                                echo '<span class="page-dots">...</span>';
                            }
                        }
                        
                        for ($i = $start; $i <= $end; $i++): 
                        ?>
                            <?php if ($i == $page): ?>
                            <span class="page-btn active"><?php echo $i; ?></span>
                            <?php else: ?>
                            <a href="?page=<?php echo $i; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($end < $total_pages): ?>
                            <?php if ($end < $total_pages - 1): ?>
                            <span class="page-dots">...</span>
                            <?php endif; ?>
                            <a href="?page=<?php echo $total_pages; ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn"><?php echo $total_pages; ?></a>
                        <?php endif; ?>
                        
                        <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo ($page + 1); ?>&filter=<?php echo $filter; ?>&type=<?php echo $type_filter; ?>" class="page-btn">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <!-- Empty State -->
                    <div class="empty-state">
                        <div class="empty-icon">
                            <i class="fas fa-bell-slash"></i>
                        </div>
                        <h3>No notifications found</h3>
                        <p>There are no notifications matching your current filters.</p>
                        <?php if ($filter !== 'all' || $type_filter): ?>
                        <a href="my_notifications.php" class="btn btn-primary">Clear Filters</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Toast Notification for latest unread (shown once per session) -->
    <?php
    // Check if there is any unread notification to show as toast
    $toast_sql = "SELECT notification_id, title, message, type 
                  FROM NOTIFICATION 
                  WHERE employee_id = ? AND is_read = FALSE 
                  ORDER BY created_date DESC 
                  LIMIT 1";
    $toast_stmt = $conn->prepare($toast_sql);
    if ($toast_stmt) {
        $toast_stmt->bind_param("i", $employee_id);
        $toast_stmt->execute();
        $toast_result = $toast_stmt->get_result();
        $toast_notification = $toast_result->fetch_assoc();
        $toast_stmt->close();
    }
    ?>

    <script>
    // Toast functionality
    (function() {
        const toastContainer = document.getElementById('toast-container');
        <?php if (isset($toast_notification) && $toast_notification): ?>
        // Check if we already showed this notification in this session
        const lastShown = sessionStorage.getItem('lastToastId');
        const currentId = '<?php echo $toast_notification['notification_id']; ?>';
        
        if (lastShown !== currentId) {
            // Create toast element
            const toast = document.createElement('div');
            toast.className = 'toast-notification';
            toast.setAttribute('data-id', currentId);
            toast.innerHTML = `
                <div style="display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-<?php 
                        echo $toast_notification['type'] == 'success' ? 'check-circle' : 
                            ($toast_notification['type'] == 'warning' ? 'exclamation-triangle' : 
                            ($toast_notification['type'] == 'error' ? 'times-circle' : 
                            ($toast_notification['type'] == 'reminder' ? 'clock' : 'info-circle'))); 
                    ?>" style="font-size: 1.5rem;"></i>
                    <div>
                        <strong><?php echo htmlspecialchars($toast_notification['title']); ?></strong>
                        <div style="font-size: 0.85rem; opacity: 0.9;"><?php echo htmlspecialchars(substr($toast_notification['message'], 0, 50)) . (strlen($toast_notification['message']) > 50 ? '...' : ''); ?></div>
                    </div>
                </div>
            `;
            
            toastContainer.appendChild(toast);
            
            // Mark as read in background
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'ajax_mark_read=1&notification_id=' + encodeURIComponent(currentId)
            }).then(response => response.json()).then(data => {
                if (data.ok) {
                    // Update notification count in top nav if needed
                    const badge = document.querySelector('.notification-badge .badge');
                    if (badge) {
                        let count = parseInt(badge.innerText) - 1;
                        if (count <= 0) {
                            badge.style.display = 'none';
                        } else {
                            badge.innerText = count;
                        }
                    }
                }
            }).catch(err => console.error('Error marking read:', err));
            
            // Show toast
            setTimeout(() => toast.classList.add('show'), 100);
            
            // Hide after 4 seconds and remove
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 500);
            }, 4000);
            
            // Store in session
            sessionStorage.setItem('lastToastId', currentId);
        }
        <?php endif; ?>

        // Auto-dismiss alerts
        setTimeout(() => {
            document.querySelectorAll('.alert-modern').forEach(el => {
                el.style.transition = 'opacity 0.5s';
                el.style.opacity = '0';
                setTimeout(() => el.style.display = 'none', 500);
            });
        }, 5000);
    })();
    </script>
</body>
</html>
<?php $conn->close(); ?>