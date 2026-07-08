<?php
// ====================== CSV EXPORT HANDLER ======================
if (isset($_GET['export_csv']) && $_GET['export_csv'] === '1') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // Check admin access
    if (!isset($_SESSION['loggedin']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header('Content-Type: text/plain; charset=utf-8');
        echo "Unauthorized access.";
        exit;
    }

    // Direct database connection
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "WISE";

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="certificates_export_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // CSV headers
    fputcsv($output, [
        'Certificate ID',
        'Certificate Name',
        'Employee Name',
        'Employee Email',
        'Department',
        'Training Program',
        'Issuing Organization',
        'Issue Date',
        'Expiry Date',
        'Verification Status',
        'Verification Code',
        'File Path',
        'Created Date'
    ]);

    $sql = "SELECT 
                c.certificate_id,
                c.certificate_name,
                c.issuing_organization,
                c.issue_date,
                c.expiry_date,
                c.file_path,
                c.verification_code,
                c.created_date,
                e.first_name,
                e.last_name,
                e.email,
                d.department_name,
                tp.program_name
            FROM CERTIFICATE c
            LEFT JOIN EMPLOYEE e ON c.employee_id = e.employee_id
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
            LEFT JOIN TRAINING_PROGRAM tp ON c.training_id = tp.training_id
            ORDER BY c.issue_date DESC, c.certificate_id DESC";

    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $isVerified = (!empty($row['verification_code']) && strpos($row['verification_code'], 'VERIFIED') === 0) ? 'Verified' : 'Pending';

            fputcsv($output, [
                $row['certificate_id'],
                $row['certificate_name'],
                trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
                $row['email'] ?? '',
                $row['department_name'] ?? 'N/A',
                $row['program_name'] ?? 'N/A',
                $row['issuing_organization'] ?? '',
                $row['issue_date'] ?? '',
                $row['expiry_date'] ?? '',
                $isVerified,
                $row['verification_code'] ?? '',
                $row['file_path'] ?? '',
                $row['created_date'] ?? ''
            ]);
        }
    }

    fclose($output);
    $conn->close();
    exit;
}


require_once 'frame.php';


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

// --- Handle POST Actions ---
$success_message = '';
$error_message = '';

// 1. Verify a certificate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_verify'])) {
    $cert_id = intval($_POST['certificate_id']);

    $verification_code = 'VERIFIED-' . strtoupper(uniqid());
    $update_sql = "UPDATE CERTIFICATE SET verification_code = ? WHERE certificate_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("si", $verification_code, $cert_id);
    if ($update_stmt->execute()) {
        $success_message = "Certificate #$cert_id has been verified successfully.";
    } else {
        $error_message = "Error verifying certificate.";
    }
    $update_stmt->close();
}

// 2. Delete a certificate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    $cert_id = intval($_POST['certificate_id']);
    $delete_sql = "DELETE FROM CERTIFICATE WHERE certificate_id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("i", $cert_id);
    if ($delete_stmt->execute()) {
        $success_message = "Certificate #$cert_id has been deleted.";
    } else {
        $error_message = "Error deleting certificate.";
    }
    $delete_stmt->close();
}

// 3. Add new certificate (Admin can manually add for any employee)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_add'])) {
    $employee_id = intval($_POST['employee_id']);
    $training_id = !empty($_POST['training_id']) ? intval($_POST['training_id']) : null;
    $certificate_name = trim($_POST['certificate_name']);
    $issuing_organization = trim($_POST['issuing_organization']);
    $issue_date = $_POST['issue_date'];
    $expiry_date = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
    
    // Handle file upload (simulate with path)
$file_path = null;

if (isset($_FILES['certificate_file']) && $_FILES['certificate_file']['error'] === UPLOAD_ERR_OK) {

    $upload_dir = __DIR__ . '/../uploads/certificates/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    $file_ext  = pathinfo($_FILES['certificate_file']['name'], PATHINFO_EXTENSION);
    $file_name = 'cert_' . uniqid() . '.' . $file_ext;

    $full_path = $upload_dir . $file_name;

    move_uploaded_file($_FILES['certificate_file']['tmp_name'], $full_path);

    $file_path = '/wise/uploads/certificates/' . $file_name;
}
    
    $verification_code = 'CERT-' . strtoupper(uniqid());
    
    $insert_sql = "INSERT INTO CERTIFICATE (employee_id, training_id, certificate_name, issuing_organization, issue_date, expiry_date, file_path, verification_code) 
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("iissssss", $employee_id, $training_id, $certificate_name, $issuing_organization, $issue_date, $expiry_date, $file_path, $verification_code);
    if ($insert_stmt->execute()) {
        $success_message = "Certificate added successfully.";
    } else {
        $error_message = "Error adding certificate: " . $conn->error;
    }
    $insert_stmt->close();
}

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

