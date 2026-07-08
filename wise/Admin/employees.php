<?php
// ====================== GET SINGLE EMPLOYEE ======================
if (isset($_GET['get_employee'])) {

    $conn = new mysqli("localhost", "root", "", "WISE");
    $id = intval($_GET['get_employee']);

    header('Content-Type: application/json');

    if ($id <= 0) {
        echo json_encode(['error' => 'Invalid employee ID']);
        exit;
    }

    $emp = $conn->prepare("SELECT * FROM EMPLOYEE WHERE employee_id = ?");
    $emp->bind_param("i", $id);
    $emp->execute();
    $result = $emp->get_result();

    if ($result->num_rows > 0) {
        echo json_encode($result->fetch_assoc());
    } else {
        echo json_encode(['error' => 'Employee not found']);
    }

    exit;
}

// ====================== EXPORT CSV ======================
if (isset($_GET['export'])) {

    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "WISE";

    $conn = new mysqli($servername, $username, $password, $dbname);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="employees_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, ['ID','Name','Email','Department']);

    $result = $conn->query("SELECT employee_id, first_name, last_name, email FROM EMPLOYEE");

    while ($row = $result->fetch_assoc()) {
        fputcsv($output, $row);
    }

    fclose($output);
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

// ====================== GET FILTERS ======================
$filters = [
    'department' => $_GET['department'] ?? '',
    'role' => $_GET['role'] ?? '',
    'search' => $_GET['search'] ?? ''
];

// ====================== EXPORT TO CSV ======================
if (isset($_GET['export'])) {
    // مسح أي إخراج سابق
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Build employee query with filters for export
    $sql_export = "SELECT e.*, d.department_name 
            FROM EMPLOYEE e 
            LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id 
            WHERE 1=1";
    $params_export = [];
    $types_export = "";

    if (!empty($filters['department'])) {
        $sql_export .= " AND e.department_id = ?";
        $params_export[] = $filters['department'];
        $types_export .= "i";
    }

    if (!empty($filters['role'])) {
        $sql_export .= " AND e.role = ?";
        $params_export[] = $filters['role'];
        $types_export .= "s";
    }

    if (!empty($filters['search'])) {
        $sql_export .= " AND (e.first_name LIKE ? OR e.last_name LIKE ? OR e.email LIKE ? OR e.position LIKE ?)";
        $search = "%{$filters['search']}%";
        $params_export[] = $search; $params_export[] = $search; $params_export[] = $search; $params_export[] = $search;
        $types_export .= "ssss";
    }

    $sql_export .= " ORDER BY e.created_date DESC";
    
    $stmt_export = $conn->prepare($sql_export);
    if (!empty($params_export)) {
        $stmt_export->bind_param($types_export, ...$params_export);
    }
    $stmt_export->execute();
    $employees_export = $stmt_export->get_result();
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="employees_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    // أضف BOM for UTF-8
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['ID', 'First Name', 'Last Name', 'Email', 'Phone', 'Position', 'Department', 'Role', 'Joined']);
    
    if ($employees_export && $employees_export->num_rows > 0) {
        while ($row = $employees_export->fetch_assoc()) {
            fputcsv($output, [
                $row['employee_id'],
                $row['first_name'],
                $row['last_name'],
                $row['email'],
                $row['phone'],
                $row['position'],
                $row['department_name'],
                $row['role'],
                $row['created_date']
            ]);
        }
    }
    fclose($output);
    $conn->close();
    exit;
}

