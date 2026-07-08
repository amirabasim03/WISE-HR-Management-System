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

// Get admin data from session
$admin_id = $_SESSION['employee_id'] ?? 0;
$first_name = $_SESSION['first_name'] ?? 'Admin';
$last_name = $_SESSION['last_name'] ?? '';
$admin_name = $first_name . " " . $last_name;
$admin_email = $_SESSION['email'] ?? '';
$admin_initial = strtoupper(substr($first_name, 0, 1)) ?: 'A';

// Initialize variables
$notification_count = 0;
$pending_leaves = 0;
$pending_enrollments = 0;
$employee_count = 0;

// Get notification count
$notif_sql = "SELECT COUNT(*) as count FROM NOTIFICATION WHERE employee_id = ? AND is_read = FALSE";
$notif_stmt = $conn->prepare($notif_sql);
if ($notif_stmt) {
    $notif_stmt->bind_param("i", $admin_id);
    $notif_stmt->execute();
    $notif_result = $notif_stmt->get_result();
    $notification_count = $notif_result->fetch_assoc()['count'] ?? 0;
    $notif_stmt->close();
}

// Get pending leaves count
$pending_leaves_sql = "SELECT COUNT(*) as count FROM LEAVE_REQUEST WHERE status = 'pending'";
$pending_leaves_result = $conn->query($pending_leaves_sql);
$pending_leaves = $pending_leaves_result->fetch_assoc()['count'] ?? 0;

// Get pending enrollments count
$pending_enrollments_sql = "SELECT COUNT(*) as count FROM ENROLLMENT WHERE status = 'pending'";
$pending_enrollments_result = $conn->query($pending_enrollments_sql);
$pending_enrollments = $pending_enrollments_result->fetch_assoc()['count'] ?? 0;

// Get employee count
$employee_count_sql = "SELECT COUNT(*) as count FROM EMPLOYEE";
$employee_count_result = $conn->query($employee_count_sql);
$employee_count = $employee_count_result->fetch_assoc()['count'] ?? 0;

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);

// ====================== PROFILE DATA ======================
$admin_data = null;

$profile_sql = "SELECT e.*, d.department_name 
                FROM EMPLOYEE e
                LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
                WHERE e.employee_id = ?";
$profile_stmt = $conn->prepare($profile_sql);
if ($profile_stmt) {
    $profile_stmt->bind_param("i", $admin_id);
    $profile_stmt->execute();
    $profile_result = $profile_stmt->get_result();
    $admin_data = $profile_result->fetch_assoc();
    $profile_stmt->close();
}

if (!$admin_data) {
    // Fallback: use session data
    $admin_data = [
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $admin_email,
        'phone' => '',
        'position' => 'Administrator',
        'department_name' => 'Management',
        'role' => 'admin',
        'created_date' => date('Y-m-d H:i:s')
    ];
}