$employee_count_sql = "SELECT COUNT(*) as count FROM EMPLOYEE";
$employee_count_result = $conn->query($employee_count_sql);
$employee_count = $employee_count_result->fetch_assoc()['count'];

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);

// Get latest unread notification
$latest_notif_sql = "SELECT notification_id, title, message, type 
                     FROM NOTIFICATION 
                     WHERE employee_id = ? AND is_read = FALSE
                     ORDER BY created_date DESC 
                     LIMIT 1";
$latest_stmt = $conn->prepare($latest_notif_sql);
$latest_stmt->bind_param("i", $admin_id);
$latest_stmt->execute();
$result = $latest_stmt->get_result();
$latest_notification = $result->fetch_assoc();

if ($latest_notification) {
    // Mark as read
    $update_sql = "UPDATE NOTIFICATION SET is_read = TRUE WHERE notification_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("i", $latest_notification['notification_id']);
    $update_stmt->execute();
}

// --- Fetch certificates with employee and training details ---
$certificates = [];
$sql = "SELECT c.*, 
               e.first_name, e.last_name, e.email, 
               tp.program_name 
        FROM CERTIFICATE c
        LEFT JOIN EMPLOYEE e ON c.employee_id = e.employee_id
        LEFT JOIN TRAINING_PROGRAM tp ON c.training_id = tp.training_id
        ORDER BY c.issue_date DESC";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $certificates[] = $row;
    }
}

// --- Fetch employees for dropdown ---
$employees = [];
$emp_sql = "SELECT employee_id, first_name, last_name, email FROM EMPLOYEE ORDER BY first_name";
$emp_res = $conn->query($emp_sql);
if ($emp_res) {
    while ($row = $emp_res->fetch_assoc()) {
        $employees[] = $row;
    }
}

// --- Fetch training programs for dropdown ---
$trainings = [];
$tr_sql = "SELECT training_id, program_name FROM TRAINING_PROGRAM ORDER BY program_name";
$tr_res = $conn->query($tr_sql);
if ($tr_res) {
    while ($row = $tr_res->fetch_assoc()) {
        $trainings[] = $row;
    }
}

