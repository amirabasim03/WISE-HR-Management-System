<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

// Initialize variables with default values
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

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);

// Get latest unread notification
$latest_notification = null;
$latest_notif_sql = "SELECT notification_id, title, message, type 
                     FROM NOTIFICATION 
                     WHERE employee_id = ? AND is_read = FALSE
                     ORDER BY created_date DESC 
                     LIMIT 1";

$latest_stmt = $conn->prepare($latest_notif_sql);
if ($latest_stmt) {
    $latest_stmt->bind_param("i", $employee_id);
    $latest_stmt->execute();
    $result = $latest_stmt->get_result();
    $latest_notification = $result->fetch_assoc();
    
$latest_stmt = $conn->prepare($latest_notif_sql);
if ($latest_stmt) {
    $latest_stmt->bind_param("i", $employee_id);
    $latest_stmt->execute();
    $result = $latest_stmt->get_result();
    $latest_notification = $result->fetch_assoc();
    $latest_stmt->close();
}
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

// Handle AJAX request to mark notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_toast_read'])) {
    $notification_id = (int)($_POST['notification_id'] ?? 0);

    if ($notification_id > 0) {
        $update_sql = "UPDATE NOTIFICATION 
                       SET is_read = TRUE 
                       WHERE notification_id = ? AND employee_id = ?";
        $update_stmt = $conn->prepare($update_sql);

        if ($update_stmt) {
            $update_stmt->bind_param("ii", $notification_id, $employee_id);
            $update_stmt->execute();
            $update_stmt->close();
        }
    }

    exit("success");
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <title>WISE · Employee Portal</title>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Global Styles -->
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
        }

        .toast-notification.show {
            opacity: 1;
            transform: translateY(0);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .nav-menu { display: none; }
            .main-wrapper { padding: 0 1.5rem; }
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
.btn:disabled, .btn.disabled {
    opacity: 0.5;
    cursor: not-allowed;
    pointer-events: none;
}
    </style>
</head>
<body>
    <!-- ========== TOP NAVIGATION ========== -->
    <nav class="top-nav">
        <div class="nav-brand">
            <div class="brand-icon">W</div>
            <div class="brand-text"><span>WISE</span> employee</div>
        </div>
        
        <div class="nav-menu">
            <a href="dashboard.php" class="nav-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>

            <a href="my_leaves.php" class="nav-item <?php echo $current_page == 'my_leaves.php' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> My Leaves
                <?php if($pending_leaves_count > 0): ?>
                    <span class="badge-nav" style="background: var(--warning); color: white;"><?php echo $pending_leaves_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="my_trainings.php" class="nav-item <?php echo $current_page == 'my_trainings.php' ? 'active' : ''; ?>">
                <i class="fas fa-graduation-cap"></i> My Trainings
                <?php if($my_trainings_count > 0): ?>
                    <span class="badge-nav"><?php echo $my_trainings_count; ?></span>
                <?php endif; ?>
            </a>
<a href="<?php echo $progress_training_id ? 'training_progress.php?training_id='.$progress_training_id : 'my_trainings.php'; ?>"
   class="nav-item <?php echo $current_page == 'training_progress.php' ? 'active' : ''; ?>">
    <i class="fas fa-chart-line"></i> My Progress
</a>
            <a href="my_certificates.php" class="nav-item <?php echo $current_page == 'my_certificates.php' ? 'active' : ''; ?>">
                <i class="fas fa-certificate"></i> Certificates
            </a>

        </div>

        <div class="nav-actions">
            <!-- Notifications -->
            <a href="my_notifications.php" class="notification-badge" style="text-decoration: none;">
                <i class="fas fa-bell" style="font-size: 1.4rem; color: var(--gray-600);"></i>
                <?php if($notification_count > 0): ?>
                    <span class="badge"><?php echo $notification_count; ?></span>
                <?php endif; ?>
            </a>
            
            <!-- Profile -->
            <a href="my_profile.php" class="nav-profile">
                <div class="profile-detail">
                    <div class="profile-name"><?php echo htmlspecialchars($employee_name); ?></div>
                    <div class="profile-role"><?php echo htmlspecialchars($department_name); ?></div>
                </div>
                <div class="avatar">
                    <?php echo $employee_initial; ?>
                </div>
            </a>
            
            <!-- Logout Button -->
            <a href="../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <!-- ========== MAIN CONTENT AREA ========== -->
    <div class="main-wrapper">
        <!-- Alert Messages -->
        <?php if (isset($success_message) && $success_message): ?>
            <div class="alert-modern alert-success">
                <i class="fas fa-check-circle" style="font-size: 1.3rem;"></i> 
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message) && $error_message): ?>
            <div class="alert-modern alert-danger">
                <i class="fas fa-exclamation-triangle" style="font-size: 1.3rem;"></i> 
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($info_message) && $info_message): ?>
            <div class="alert-modern alert-info">
                <i class="fas fa-info-circle" style="font-size: 1.3rem;"></i> 
                <?php echo $info_message; ?>
            </div>
        <?php endif; ?>
        <?php if ($latest_notification): ?>
<div 
    id="toastNotification" 
    class="toast-notification"
    data-id="<?php echo (int)$latest_notification['notification_id']; ?>"
>
    <strong><?php echo htmlspecialchars($latest_notification['title']); ?></strong><br>
    <?php echo htmlspecialchars($latest_notification['message']); ?>
</div>

<script>
(() => {
    const toast = document.getElementById("toastNotification");
    if (!toast) return;

    const nid = toast.dataset.id;
    if (!nid) {
        toast.remove();
        return;
    }

    const lastShown = localStorage.getItem("employeeLastToastId");

    if (lastShown === nid) {
        toast.remove();
        return;
    }

    localStorage.setItem("employeeLastToastId", nid);

    setTimeout(() => {
        toast.classList.add("show");
    }, 100);

    fetch("mark_notification_read.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "notification_id=" + encodeURIComponent(nid)
    }).catch(error => console.error("Error marking notification as read:", error));

    setTimeout(() => {
        toast.classList.remove("show");
        setTimeout(() => {
            toast.remove();
        }, 400);
    }, 2500);
})();
</script>
<?php endif; ?>