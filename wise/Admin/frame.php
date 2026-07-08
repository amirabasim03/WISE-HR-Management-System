<?php
session_start();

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



?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <title>WISE · Enterprise Admin</title>
    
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

        /* ---------- CHATBOT FLOATING BUTTON ---------- */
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

        /* Chat Window */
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

        /* ---------- UTILITY CLASSES ---------- */
        .hidden-section { display: none; }
        .active-section { display: block; }
        
        .btn {
            padding: 0.7rem 1.8rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            border: 1px solid transparent;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            text-decoration: none;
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
            background: white;
            border: 1px solid var(--danger);
            color: var(--danger);
        }
        .btn-danger:hover {
            background: var(--danger);
            color: white;
        }

        .badge {
            padding: 0.4rem 1rem;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .badge-success { background: var(--success-light); color: #1f5e3e; }
        .badge-warning { background: var(--warning-light); color: #b45a1c; }
        .badge-danger { background: var(--danger-light); color: #a13e3e; }
        .badge-info { background: var(--info-light); color: #1e5f8e; }
        .badge-purple { background: var(--purple-light); color: var(--purple); }

        /* Responsive */
        @media (max-width: 1200px) {
            .nav-menu { display: none; }
            .main-wrapper { padding: 0 1.5rem; }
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

    </style>
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>
    <!-- ========== TOP NAVIGATION ========== -->
    <nav class="top-nav">
        <div class="nav-brand">
            <div class="brand-icon">W</div>
            <div class="brand-text"><span>WISE</span> portal</div>
        </div>
        
        <div class="nav-menu">
            <a href="dashboard.php" class="nav-item <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="employees.php" class="nav-item <?php echo $current_page == 'employees.php' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i> Employees
                <?php if($employee_count > 0): ?>
                    <span class="badge-nav"><?php echo $employee_count; ?></span>
                <?php endif; ?>
            </a>
            <a href="department.php" class="nav-item <?php echo $current_page == 'department.php' ? 'active' : ''; ?>">
                <i class="fas fa-building"></i> Departments
            </a>
            <a href="training.php" class="nav-item <?php echo $current_page == 'training.php' ? 'active' : ''; ?>">
                <i class="fas fa-graduation-cap"></i> Trainings
            </a>
            <a href="leaves.php" class="nav-item <?php echo $current_page == 'leaves.php' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> Leaves
                <?php if($pending_leaves > 0): ?>
                    <span class="badge-nav" style="background: var(--danger); color: white;"><?php echo $pending_leaves; ?></span>
                <?php endif; ?>
            </a>
            <a href="certificate.php" class="nav-item <?php echo $current_page == 'certificate.php' ? 'active' : ''; ?>">
                <i class="fas fa-certificate"></i> Certificates
            </a>
        </div>

        <div class="nav-actions">
            <!-- Notifications -->
            <a href="notifications.php" class="notification-badge" style="text-decoration: none;">
                <i class="fas fa-bell" style="font-size: 1.4rem; color: var(--gray-600);"></i>
                <?php if($notification_count > 0): ?>
                    <span class="badge"><?php echo $notification_count; ?></span>
                <?php endif; ?>
            </a>
            
            <!-- Profile -->
            <a href="profile.php" class="nav-profile">
                <div class="profile-detail">
                    <div class="profile-name"><?php echo htmlspecialchars($admin_name); ?></div>
                    <div class="profile-role">Administrator</div>
                </div>
                <div class="avatar">
                    <?php echo $admin_initial; ?>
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
        <!-- Alert Messages - يمكن استدعاؤها من الصفحات -->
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

    const lastShown = localStorage.getItem("lastToastId");

    if (lastShown === nid) {
        toast.remove();
        return;
    }

    localStorage.setItem("lastToastId", nid);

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


        </body>