// Stats for certificates
$total_certs = count($certificates);
$verified_certs = 0;
$unique_employees = [];
foreach ($certificates as $c) {
    if (strpos($c['verification_code'] ?? '', 'VERIFIED') === 0) $verified_certs++;
    $unique_employees[$c['employee_id']] = true;
}
$unique_emp_count = count($unique_employees);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <title>WISE · Certificate Management</title>
    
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
            --primary: #0f2b3c;
            --primary-light: #1e4a6b;
            --primary-soft: #eef7fc;
            --accent: #00b4b3;
            --accent-gradient: linear-gradient(145deg, #00b4b3, #006a6a);
            --accent-soft: #cbf0f0;
            --secondary: #5f6c80;
            --success: #1f8b4c;
            --success-light: #e3f1e6;
            --warning: #e68a2e;
            --warning-light: #fff1dd;
            --danger: #c2413c;
            --danger-light: #ffe8e8;
            --info: #2c7da0;
            --info-light: #e1edfc;
            --purple: #7b4b9a;
            --purple-light: #f1e4fc;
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
            --shadow-sm: 0 2px 8px rgba(0,0,0,0.02);
            --shadow: 0 8px 20px rgba(0,0,0,0.03);
            --shadow-lg: 0 20px 35px -8px rgba(0,180,179,0.1), 0 10px 15px -6px rgba(0,0,0,0.02);
            --shadow-xl: 0 30px 50px -15px rgba(0,106,106,0.15);
            --radius-md: 16px;
            --radius-lg: 24px;
            --radius-xl: 32px;
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f6fafd;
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
            border-bottom: 1px solid rgba(0,180,179,0.1);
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
            box-shadow: 0 8px 18px rgba(0,180,179,0.3);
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
            box-shadow: 0 8px 14px rgba(0,180,179,0.25);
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
            box-shadow: 0 6px 12px rgba(0,180,179,0.25);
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
            box-shadow: 0 10px 20px rgba(194,65,60,0.2);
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
        .alert-success { border-left-color: var(--success); background: var(--success-light); color: #0a3622; }
        .alert-danger { border-left-color: var(--danger); background: var(--danger-light); color: #5f1f1f; }
        .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e5f8e; }
        .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #b45a1c; }

        /* ---------- CHATBOT FLOATING BUTTON (unchanged) ---------- */
        .chatbot-float {
            position: fixed;
            bottom: 2rem;
            right: 2.5rem;
            z-index: 1050;
        }

        .chatbot-btn {
            width: 70px;
            height: 70px;
            background: var(--accent-gradient);
            border: none;
            border-radius: 50%;
            color: white;
            font-size: 2.2rem;
            box-shadow: 0 15px 30px rgba(0,180,179,0.4);
            cursor: pointer;
            transition: 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
        }
        .chatbot-btn:hover { 
            transform: scale(1.1) rotate(5deg); 
            box-shadow: 0 20px 40px rgba(0,180,179,0.5);
        }

        /* Chat Window (unchanged) */
        .chat-window {
            position: fixed;
            bottom: 100px;
            right: 2.5rem;
            width: 380px;
            height: 550px;
            background: white;
            border-radius: 32px;
            box-shadow: var(--shadow-xl);
            display: none;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid var(--gray-200);
            z-index: 1060;
        }

        .chat-window.open {
            display: flex;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .chat-header {
            background: var(--accent-gradient);
            color: white;
            padding: 1.2rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .chat-header h3 {
            font-weight: 700;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .chat-close {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.2rem;
            transition: 0.2s;
        }
        .chat-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .chat-messages {
            flex: 1;
            padding: 1.5rem;
            overflow-y: auto;
            background: var(--gray-50);
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .message {
            display: flex;
            flex-direction: column;
            max-width: 85%;
        }

        .message.user {
            align-self: flex-end;
        }

        .message.bot {
            align-self: flex-start;
        }

        .message-content {
            padding: 0.8rem 1.2rem;
            border-radius: 24px;
            font-size: 0.9rem;
            line-height: 1.5;
            word-wrap: break-word;
        }

        .message.user .message-content {
            background: var(--accent-gradient);
            color: white;
            border-bottom-right-radius: 4px;
        }

        .message.bot .message-content {
            background: white;
            border: 1px solid var(--gray-200);
            border-bottom-left-radius: 4px;
        }

        .message-time {
            font-size: 0.65rem;
            color: var(--gray-500);
            margin-top: 4px;
            margin-left: 8px;
        }

        .chat-input-area {
            padding: 1.2rem;
            background: white;
            border-top: 1px solid var(--gray-200);
            display: flex;
            gap: 0.8rem;
        }

        .chat-input {
            flex: 1;
            padding: 0.8rem 1.2rem;
            border: 1.5px solid var(--gray-200);
            border-radius: 40px;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        .chat-input:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
        }

        .chat-send {
            width: 46px;
            height: 46px;
            background: var(--accent-gradient);
            border: none;
            border-radius: 50%;
            color: white;
            font-size: 1.2rem;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .chat-send:hover {
            transform: scale(1.1);
        }

        /* ---------- CERTIFICATE PAGE SPECIFIC STYLES ---------- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 1rem;
            border: 1px solid var(--gray-200);
            transition: var(--transition);
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }
        .stat-icon {
            width: 60px;
            height: 60px;
            background: var(--accent-soft);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: var(--accent);
        }
        .stat-content h3 {
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-900);
            line-height: 1.2;
        }
        .stat-content p {
            color: var(--gray-600);
            font-weight: 500;
            font-size: 0.9rem;
        }

        .certificate-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .cert-card {
            background: white;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            overflow: hidden;
            transition: var(--transition);
            position: relative;
        }
        .cert-card:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow-xl);
            border-color: var(--accent-soft);
        }

        .cert-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, #f8fbfe, #ffffff);
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .cert-icon {
            width: 50px;
            height: 50px;
            background: var(--accent-gradient);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: 0 8px 14px rgba(0,180,179,0.25);
        }
        .cert-title {
            flex: 1;
        }
        .cert-title h4 {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 4px;
        }
        .cert-title p {
            font-size: 0.8rem;
            color: var(--gray-600);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .cert-body {
            padding: 1.2rem 1.5rem;
            background: var(--gray-50);
        }
        .cert-detail-item {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            font-size: 0.9rem;
            margin-bottom: 0.8rem;
            color: var(--gray-700);
        }
        .cert-detail-item i {
            width: 20px;
            color: var(--accent);
            font-size: 0.9rem;
        }
        .cert-detail-item strong {
            font-weight: 600;
            color: var(--gray-900);
            min-width: 80px;
        }

        .cert-footer {
            padding: 1rem 1.5rem 1.5rem;
            background: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid var(--gray-200);
        }
        .badge-verified {
            background: var(--success-light);
            color: var(--success);
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .badge-pending {
            background: var(--warning-light);
            color: var(--warning);
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        .btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 12px;
            background: white;
            border: 1px solid var(--gray-200);
            color: var(--gray-700);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            cursor: pointer;
            text-decoration: none;
        }
        .btn-icon:hover {
            background: var(--accent);
            border-color: var(--accent);
            color: white;
            transform: scale(1.05);
        }
        .btn-icon.delete:hover {
            background: var(--danger);
            border-color: var(--danger);
            color: white;
        }

        /* Filter bar */
        .filter-bar {
            background: white;
            border-radius: var(--radius-lg);
            padding: 1.2rem 1.8rem;
            margin: 1.5rem 0;
            box-shadow: var(--shadow);
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
            border: 1px solid var(--gray-200);
        }
        .search-box {
            flex: 2;
            min-width: 250px;
            position: relative;
        }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-500);
        }
        .search-box input {
            width: 100%;
            padding: 0.8rem 1rem 0.8rem 2.8rem;
            border: 1px solid var(--gray-300);
            border-radius: 40px;
            font-size: 0.9rem;
            transition: var(--transition);
        }
        .search-box input:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
        }
        .filter-select {
            padding: 0.8rem 2rem 0.8rem 1.2rem;
            border: 1px solid var(--gray-300);
            border-radius: 40px;
            font-size: 0.9rem;
            background: white;
            cursor: pointer;
            min-width: 150px;
        }

        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.3);
            backdrop-filter: blur(4px);
            align-items: center;
            justify-content: center;
            z-index: 2000;
        }
        .modal.active {
            display: flex;
        }
        .modal-content {
            background: white;
            border-radius: var(--radius-xl);
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: var(--shadow-xl);
            animation: modalSlide 0.3s ease;
        }
        @keyframes modalSlide {
            from { opacity: 0; transform: translateY(-30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .modal-header h2 {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--gray-900);
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray-500);
        }
        .modal-body {
            padding: 2rem;
        }
        .form-group {
            margin-bottom: 1.2rem;
        }
        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 0.4rem;
            color: var(--gray-700);
        }
        .form-control {
            width: 100%;
            padding: 0.8rem 1.2rem;
            border: 1px solid var(--gray-300);
            border-radius: 16px;
            font-size: 0.95rem;
            transition: var(--transition);
        }
        .form-control:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
        }

        .toast-notification {
            position: fixed;
            top: 90px;
            right: 30px;
            background: #19282b;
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
        }
        .toast-notification.show {
            opacity: 1;
            transform: translateY(0);
        }

        @media (max-width: 768px) {
            .certificate-grid {
                grid-template-columns: 1fr;
            }
        }

        /* ---------- GLOBAL BUTTON STYLES ---------- */
.btn {
    padding: 0.9rem 2.2rem;
    border-radius: 50px;
    font-weight: 600;
    font-size: 0.95rem;
    border: none;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    cursor: pointer;
    text-decoration: none;
    letter-spacing: 0.3px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.btn::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    transition: left 0.5s ease;
}

.btn:hover::before {
    left: 100%;
}

.btn-primary {
    background: linear-gradient(145deg, #00b4b3, #008a8a);
    color: white;
    box-shadow: 0 8px 20px rgba(0,180,179,0.4);
    border: 1px solid rgba(255,255,255,0.2);
}

.btn-primary:hover {
    transform: translateY(-3px);
    box-shadow: 0 15px 30px rgba(0,180,179,0.5);
    background: linear-gradient(145deg, #00c6c5, #009999);
}

.btn-primary:active {
    transform: translateY(-1px);
    box-shadow: 0 8px 20px rgba(0,180,179,0.4);
}

.btn-primary i {
    color: white;
    font-size: 1.1rem;
}

.btn-outline {
    background: white;
    border: 2px solid var(--gray-300);
    color: var(--gray-700);
    box-shadow: 0 4px 10px rgba(0,0,0,0.03);
}

.btn-outline:hover {
    border-color: var(--accent);
    color: var(--accent);
    background: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(0,180,179,0.15);
}

.btn-outline i {
    color: var(--accent);
}

.btn-danger {
    background: white;
    border: 2px solid var(--danger);
    color: var(--danger);
}

.btn-danger:hover {
    background: var(--danger);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(194,65,60,0.3);
}

.btn-danger:hover i {
    color: white;
}

/* Page Header Button (Add New Certificate) */
.page-header .btn-primary {
    padding: 1rem 2.5rem;
    font-size: 1.05rem;
    background: linear-gradient(145deg, #00b4b3, #006a6a);
    box-shadow: 0 10px 25px rgba(0,180,179,0.35);
    border: 1px solid rgba(255,255,255,0.3);
}

.page-header .btn-primary i {
    font-size: 1.2rem;
    transition: transform 0.3s ease;
}

.page-header .btn-primary:hover i {
    transform: rotate(90deg);
}

/* Action buttons on certificate cards */
.action-buttons {
    display: flex;
    gap: 0.6rem;
}

.btn-icon {
    width: 42px;
    height: 42px;
    border-radius: 14px;
    background: linear-gradient(145deg, #ffffff, #f5f7fa);
    border: 1px solid var(--gray-200);
    color: var(--gray-700);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: var(--transition);
    cursor: pointer;
    text-decoration: none;
    font-size: 1rem;
    box-shadow: 0 4px 8px rgba(0,0,0,0.02);
    position: relative;
    overflow: hidden;
}

.btn-icon::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    border-radius: 50%;
    background: rgba(0,180,179,0.2);
    transform: translate(-50%, -50%);
    transition: width 0.4s ease, height 0.4s ease;
}

.btn-icon:hover::before {
    width: 100px;
    height: 100px;
}

.btn-icon:hover {
    background: var(--accent);
    border-color: var(--accent);
    color: white;
    transform: scale(1.1) rotate(5deg);
    box-shadow: 0 10px 20px rgba(0,180,179,0.3);
}

.btn-icon i {
    position: relative;
    z-index: 1;
}

/* Verify button (check icon) */
.btn-icon:has(.fa-check):hover {
    background: var(--success);
    border-color: var(--success);
    box-shadow: 0 10px 20px rgba(31, 139, 76, 0.3);
}

/* Delete button */
.btn-icon.delete {
    background: linear-gradient(145deg, #ffffff, #fff5f5);
}

.btn-icon.delete:hover {
    background: var(--danger);
    border-color: var(--danger);
    color: white;
    transform: scale(1.1) rotate(-5deg);
    box-shadow: 0 10px 20px rgba(194,65,60,0.3);
}

.btn-icon.delete::before {
    background: rgba(194,65,60,0.2);
}

/* Download button */
.btn-icon:has(.fa-download):hover {
    background: var(--info);
    border-color: var(--info);
    box-shadow: 0 10px 20px rgba(44, 125, 160, 0.3);
}

/* ---------- PAGE HEADER ---------- */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
    padding: 0.5rem 0;
}

.page-header h1 {
    font-size: 2.5rem;
    font-weight: 800;
    color: var(--gray-900);
    line-height: 1.2;
    background: linear-gradient(145deg, var(--gray-900), var(--primary));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.page-header p {
    color: var(--gray-600);
    margin-top: 0.3rem;
    font-size: 1.1rem;
}

/* Modal buttons */
.modal-body .btn {
    padding: 1rem 2rem;
    font-size: 1rem;
    border-radius: 30px;
    min-width: 140px;
}

.modal-body .btn-primary {
    background: linear-gradient(145deg, #00b4b3, #008080);
    color: white;
    border: none;
    font-weight: 600;
    letter-spacing: 0.5px;
    box-shadow: 0 8px 20px rgba(0,180,179,0.3);
}

.modal-body .btn-primary:hover {
    transform: translateY(-3px) scale(1.02);
    box-shadow: 0 15px 30px rgba(0,180,179,0.4);
    background: linear-gradient(145deg, #00c6c5, #009999);
}

.modal-body .btn-outline {
    background: white;
    border: 2px solid var(--gray-200);
    color: var(--gray-700);
    box-shadow: 0 4px 10px rgba(0,0,0,0.02);
}

.modal-body .btn-outline:hover {
    border-color: var(--accent);
    color: var(--accent);
    background: white;
    transform: translateY(-2px);
    box-shadow: 0 10px 20px rgba(0,180,179,0.15);
}

/* Filter bar buttons/selects */
.filter-bar {
    background: rgba(255,255,255,0.9);
    backdrop-filter: blur(10px);
    border-radius: 60px;
    padding: 0.6rem;
    margin: 2rem 0;
    box-shadow: 0 15px 30px rgba(0,0,0,0.05);
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
    border: 1px solid rgba(0,180,179,0.15);
}

.search-box {
    flex: 2;
    min-width: 280px;
    position: relative;
}

.search-box i {
    position: absolute;
    left: 18px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--accent);
    font-size: 1rem;
    transition: var(--transition);
    z-index: 1;
}

.search-box input {
    width: 100%;
    padding: 1rem 1rem 1rem 3rem;
    border: 2px solid transparent;
    border-radius: 50px;
    font-size: 0.95rem;
    background: white;
    transition: var(--transition);
    box-shadow: 0 2px 8px rgba(0,0,0,0.02);
}

.search-box input:focus {
    border-color: var(--accent);
    background: white;
    outline: none;
    box-shadow: 0 0 0 4px rgba(0,180,179,0.15);
}

.filter-select {
    padding: 1rem 2.8rem 1rem 1.8rem;
    border: 2px solid transparent;
    border-radius: 50px;
    font-size: 0.95rem;
    background: white;
    cursor: pointer;
    min-width: 180px;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' viewBox='0 0 24 24' fill='none' stroke='%2300b4b3' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 1.2rem center;
    transition: var(--transition);
    box-shadow: 0 2px 8px rgba(0,0,0,0.02);
    font-weight: 500;
    color: var(--gray-700);
}

.filter-select:hover {
    border-color: var(--accent-soft);
    background-color: white;
    box-shadow: 0 8px 16px rgba(0,180,179,0.1);
}

.filter-select:focus {
    border-color: var(--accent);
    outline: none;
    box-shadow: 0 0 0 4px rgba(0,180,179,0.15);
}

/* Badge styles update */
.badge-verified {
    background: linear-gradient(145deg, #e3f1e6, #d0e8d9);
    color: #1f8b4c;
    padding: 0.6rem 1.4rem;
    border-radius: 40px;
    font-size: 0.8rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid rgba(31, 139, 76, 0.2);
    box-shadow: 0 4px 10px rgba(31, 139, 76, 0.1);
}

.badge-pending {
    background: linear-gradient(145deg, #fff1dd, #ffe9d1);
    color: #b45a1c;
    padding: 0.6rem 1.4rem;
    border-radius: 40px;
    font-size: 0.8rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid rgba(230, 138, 46, 0.2);
    box-shadow: 0 4px 10px rgba(230, 138, 46, 0.1);
}

/* Logout button enhancement */
.logout-btn {
    display: flex;
    align-items: center;
    gap: 10px;
    background: linear-gradient(145deg, #fff5f5, white);
    border: 1.5px solid var(--danger);
    color: var(--danger);
    padding: 0.7rem 1.8rem;
    border-radius: 40px;
    font-weight: 600;
    font-size: 0.95rem;
    transition: var(--transition);
    text-decoration: none;
    box-shadow: 0 4px 12px rgba(194,65,60,0.1);
}

.logout-btn:hover {
    background: linear-gradient(145deg, var(--danger), #a53530);
    color: white;
    border-color: var(--danger);
    transform: translateY(-3px);
    box-shadow: 0 15px 25px rgba(194,65,60,0.3);
}

.logout-btn i {
    font-size: 1.1rem;
    transition: transform 0.3s ease;
}

.logout-btn:hover i {
    transform: translateX(5px);
}

/* Navigation buttons update */
.nav-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0.7rem 1.6rem;
    border-radius: 50px;
    font-weight: 600;
    color: var(--gray-700);
    transition: var(--transition);
    cursor: pointer;
    font-size: 0.95rem;
    border: 1px solid transparent;
    text-decoration: none;
    position: relative;
    overflow: hidden;
}

.nav-item::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
    transition: left 0.5s ease;
}

.nav-item:hover::before {
    left: 100%;
}

.nav-item.active {
    background: linear-gradient(145deg, #00b4b3, #006a6a);
    color: white;
    border: none;
    box-shadow: 0 10px 20px rgba(0,180,179,0.3);
}

.nav-item.active i {
    color: white;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

/* Toast notification button style (if any) */
.toast-notification {
    position: fixed;
    top: 90px;
    right: 30px;
    background: linear-gradient(145deg, #19282b, #0f1e21);
    color: white;
    padding: 16px 24px;
    border-radius: 16px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.3);
    opacity: 0;
    transform: translateY(-20px);
    transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
    z-index: 9999;
    min-width: 300px;
    font-size: 0.95rem;
    border-left: 4px solid var(--accent);
}

.toast-notification.show {
    opacity: 1;
    transform: translateY(0);
}

.toast-notification strong {
    color: var(--accent);
    display: block;
    margin-bottom: 5px;
    font-size: 1rem;
}
    </style>
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>




    <!-- ========== MAIN CONTENT ========== -->
    <div class="main-wrapper">
        <!-- Alert Messages -->
        <?php if ($success_message): ?>
            <div class="alert-modern alert-success">
                <i class="fas fa-check-circle" style="font-size: 1.3rem;"></i> 
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert-modern alert-danger">
                <i class="fas fa-exclamation-triangle" style="font-size: 1.3rem;"></i> 
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <?php if ($latest_notification): ?>
        <div id="toastNotification" class="toast-notification">
            <strong><?php echo htmlspecialchars($latest_notification['title']); ?></strong><br>
            <?php echo htmlspecialchars($latest_notification['message']); ?>
        </div>
        <script>
            const toast = document.getElementById("toastNotification");
            setTimeout(() => toast.classList.add("show"), 100);
            setTimeout(() => toast.classList.remove("show"), 2000);
        </script>
        <?php endif; ?>

        <!-- Page Header -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <div>
                <h1 style="font-size: 2.2rem; font-weight: 800; color: var(--gray-900);">Certificate Management</h1>
                <p style="color: var(--gray-600); margin-top: 0.3rem;">Verify, manage, and track employee certificates</p>
            </div>
<div style="display: flex; gap: 0.8rem; flex-wrap: wrap;">
    <a href="?export_csv=1" class="btn btn-outline">
        <i class="fas fa-download"></i> Export CSV
    </a>
    <button class="btn btn-primary" onclick="openAddModal()">
        <i class="fas fa-plus"></i> Add New Certificate
    </button>
</div>        </div>

        <!-- Stats Cards (inspired by React design) -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-certificate"></i></div>
                <div class="stat-content">
                    <h3><?php echo $total_certs; ?></h3>
                    <p>Total Certificates</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-check-circle" style="color: var(--success);"></i></div>
                <div class="stat-content">
                    <h3><?php echo $verified_certs; ?></h3>
                    <p>Verified</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-users" style="color: var(--purple);"></i></div>
                <div class="stat-content">
                    <h3><?php echo $unique_emp_count; ?></h3>
                    <p>Employees with certs</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-building" style="color: var(--warning);"></i></div>
                <div class="stat-content">
                    <h3><?php echo count($trainings); ?></h3>
                    <p>Training Programs</p>
                </div>
            </div>
        </div>

        <!-- Filter Bar (Search & Filter) -->
        <div class="filter-bar">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="searchInput" placeholder="Search by certificate, employee, issuer..." onkeyup="filterCertificates()">
            </div>
            <select id="statusFilter" class="filter-select" onchange="filterCertificates()">
                <option value="all">All Status</option>
                <option value="verified">Verified</option>
                <option value="pending">Pending</option>
            </select>
            <select id="employeeFilter" class="filter-select" onchange="filterCertificates()">
                <option value="all">All Employees</option>
                <?php foreach ($employees as $emp): ?>
                <option value="<?php echo $emp['employee_id']; ?>"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Certificates Grid -->
        <div id="certificateGrid" class="certificate-grid">
            <?php foreach ($certificates as $cert): 
                $isVerified = strpos($cert['verification_code'] ?? '', 'VERIFIED') === 0;
                $employeeName = htmlspecialchars($cert['first_name'] . ' ' . $cert['last_name']);
                $programName = htmlspecialchars($cert['program_name'] ?? 'N/A');
            ?>
            <div class="cert-card" data-employee-id="<?php echo $cert['employee_id']; ?>" data-status="<?php echo $isVerified ? 'verified' : 'pending'; ?>">
                <div class="cert-header">
                    <div class="cert-icon"><i class="fas fa-award"></i></div>
                    <div class="cert-title">
                        <h4><?php echo htmlspecialchars($cert['certificate_name']); ?></h4>
                        <p><i class="fas fa-user"></i> <?php echo $employeeName; ?></p>
                    </div>
                </div>
                <div class="cert-body">
                    <div class="cert-detail-item">
                        <i class="fas fa-building"></i> <strong>Issuer:</strong> <?php echo htmlspecialchars($cert['issuing_organization'] ?? '—'); ?>
                    </div>
                    <div class="cert-detail-item">
                        <i class="fas fa-calendar-alt"></i> <strong>Issue:</strong> <?php echo $cert['issue_date']; ?>
                        <?php if ($cert['expiry_date']): ?> | <strong>Expiry:</strong> <?php echo $cert['expiry_date']; ?><?php endif; ?>
                    </div>
                    <div class="cert-detail-item">
                        <i class="fas fa-graduation-cap"></i> <strong>Training:</strong> <?php echo $programName; ?>
                    </div>
                    <div class="cert-detail-item">
                        <i class="fas fa-hashtag"></i> <strong>Code:</strong> <?php echo htmlspecialchars($cert['verification_code'] ?? '—'); ?>
                    </div>
                </div>
                <div class="cert-footer">
                    <div>
                        <?php if ($isVerified): ?>
                        <span class="badge-verified"><i class="fas fa-check-circle"></i> Verified</span>
                        <?php else: ?>
                        <span class="badge-pending"><i class="fas fa-clock"></i> Pending</span>
                        <?php endif; ?>
                    </div>
<div class="action-buttons">
<?php if ($cert['file_path']): ?>

<?php
$fp = $cert['file_path'] ?? '';
if ($fp) {
    if (strpos($fp, '/uploads/') === 0) $fp = '/wise' . $fp;
    elseif (strpos($fp, 'uploads/') === 0) $fp = '/wise/' . $fp;
    if ($fp[0] !== '/') $fp = '/' . $fp;
}
?>

<?php if (!empty($fp)): ?>
<a href="<?php echo htmlspecialchars($fp); ?>" download class="btn-icon" title="Download">
    <i class="fas fa-download"></i>
</a>
<?php endif; ?>

<?php endif; ?>
                        <?php if (!$isVerified): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="certificate_id" value="<?php echo $cert['certificate_id']; ?>">
                            <button type="submit" name="action_verify" class="btn-icon" title="Verify" onclick="return confirm('Mark this certificate as verified?')"><i class="fas fa-check"></i></button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this certificate?');">
                            <input type="hidden" name="certificate_id" value="<?php echo $cert['certificate_id']; ?>">
                            <button type="submit" name="action_delete" class="btn-icon delete" title="Delete"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($certificates)): ?>
            <div style="grid-column: 1/-1; text-align: center; padding: 3rem; background: white; border-radius: var(--radius-lg);">
                <i class="fas fa-certificate" style="font-size: 3rem; color: var(--gray-400);"></i>
                <h3 style="margin-top: 1rem;">No certificates found</h3>
                <p style="color: var(--gray-600);">Click "Add New Certificate" to create one.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ADD CERTIFICATE MODAL -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-plus-circle" style="margin-right: 10px;"></i> Add New Certificate</h2>
                <button class="modal-close" onclick="closeAddModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action_add" value="1">
                    
                    <div class="form-group">
                        <label>Employee *</label>
                        <select name="employee_id" class="form-control" required>
                            <option value="">-- Select Employee --</option>
                            <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['employee_id']; ?>"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name'] . ' (' . $emp['email'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Training Program (optional)</label>
                        <select name="training_id" class="form-control">
                            <option value="">-- None --</option>
                            <?php foreach ($trainings as $tr): ?>
                            <option value="<?php echo $tr['training_id']; ?>"><?php echo htmlspecialchars($tr['program_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Certificate Name *</label>
                        <input type="text" name="certificate_name" class="form-control" required placeholder="e.g., Data Analytics Fundamentals">
                    </div>

                    <div class="form-group">
                        <label>Issuing Organization *</label>
                        <input type="text" name="issuing_organization" class="form-control" required placeholder="e.g., Tech Academy">
                    </div>

                    <div class="form-group">
                        <label>Issue Date *</label>
                        <input type="date" name="issue_date" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label>Expiry Date (optional)</label>
                        <input type="date" name="expiry_date" class="form-control">
                    </div>

                    <div class="form-group">
                        <label>Certificate File (PDF)</label>
                        <input type="file" name="certificate_file" class="form-control" accept=".pdf,.jpg,.png">
                    </div>

                    <div style="display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem;">
                        <button type="button" class="btn btn-outline" onclick="closeAddModal()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Certificate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>


    <script>
        // ---------- FILTER FUNCTION ----------
        function filterCertificates() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const status = document.getElementById('statusFilter').value;
            const employee = document.getElementById('employeeFilter').value;
            const cards = document.querySelectorAll('.cert-card');

            cards.forEach(card => {
                const text = card.innerText.toLowerCase();
                const cardStatus = card.dataset.status;
                const cardEmployee = card.dataset.employeeId;

                let matchesSearch = text.includes(search);
                let matchesStatus = (status === 'all' || cardStatus === status);
                let matchesEmployee = (employee === 'all' || cardEmployee === employee);

                card.style.display = (matchesSearch && matchesStatus && matchesEmployee) ? 'block' : 'none';
            });
        }

        // ---------- MODAL ----------
        function openAddModal() {
            document.getElementById('addModal').classList.add('active');
        }
        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
        }
        window.onclick = function(event) {
            const modal = document.getElementById('addModal');
            if (event.target === modal) closeAddModal();
        }

        document.addEventListener('DOMContentLoaded', function () {
    const params = new URLSearchParams(window.location.search);

    if (params.get('openAddCertificate') === '1') {
        openAddModal();

        // يشيل البارامتر عشان إذا سويتي Refresh ما يفتح مرة ثانية
        history.replaceState({}, document.title, window.location.pathname);
    }
});


        // ---------- CHATBOT ----------
        function toggleChat() {
            document.getElementById('chatWindow').classList.toggle('open');
        }
        function sendMessage() {
            const input = document.getElementById('chatInput');
            const msg = input.value.trim();
            if (!msg) return;

            const chat = document.getElementById('chatMessages');
            // user message
            const userDiv = document.createElement('div');
            userDiv.className = 'message user';
            userDiv.innerHTML = `<div class="message-content">${msg}</div><div class="message-time">just now</div>`;
            chat.appendChild(userDiv);

            // bot reply (simple mock)
            setTimeout(() => {
                const botDiv = document.createElement('div');
                botDiv.className = 'message bot';
                let reply = "I can help you verify or manage certificates. Please use the admin panel above.";
                if (msg.toLowerCase().includes('verify')) reply = "To verify a certificate, click the check icon on any pending certificate card.";
                else if (msg.toLowerCase().includes('add')) reply = "Click the 'Add New Certificate' button to manually add a certificate for any employee.";
                botDiv.innerHTML = `<div class="message-content">${reply}</div><div class="message-time">just now</div>`;
                chat.appendChild(botDiv);
                chat.scrollTop = chat.scrollHeight;
            }, 500);

            input.value = '';
            chat.scrollTop = chat.scrollHeight;
        }
        // Allow Enter key in chat
        document.getElementById('chatInput')?.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') sendMessage();
        });
    </script>
</body>
</html>