// ====================== GET SINGLE EMPLOYEE FOR AJAX ======================
if (isset($_GET['get_employee'])) {
    // مسح أي إخراج سابق
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    $id = intval($_GET['get_employee']);
    
    // التحقق من أن id صحيح
    if ($id <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid employee ID']);
        $conn->close();
        exit;
    }
    
    $emp = $conn->prepare("SELECT e.*, d.department_name FROM EMPLOYEE e 
                          LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id 
                          WHERE e.employee_id = ?");
    $emp->bind_param("i", $id);
    $emp->execute();
    $result = $emp->get_result();
    
    if ($result->num_rows > 0) {
        $employee_data = $result->fetch_assoc();
        unset($employee_data['password_hash']); // إزالة كلمة المرور من البيانات
        header('Content-Type: application/json');
        echo json_encode($employee_data);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Employee not found']);
    }
    
    $conn->close();
    exit;
}

// Get all departments for dropdowns
$departments = $conn->query("SELECT * FROM DEPARTMENT ORDER BY department_name");

// Get employee statistics
$stats = $conn->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
    SUM(CASE WHEN role = 'employee' THEN 1 ELSE 0 END) as employees,
    COUNT(DISTINCT department_id) as departments_count
    FROM EMPLOYEE")->fetch_assoc();

// ====================== EMPLOYEE MANAGEMENT FUNCTIONS ======================

// Add employee (plain text password for development)
function addEmployee($conn, $data, $admin_id) {
    // Check if email exists
    $check = $conn->prepare("SELECT employee_id FROM EMPLOYEE WHERE email = ?");
    $check->bind_param("s", $data['email']);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        return ['success' => false, 'message' => 'Email already exists!'];
    }
    
    // Use plain text password (no hashing)
    $plainPassword = $data['password'];
    
    // Insert employee
    $sql = "INSERT INTO EMPLOYEE (first_name, last_name, email, password_hash, phone, position, department_id, role) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssssis", 
        $data['first_name'], $data['last_name'], $data['email'], $plainPassword,
        $data['phone'], $data['position'], $data['department_id'], $data['role']
    );
    
    if ($stmt->execute()) {
        return ['success' => true, 'message' => 'Employee added successfully!'];
    }
    return ['success' => false, 'message' => 'Error: ' . $conn->error];
}

// Update employee
function updateEmployee($conn, $data, $admin_id) {
    if (!empty($data['password'])) {
        // إذا تم إرسال كلمة مرور جديدة
        $plainPassword = $data['password'];
        $sql = "UPDATE EMPLOYEE 
                SET first_name=?, last_name=?, email=?, password_hash=?, 
                    phone=?, position=?, department_id=?, role=? 
                WHERE employee_id=?";
        $stmt = $conn->prepare($sql);
        // s = string, i = integer
        $stmt->bind_param(
            "ssssssssi", 
            $data['first_name'], 
            $data['last_name'], 
            $data['email'], 
            $plainPassword,
            $data['phone'], 
            $data['position'], 
            $data['department_id'], 
            $data['role'],      // role يجب أن يكون string => "s"
            $data['employee_id']
        );
    } else {
        // إذا لم يتم إرسال كلمة مرور جديدة
        $sql = "UPDATE EMPLOYEE 
                SET first_name=?, last_name=?, email=?, 
                    phone=?, position=?, department_id=?, role=? 
                WHERE employee_id=?";
        $stmt = $conn->prepare($sql);
        // تم تعديل الـ bind_param ليصبح صحيح
        $stmt->bind_param(
            "sssssssi", 
            $data['first_name'], 
            $data['last_name'], 
            $data['email'],
            $data['phone'], 
            $data['position'], 
            $data['department_id'], 
            $data['role'],       // role صحيح كـ string
            $data['employee_id']
        );
    }
    
    if ($stmt->execute()) {
        return ['success' => true, 'message' => 'Employee updated successfully!'];
    }
    return ['success' => false, 'message' => 'Error: ' . $conn->error];
}

// Delete employee
function deleteEmployee($conn, $employee_id, $admin_id) {
    $get = $conn->prepare("SELECT first_name, last_name FROM EMPLOYEE WHERE employee_id = ?");
    $get->bind_param("i", $employee_id);
    $get->execute();
    $emp = $get->get_result()->fetch_assoc();
    
    $sql = "DELETE FROM EMPLOYEE WHERE employee_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $employee_id);
    
    if ($stmt->execute()) {
        return ['success' => true, 'message' => 'Employee deleted successfully!'];
    }
    return ['success' => false, 'message' => 'Error: ' . $conn->error];
}

// Bulk delete
function bulkDeleteEmployees($conn, $employee_ids, $admin_id) {
    $count = 0;
    foreach ($employee_ids as $id) {
        $result = deleteEmployee($conn, $id, $admin_id);
        if ($result['success']) $count++;
    }
    return ['success' => true, 'message' => "Deleted {$count} employees successfully."];
}