// ====================== HANDLE PASSWORD CHANGE ======================
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validation
    $errors = [];
    
    if (empty($current_password)) {
        $errors[] = 'Current password is required.';
    }
    if (empty($new_password)) {
        $errors[] = 'New password is required.';
    } elseif (strlen($new_password) < 6) {
        $errors[] = 'New password must be at least 6 characters.';
    }
    if ($new_password !== $confirm_password) {
        $errors[] = 'New password and confirmation do not match.';
    }
    
    if (empty($errors)) {
        // Verify current password
        $check_sql = "SELECT password_hash FROM EMPLOYEE WHERE employee_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $admin_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $row = $check_result->fetch_assoc();
        $check_stmt->close();
        
        if ($row && $current_password === $row['password_hash']) {
            // Update to new password
            $new_hash = $new_password;
            $update_sql = "UPDATE EMPLOYEE SET password_hash = ? WHERE employee_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("si", $new_hash, $admin_id);
            if ($update_stmt->execute()) {
                $message = '✅ Password changed successfully.';
                $message_type = 'success';
                
                // Send notification to admin about password change
                $notif_title = 'Password Changed';
                $notif_msg = 'Your password was successfully changed.';
                $notif_type = 'info';
                $notif_sql = "INSERT INTO NOTIFICATION (employee_id, title, message, type) VALUES (?, ?, ?, ?)";
                $notif_stmt = $conn->prepare($notif_sql);
                $notif_stmt->bind_param("isss", $admin_id, $notif_title, $notif_msg, $notif_type);
                $notif_stmt->execute();
                $notif_stmt->close();
            } else {
                $message = '❌ Failed to update password. Please try again.';
                $message_type = 'error';
            }
            $update_stmt->close();
        } else {
            $errors[] = 'Current password is incorrect.';
        }
    }
    
    if (!empty($errors)) {
        $message = implode('<br>', $errors);
        $message_type = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <title>WISE · Admin Profile</title>
    
    <!-- Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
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
            max-width: 1200px;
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
        .alert-error { border-left-color: var(--danger); background: var(--danger-light); color: #5f1f1f; }
        .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e5f8e; }
        .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #b45a1c; }

        /* ---------- PROFILE PAGE STYLES ---------- */
        .profile-header {
            margin-bottom: 2rem;
        }
        .profile-header h1 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--gray-900);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }

        .profile-card {
            background: white;
            border-radius: var(--radius-xl);
            padding: 2rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-200);
            transition: var(--transition);
        }
        .profile-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 0.8rem;
            border-bottom: 2px solid var(--gray-100);
        }

        .info-grid {
            display: grid;
            gap: 1.5rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
        }
        .info-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--gray-500);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .info-value {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--gray-800);
            background: var(--gray-50);
            padding: 0.8rem 1rem;
            border-radius: var(--radius-md);
            border: 1px solid var(--gray-200);
        }

        /* Avatar large */
        .profile-avatar-large {
            width: 120px;
            height: 120px;
            background: var(--accent-gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 3rem;
            margin: 0 auto 1.5rem;
            box-shadow: 0 15px 25px rgba(0,180,179,0.3);
            border: 4px solid white;
        }

        /* Password form */
        .password-form {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .form-group label {
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .form-group input {
            padding: 0.9rem 1.2rem;
            border: 1.5px solid var(--gray-300);
            border-radius: 40px;
            font-size: 1rem;
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
        }
        .form-group input:focus {
            border-color: var(--accent);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,180,179,0.1);
        }
        .btn {
            padding: 0.9rem 2rem;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1rem;
            border: none;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            font-family: 'Inter', sans-serif;
            background: var(--accent-gradient);
            color: white;
            box-shadow: 0 8px 16px rgba(0,180,179,0.25);
        }
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 16px 25px rgba(0,180,179,0.35);
        }

        .password-requirements {
            font-size: 0.8rem;
            color: var(--gray-500);
            margin-top: -0.5rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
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

    <!-- ========== MAIN CONTENT ========== -->
    <div class="main-wrapper">
        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert-modern alert-<?php echo $message_type; ?>">
            <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
            <span><?php echo $message; ?></span>
        </div>
        <?php endif; ?>

        <div class="profile-header">
            <h1><i class="fas fa-id-card" style="color: var(--accent);"></i> My Profile</h1>
        </div>

        <div class="profile-grid">
            <!-- Left Column: Profile Information -->
            <div class="profile-card">
                <div class="profile-avatar-large">
                    <?php echo $admin_initial; ?>
                </div>
                <h2 class="card-title"><i class="fas fa-user"></i> Personal Information</h2>
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-tag"></i> First Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['first_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-tag"></i> Last Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['last_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-phone"></i> Phone</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['phone'] ?: 'Not provided'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-briefcase"></i> Position</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['position'] ?: 'Administrator'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-building"></i> Department</span>
                        <span class="info-value"><?php echo htmlspecialchars($admin_data['department_name'] ?: 'Management'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-shield"></i> Role</span>
                        <span class="info-value"><?php echo ucfirst(htmlspecialchars($admin_data['role'])); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar-alt"></i> Member Since</span>
                        <span class="info-value"><?php echo date('F j, Y', strtotime($admin_data['created_date'])); ?></span>
                    </div>
                </div>
            </div>

            <!-- Right Column: Change Password -->
            <div class="profile-card">
                <h2 class="card-title"><i class="fas fa-lock"></i> Security Settings</h2>
                <form method="POST" class="password-form">
                    <div class="form-group">
                        <label><i class="fas fa-key"></i> Current Password</label>
                        <input type="password" name="current_password" required placeholder="Enter current password">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-lock"></i> New Password</label>
                        <input type="password" name="new_password" required placeholder="Enter new password (min. 6 characters)">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-check-circle"></i> Confirm New Password</label>
                        <input type="password" name="confirm_password" required placeholder="Confirm new password">
                    </div>
                    <div class="password-requirements">
                        <i class="fas fa-info-circle"></i> Password must be at least 6 characters long.
                    </div>
                    <button type="submit" name="change_password" class="btn">
                        <i class="fas fa-sync-alt"></i> Update Password
                    </button>
                </form>

                <!-- Additional info -->
                <div style="margin-top: 2rem; padding-top: 1rem; border-top: 1px solid var(--gray-200);">
                    <p style="color: var(--gray-500); font-size: 0.9rem;">
                        <i class="fas fa-shield-alt"></i> For your security, choose a strong password that you don't use elsewhere.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Auto-dismiss alerts -->
    <script>
        setTimeout(() => {
            document.querySelectorAll('.alert-modern').forEach(el => {
                el.style.transition = 'opacity 0.5s';
                el.style.opacity = '0';
                setTimeout(() => el.style.display = 'none', 500);
            });
        }, 5000);
    </script>
</body>
</html>
<?php $conn->close(); ?>