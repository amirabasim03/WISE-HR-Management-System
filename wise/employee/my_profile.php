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

// Get notification count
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

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);

// ====================== PROFILE DATA ======================
$employee_data = null;
$dept_name = '';

$profile_sql = "SELECT e.*, d.department_name 
                FROM EMPLOYEE e
                LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
                WHERE e.employee_id = ?";
$profile_stmt = $conn->prepare($profile_sql);
if ($profile_stmt) {
    $profile_stmt->bind_param("i", $employee_id);
    $profile_stmt->execute();
    $profile_result = $profile_stmt->get_result();
    $employee_data = $profile_result->fetch_assoc();
    $profile_stmt->close();
}

if (!$employee_data) {
    // Fallback: use session data
    $employee_data = [
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $employee_email,
        'phone' => '',
        'position' => '',
        'department_name' => 'Not Assigned',
        'role' => 'employee',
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
        $check_stmt->bind_param("i", $employee_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $row = $check_result->fetch_assoc();
        $check_stmt->close();
        
        if ($row && $current_password === $row['password_hash']) {
            // Update to new password
            $new_hash = $new_password;
            $update_sql = "UPDATE EMPLOYEE SET password_hash = ? WHERE employee_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("si", $new_hash, $employee_id);
            if ($update_stmt->execute()) {
                $message = '✅ Password changed successfully.';
                $message_type = 'success';
                
                // Optional: send notification to employee about password change
                $notif_title = 'Password Changed';
                $notif_msg = 'Your password was successfully changed.';
                $notif_type = 'info';
                $notif_sql = "INSERT INTO NOTIFICATION (employee_id, title, message, type) VALUES (?, ?, ?, ?)";
                $notif_stmt = $conn->prepare($notif_sql);
                $notif_stmt->bind_param("isss", $employee_id, $notif_title, $notif_msg, $notif_type);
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
    <title>WISE · My Profile</title>
    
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
        .alert-success { border-left-color: var(--success); background: var(--success-light); color: #1f4f2b; }
        .alert-error { border-left-color: var(--danger); background: var(--danger-light); color: #742a2a; }
        .alert-info { border-left-color: var(--info); background: var(--info-light); color: #1e4b77; }
        .alert-warning { border-left-color: var(--warning); background: var(--warning-light); color: #9e4a1a; }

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
            box-shadow: 0 15px 25px rgba(44,82,130,0.3);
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
            box-shadow: 0 0 0 3px rgba(58,110,165,0.1);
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
            box-shadow: 0 8px 16px rgba(44,82,130,0.25);
        }
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 16px 25px rgba(44,82,130,0.35);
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
                    <?php echo $employee_initial; ?>
                </div>
                <h2 class="card-title"><i class="fas fa-user"></i> Personal Information</h2>
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-tag"></i> First Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['first_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-tag"></i> Last Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['last_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-phone"></i> Phone</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['phone'] ?: 'Not provided'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-briefcase"></i> Position</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['position'] ?: 'Not specified'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-building"></i> Department</span>
                        <span class="info-value"><?php echo htmlspecialchars($employee_data['department_name'] ?: 'Not Assigned'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-user-shield"></i> Role</span>
                        <span class="info-value"><?php echo ucfirst(htmlspecialchars($employee_data['role'])); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar-alt"></i> Member Since</span>
                        <span class="info-value"><?php echo date('F j, Y', strtotime($employee_data['created_date'])); ?></span>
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

                <!-- Additional info: last password change? Could be added if we had a field -->
                <div style="margin-top: 2rem; padding-top: 1rem; border-top: 1px solid var(--gray-200);">
                    <p style="color: var(--gray-500); font-size: 0.9rem;">
                        <i class="fas fa-shield-alt"></i> For your security, choose a strong password that you don't use elsewhere.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Optional: Auto-dismiss alerts -->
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