// ====================== HANDLE POST REQUESTS ======================
$success_message = "";
$error_message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_employee':
                $result = addEmployee($conn, $_POST, $admin_id);
                if ($result['success']) $success_message = $result['message'];
                else $error_message = $result['message'];
                break;
                
            case 'update_employee':
                $result = updateEmployee($conn, $_POST, $admin_id);
                if ($result['success']) $success_message = $result['message'];
                else $error_message = $result['message'];
                break;
                
            case 'bulk_delete':
                if (isset($_POST['employee_ids'])) {
                    $result = bulkDeleteEmployees($conn, $_POST['employee_ids'], $admin_id);
                    if ($result['success']) $success_message = $result['message'];
                    else $error_message = $result['message'];
                }
                break;
        }
    }
}

// ====================== HANDLE GET REQUESTS ======================
if (isset($_GET['delete'])) {
    $result = deleteEmployee($conn, $_GET['delete'], $admin_id);
    if ($result['success']) $success_message = $result['message'];
    else $error_message = $result['message'];
}

// Build employee query with filters
$sql = "SELECT e.*, d.department_name 
        FROM EMPLOYEE e 
        LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id 
        WHERE 1=1";
$params = [];
$types = "";

if (!empty($filters['department'])) {
    $sql .= " AND e.department_id = ?";
    $params[] = $filters['department'];
    $types .= "i";
}

if (!empty($filters['role'])) {
    $sql .= " AND e.role = ?";
    $params[] = $filters['role'];
    $types .= "s";
}

if (!empty($filters['search'])) {
    $sql .= " AND (e.first_name LIKE ? OR e.last_name LIKE ? OR e.email LIKE ? OR e.position LIKE ?)";
    $search = "%{$filters['search']}%";
    $params[] = $search; $params[] = $search; $params[] = $search; $params[] = $search;
    $types .= "ssss";
}

$sql .= " ORDER BY e.created_date DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$employees = $stmt->get_result();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WISE · Employee Management</title>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* ========== GLOBAL STYLES ========== */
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

        /* Alerts */
        .alert {
            padding: 1rem 1.8rem;
            border-radius: 60px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 14px;
            background: white;
            border-left: 6px solid transparent;
            box-shadow: var(--shadow-lg);
        }

        .alert-success { border-left-color: var(--success); background: var(--success-light); }
        .alert-danger { border-left-color: var(--danger); background: var(--danger-light); }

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
            min-width: 200px;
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

        .search-box {
            flex: 2;
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-500);
        }

        .search-box input {
            width: 100%;
            padding: 0.8rem 1rem 0.8rem 2.8rem;
            border: 1px solid var(--gray-200);
            border-radius: 40px;
            font-size: 0.95rem;
            outline: none;
        }

        .search-box input:focus {
            border-color: var(--accent);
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

        .btn-danger {
            background: white;
            border: 1px solid var(--danger);
            color: var(--danger);
        }

        .btn-danger:hover {
            background: var(--danger);
            color: white;
        }

        .btn-primary:hover, .btn-outline:hover {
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
            min-width: 1000px;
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
        }

        .role-badge {
            padding: 0.3rem 1rem;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .role-badge.admin { background: var(--purple); color: white; }
        .role-badge.employee { background: var(--accent); color: white; }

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
        .action-btn.edit:hover { background: var(--success); color: white; }
        .action-btn.delete:hover { background: var(--danger); color: white; }

        /* Checkbox */
        .checkbox {
            width: 20px;
            height: 20px;
            border: 2px solid var(--gray-400);
            border-radius: 6px;
            cursor: pointer;
            accent-color: var(--accent);
        }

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
            max-width: 600px;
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

        /* Form */
        .form-group {
            margin-bottom: 1.2rem;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            font-size: 0.85rem;
            margin-bottom: 0.4rem;
            color: var(--gray-700);
        }

        .form-control {
            width: 100%;
            padding: 0.8rem 1.2rem;
            border: 1.5px solid var(--gray-200);
            border-radius: 16px;
            font-size: 0.95rem;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        /* Password strength */
        .password-strength {
            font-size: 0.75rem;
            margin-top: 0.3rem;
            color: var(--gray-600);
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
        }

        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .main-wrapper { padding: 0 1rem; }
            .form-row { grid-template-columns: 1fr; }
        }

        /* Chatbot */
        .chatbot-float {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            z-index: 1000;
        }

        .chatbot-btn {
            width: 60px;
            height: 60px;
            background: var(--accent-gradient);
            border: none;
            border-radius: 50%;
            color: white;
            font-size: 1.8rem;
            cursor: pointer;
            box-shadow: 0 10px 25px rgba(0,180,179,0.4);
            transition: all 0.3s;
        }

        .chatbot-btn:hover {
            transform: scale(1.1);
        }

        .chat-window {
            position: fixed;
            bottom: 90px;
            right: 2rem;
            width: 350px;
            height: 450px;
            background: white;
            border-radius: 25px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            display: none;
            flex-direction: column;
            overflow: hidden;
        }

        .chat-window.open { display: flex; }

        .chat-header {
            background: var(--accent-gradient);
            color: white;
            padding: 1.2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .chat-messages {
            flex: 1;
            padding: 1.2rem;
            overflow-y: auto;
            background: var(--gray-50);
        }

        .chat-input-area {
            padding: 1rem;
            background: white;
            border-top: 1px solid var(--gray-200);
            display: flex;
            gap: 0.5rem;
        }

        .chat-input {
            flex: 1;
            padding: 0.8rem 1.2rem;
            border: 1px solid var(--gray-200);
            border-radius: 25px;
            outline: none;
        }

        .chat-send {
            width: 45px;
            height: 45px;
            background: var(--accent-gradient);
            border: none;
            border-radius: 50%;
            color: white;
            cursor: pointer;
        }
    </style>
</head>
<body>

    <!-- ========== MAIN CONTENT ========== -->
    <div class="main-wrapper">
        
        <!-- Alerts -->
        <?php if ($success_message): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo $success_message; ?>
        </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error_message; ?>
        </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-users" style="color: var(--accent);"></i>
                Employee Management
            </h1>
            <button class="btn btn-primary" onclick="openModal('addModal')">
                <i class="fas fa-user-plus"></i> Add Employee
            </button>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Total Employees</h4>
                    <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-user-tie"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Administrators</h4>
                    <div class="stat-number"><?php echo $stats['admins'] ?? 0; ?></div>
                </div>
                <div class="stat-icon" style="color: var(--purple);">
                    <i class="fas fa-crown"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Employees</h4>
                    <div class="stat-number"><?php echo $stats['employees'] ?? 0; ?></div>
                </div>
                <div class="stat-icon" style="color: var(--success);">
                    <i class="fas fa-user"></i>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>Departments</h4>
                    <div class="stat-number"><?php echo $stats['departments_count'] ?? 0; ?></div>
                </div>
                <div class="stat-icon" style="color: var(--warning);">
                    <i class="fas fa-building"></i>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="filter-group">
                <i class="fas fa-filter"></i>
                <select class="filter-select" id="departmentFilter">
                    <option value="">All Departments</option>
                    <?php 
                    $departments->data_seek(0);
                    while($dept = $departments->fetch_assoc()): 
                    ?>
                    <option value="<?php echo $dept['department_id']; ?>" 
                        <?php echo $filters['department'] == $dept['department_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($dept['department_name']); ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <i class="fas fa-user-tag"></i>
                <select class="filter-select" id="roleFilter">
                    <option value="">All Roles</option>
                    <option value="admin" <?php echo $filters['role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="employee" <?php echo $filters['role'] == 'employee' ? 'selected' : ''; ?>>Employee</option>
                </select>
            </div>
            
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="searchInput" placeholder="Search by name, email, position..." 
                       value="<?php echo htmlspecialchars($filters['search']); ?>">
            </div>
            
            <button class="btn btn-primary" onclick="applyFilters()">
                <i class="fas fa-search"></i> Search
            </button>
            
            <button class="btn btn-outline" onclick="clearFilters()">
                <i class="fas fa-times"></i> Clear
            </button>
        </div>

        <!-- Action Bar -->
        <div class="action-bar">
            <a href="?export=csv<?php 
                // إضافة الفلاتر إلى رابط التصدير
                $export_params = [];
                if (!empty($filters['department'])) $export_params[] = 'department=' . $filters['department'];
                if (!empty($filters['role'])) $export_params[] = 'role=' . $filters['role'];
                if (!empty($filters['search'])) $export_params[] = 'search=' . urlencode($filters['search']);
                echo !empty($export_params) ? '&' . implode('&', $export_params) : '';
            ?>" class="btn btn-outline">
                <i class="fas fa-download"></i> Export CSV
            </a>
            
            
            <div style="flex:1;"></div>
            
            <div id="bulkActions" style="display: none;">
                <button class="btn btn-danger" onclick="bulkDelete()">
                    <i class="fas fa-trash"></i> Delete Selected (<span id="selectedCount">0</span>)
                </button>
            </div>
        </div>

        <!-- Employee Table -->
        <div class="table-container">
            <?php if ($employees && $employees->num_rows > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th style="width: 40px;">
                            <input type="checkbox" class="checkbox" id="selectAll" onclick="toggleAll(this)">
                        </th>
                        <th>Employee</th>
                        <th>Contact</th>
                        <th>Department</th>
                        <th>Position</th>
                        <th>Role</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($emp = $employees->fetch_assoc()): 
                        $avatar = strtoupper(substr($emp['first_name'], 0, 1) . substr($emp['last_name'], 0, 1));
                    ?>
                    <tr>
                        <td>
                            <input type="checkbox" class="checkbox employee-checkbox" value="<?php echo $emp['employee_id']; ?>" onchange="updateBulkActions()">
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div class="employee-avatar"><?php echo $avatar; ?></div>
                                <div>
                                    <div style="font-weight: 600;"><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></div>
                                    <div style="font-size: 0.75rem; color: var(--gray-500);">ID: #<?php echo str_pad($emp['employee_id'], 4, '0', STR_PAD_LEFT); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?php echo htmlspecialchars($emp['email']); ?></div>
                            <div style="font-size: 0.8rem; color: var(--gray-500);"><?php echo htmlspecialchars($emp['phone'] ?? 'No phone'); ?></div>
                        </td>
                        <td><?php echo htmlspecialchars($emp['department_name'] ?? 'Unassigned'); ?></td>
                        <td><?php echo htmlspecialchars($emp['position']); ?></td>
                        <td>
                            <span class="role-badge <?php echo $emp['role']; ?>">
                                <i class="fas fa-<?php echo $emp['role'] == 'admin' ? 'crown' : 'user'; ?>"></i>
                                <?php echo ucfirst($emp['role']); ?>
                            </span>
                        </td>
                        <td style="text-align: center;">
                            <div class="action-group">
                                <button class="action-btn view" onclick="viewEmployee(<?php echo $emp['employee_id']; ?>)">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button class="action-btn edit" onclick="editEmployee(<?php echo $emp['employee_id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="action-btn delete" onclick="deleteEmployee(<?php echo $emp['employee_id']; ?>, '<?php echo htmlspecialchars(addslashes($emp['first_name'] . ' ' . $emp['last_name']), ENT_QUOTES); ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <h3>No Employees Found</h3>
                <p>Get started by adding your first employee.</p>
                <button class="btn btn-primary" onclick="openModal('addModal')">
                    <i class="fas fa-user-plus"></i> Add Employee
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ========== ADD EMPLOYEE MODAL ========== -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Add New Employee</h3>
                <button class="close-modal" onclick="closeModal('addModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_employee">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name <span style="color: var(--danger);">*</span></label>
                            <input type="text" name="first_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Last Name <span style="color: var(--danger);">*</span></label>
                            <input type="text" name="last_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email <span style="color: var(--danger);">*</span></label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Password <span style="color: var(--danger);">*</span></label>
                            <input type="password" name="password" id="password" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="text" name="phone" class="form-control" placeholder="+1 234 567 8900">
                        </div>
                        <div class="form-group">
                            <label>Position <span style="color: var(--danger);">*</span></label>
                            <input type="text" name="position" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Department <span style="color: var(--danger);">*</span></label>
                            <select name="department_id" class="form-control" required>
                                <option value="">Select Department</option>
                                <?php 
                                $departments->data_seek(0);
                                while($dept = $departments->fetch_assoc()): 
                                ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" class="form-control">
                                <option value="employee">Employee</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('addModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Employee</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ========== EDIT EMPLOYEE MODAL ========== -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(145deg, #1f8b4c, #0e5e3a);">
                <h3><i class="fas fa-user-edit"></i> Edit Employee</h3>
                <button class="close-modal" onclick="closeModal('editModal')">&times;</button>
            </div>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update_employee">
                <input type="hidden" name="employee_id" id="edit_id">
                <div class="modal-body">
                    <div style="display: flex; align-items: center; gap: 1rem; background: var(--gray-100); padding: 1rem; border-radius: 16px; margin-bottom: 1.5rem;">
                        <div class="employee-avatar" style="width: 60px; height: 60px; font-size: 1.5rem;" id="edit_avatar">JD</div>
                        <div>
                            <h4 style="font-weight: 700;" id="edit_name_display">John Doe</h4>
                            <p style="color: var(--gray-600); font-size: 0.85rem;" id="edit_email_display">john@example.com</p>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="password" id="edit_password" class="form-control" placeholder="Leave empty to keep current">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="text" name="phone" id="edit_phone" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Position</label>
                            <input type="text" name="position" id="edit_position" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Department</label>
                            <select name="department_id" id="edit_department_id" class="form-control" required>
                                <option value="">Select Department</option>
                                <?php 
                                $departments->data_seek(0);
                                while($dept = $departments->fetch_assoc()): 
                                ?>
                                <option value="<?php echo $dept['department_id']; ?>">
                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Role</label>
                            <select name="role" id="edit_role" class="form-control">
                                <option value="employee">Employee</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('editModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary" style="background: linear-gradient(145deg, #1f8b4c, #0e5e3a);">Update Employee</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ========== VIEW EMPLOYEE MODAL ========== -->
    <div class="modal" id="viewModal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header" style="background: linear-gradient(145deg, #2c7da0, #1e5f8e);">
                <h3><i class="fas fa-user-circle"></i> Employee Details</h3>
                <button class="close-modal" onclick="closeModal('viewModal')">&times;</button>
            </div>
            <div class="modal-body" id="viewContent">
                <!-- Loaded dynamically -->
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal('viewModal')">Close</button>
                <button class="btn btn-primary" id="viewEditBtn">Edit Employee</button>
            </div>
        </div>
    </div>

    <!-- ========== DELETE CONFIRM MODAL ========== -->
    <div class="modal" id="deleteModal">
        <div class="modal-content" style="max-width: 450px;">
            <div class="modal-header" style="background: linear-gradient(145deg, #c2413c, #9b1d1d);">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h3>
                <button class="close-modal" onclick="closeModal('deleteModal')">&times;</button>
            </div>
            <div class="modal-body" style="text-align: center; padding: 2rem;">
                <i class="fas fa-user-minus" style="font-size: 4rem; color: var(--danger); margin-bottom: 1rem;"></i>
                <h4 style="font-size: 1.3rem; font-weight: 700; margin-bottom: 0.5rem;">Are you sure?</h4>
                <p style="color: var(--gray-600); margin-bottom: 1.5rem;">
                    You are about to delete <strong id="deleteEmployeeName">John Doe</strong>. This action cannot be undone.
                </p>
                <div style="display: flex; gap: 1rem; justify-content: center;">
                    <button class="btn btn-outline" onclick="closeModal('deleteModal')">Cancel</button>
                    <a href="#" id="deleteConfirmBtn" class="btn btn-danger">Delete Permanently</a>
                </div>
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
            url.searchParams.set('department', document.getElementById('departmentFilter').value);
            url.searchParams.set('role', document.getElementById('roleFilter').value);
            url.searchParams.set('search', document.getElementById('searchInput').value);
            window.location.href = url.toString();
        }
        
        function clearFilters() {
            window.location.href = window.location.pathname;
        }
        
        // ========== BULK ACTIONS ==========
        function toggleAll(checkbox) {
            const checkboxes = document.querySelectorAll('.employee-checkbox');
            checkboxes.forEach(cb => cb.checked = checkbox.checked);
            updateBulkActions();
        }
        
        function updateBulkActions() {
            const checkboxes = document.querySelectorAll('.employee-checkbox:checked');
            const count = checkboxes.length;
            const bulkActions = document.getElementById('bulkActions');
            
            if (count > 0) {
                bulkActions.style.display = 'block';
                document.getElementById('selectedCount').textContent = count;
            } else {
                bulkActions.style.display = 'none';
            }
        }
        
        function bulkDelete() {
            const checkboxes = document.querySelectorAll('.employee-checkbox:checked');
            const ids = Array.from(checkboxes).map(cb => cb.value);
            
            if (ids.length === 0) return;
            
            if (confirm(`Are you sure you want to delete ${ids.length} employee(s)?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const action = document.createElement('input');
                action.name = 'action';
                action.value = 'bulk_delete';
                form.appendChild(action);
                
                ids.forEach(id => {
                    const input = document.createElement('input');
                    input.name = 'employee_ids[]';
                    input.value = id;
                    form.appendChild(input);
                });
                
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // ========== EMPLOYEE CRUD ==========
        function viewEmployee(id) {
            fetch(`?get_employee=${id}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.error) {
                        alert(data.error);
                        return;
                    }
                    
                    const avatar = (data.first_name[0] + data.last_name[0]).toUpperCase();
                    const html = `
                        <div style="text-align: center; margin-bottom: 1.5rem;">
                            <div style="width: 80px; height: 80px; background: var(--accent-gradient); border-radius: 20px; display: flex; align-items: center; justify-content: center; color: white; font-size: 2rem; font-weight: 700; margin: 0 auto 1rem;">
                                ${avatar}
                            </div>
                            <h3 style="font-weight: 700;">${data.first_name} ${data.last_name}</h3>
                            <span class="role-badge ${data.role}" style="margin-top: 0.5rem; display: inline-block;">${data.role.toUpperCase()}</span>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Email</div>
                                <div style="font-weight: 500;">${data.email}</div>
                            </div>
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Phone</div>
                                <div style="font-weight: 500;">${data.phone || 'N/A'}</div>
                            </div>
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Department</div>
                                <div style="font-weight: 500;">${data.department_name || 'Unassigned'}</div>
                            </div>
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Position</div>
                                <div style="font-weight: 500;">${data.position}</div>
                            </div>
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Employee ID</div>
                                <div style="font-weight: 500;">#${String(data.employee_id).padStart(4, '0')}</div>
                            </div>
                            <div>
                                <div style="font-size: 0.75rem; color: var(--gray-500);">Joined</div>
                                <div style="font-weight: 500;">${data.created_date ? new Date(data.created_date).toLocaleDateString() : 'N/A'}</div>
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('viewContent').innerHTML = html;
                    document.getElementById('viewEditBtn').onclick = function() {
                        closeModal('viewModal');
                        editEmployee(id);
                    };
                    
                    openModal('viewModal');
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading employee details. Please check console for details.');
                });
        }
        
        function editEmployee(id) {
            fetch(`?get_employee=${id}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.error) {
                        alert(data.error);
                        return;
                    }
                    
                    document.getElementById('edit_id').value = data.employee_id;
                    document.getElementById('edit_first_name').value = data.first_name;
                    document.getElementById('edit_last_name').value = data.last_name;
                    document.getElementById('edit_email').value = data.email;
                    document.getElementById('edit_phone').value = data.phone || '';
                    document.getElementById('edit_position').value = data.position;
                    document.getElementById('edit_department_id').value = data.department_id;
                    document.getElementById('edit_role').value = data.role;
                    document.getElementById('edit_password').value = '';
                    
                    const avatar = (data.first_name[0] + data.last_name[0]).toUpperCase();
                    document.getElementById('edit_avatar').textContent = avatar;
                    document.getElementById('edit_name_display').textContent = `${data.first_name} ${data.last_name}`;
                    document.getElementById('edit_email_display').textContent = data.email;
                    
                    openModal('editModal');
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading employee data. Please check console for details.');
                });
        }
        
        function deleteEmployee(id, name) {
            document.getElementById('deleteEmployeeName').textContent = name;
            document.getElementById('deleteConfirmBtn').href = `?delete=${id}`;
            openModal('deleteModal');
        }
        
        // ========== CHATBOT ==========
        function toggleChat() {
            document.getElementById('chatWindow').classList.toggle('open');
        }
        
        // ========== INITIALIZE ==========
        document.addEventListener('DOMContentLoaded', function() {
            // Open Add Employee modal automatically when coming from dashboard
const params = new URLSearchParams(window.location.search);
if (params.get('openAdd') === '1') {
    openModal('addModal');
    history.replaceState({}, document.title, window.location.pathname);
}
            // Auto-hide alerts
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(el => {
                    el.style.opacity = '0';
                    setTimeout(() => el.style.display = 'none', 500);
                });
            }, 5000);
            
            // Search on enter
            document.getElementById('searchInput').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') applyFilters();
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>