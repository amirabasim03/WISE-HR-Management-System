<?php
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "WISE";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("<div class='alert alert-error'><i class='fas fa-exclamation-circle'></i> Connection failed: " . $conn->connect_error . "</div>");
}

// Initialize variables
$email = $password = "";
$email_err = $password_err = "";
$login_err = "";

// Processing form data when form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Check if email is empty
    if (empty(trim($_POST["email"]))) {
        $email_err = "Please enter your email.";
        $login_err = "Please enter your email."; // لجعل الرسالة تظهر في الصندوق العلوي
    } else {
        $email = trim($_POST["email"]);
    }

    // Check if password is empty
    if (empty(trim($_POST["password"]))) {
        $password_err = "Please enter your password.";
        if (empty($login_err)) { // إذا لم تكن هناك رسالة خطأ للإيميل، نضع رسالة الباسورد
            $login_err = "Please enter your password.";
        }
    } else {
        $password = trim($_POST["password"]);
    }

    // Validate credentials (only if no empty field errors)
    if (empty($email_err) && empty($password_err)) {
        $sql = "SELECT employee_id, first_name, last_name, email, password_hash, role, department_id FROM EMPLOYEE WHERE email = ?";

        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $param_email);
            $param_email = $email;

            if ($stmt->execute()) {
                $stmt->store_result();

                if ($stmt->num_rows == 1) {
                    $stmt->bind_result($id, $first_name, $last_name, $email, $hashed_password, $role, $department_id);
                    if ($stmt->fetch()) {
                        if ($password === $hashed_password) {
                            session_start();

                            $_SESSION["loggedin"] = true;
                            $_SESSION["employee_id"] = $id;
                            $_SESSION["first_name"] = $first_name;
                            $_SESSION["last_name"] = $last_name;
                            $_SESSION["email"] = $email;
                            $_SESSION["role"] = $role;
                            $_SESSION["department_id"] = $department_id;

                            // رسالة نجاح قبل التوجيه
                            $_SESSION["login_success"] = "Login successful! Welcome, $first_name.";

                            // التحقق من الدور لتوجيه حسبه
                            if ($role === "admin") {
                                header("location: admin/dashboard.php");
                            } else {
                                header("location: employee/dashboard.php");
                            }
                            exit;
                        } else {
                            $login_err = "Invalid email or password.";
                        }
                    }
                } else {
                    $login_err = "Invalid email or password.";
                }
            } else {
                $login_err = "Oops! Something went wrong. Please try again later.";
            }

            $stmt->close();
        }
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - WISE Training System</title>
    <style>
        /* كل الكود الموجود في الـ style كما هو لم يتغير مطلقاً */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #1abc9c;
            --light-color: #ecf0f1;
            --dark-color: #2c3e50;
            --danger-color: #e74c3c;
            --success-color: #2ecc71;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            display: flex;
            width: 100%;
            max-width: 1000px;
            min-height: 650px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--shadow);
            background-color: white;
        }

        .left-panel {
            flex: 1;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            padding: 50px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        .left-panel::before {
            content: '';
            position: absolute;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            top: -100px;
            right: -100px;
        }

        .left-panel::after {
            content: '';
            position: absolute;
            width: 200px;
            height: 200px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.05);
            bottom: -80px;
            left: -80px;
        }

        .logo {
            display: flex;
            align-items: center;
            margin-bottom: 40px;
            z-index: 1;
            position: relative;
        }

        .logo-icon {
            width: 60px;
            height: 60px;
            background-color: rgba(255, 255, 255, 0.2);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 28px;
            font-weight: bold;
        }

        .logo-text {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .welcome-title {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 20px;
            line-height: 1.2;
            z-index: 1;
            position: relative;
        }

        .welcome-text {
            font-size: 16px;
            line-height: 1.6;
            opacity: 0.9;
            margin-bottom: 30px;
            z-index: 1;
            position: relative;
        }

        .features {
            list-style: none;
            margin-top: 20px;
            z-index: 1;
            position: relative;
        }

        .features li {
            margin-bottom: 15px;
            display: flex;
            align-items: center;
        }

        .features li i {
            margin-right: 12px;
            color: var(--accent-color);
            font-size: 18px;
        }

        .right-panel {
            flex: 1;
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background-color: white;
        }

        .login-header {
            margin-bottom: 40px;
        }

        .login-title {
            font-size: 32px;
            color: var(--primary-color);
            margin-bottom: 10px;
            font-weight: 700;
        }

        .login-subtitle {
            color: #7f8c8d;
            font-size: 16px;
        }

        .form-group {
            margin-bottom: 25px;
            position: relative;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: var(--dark-color);
            font-weight: 600;
            font-size: 14px;
        }

        .input-with-icon {
            position: relative;
        }

        .input-with-icon i {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: #95a5a6;
            font-size: 18px;
        }

        .form-control {
            width: 100%;
            padding: 16px 20px 16px 50px;
            border: 2px solid #e8f0fe;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s;
            background-color: #f8fafc;
            color: var(--dark-color);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--secondary-color);
            background-color: white;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }

        .password-toggle {
            position: absolute;
            right: 18px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #95a5a6;
            cursor: pointer;
            font-size: 18px;
        }

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .remember-me {
            display: flex;
            align-items: center;
        }

        .remember-me input {
            margin-right: 8px;
        }

        .forgot-password {
            color: var(--secondary-color);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s;
        }

        .forgot-password:hover {
            color: var(--primary-color);
            text-decoration: underline;
        }

        .login-btn {
            width: 100%;
            padding: 18px;
            background: linear-gradient(to right, var(--secondary-color), var(--accent-color));
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.2);
            letter-spacing: 0.5px;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.3);
        }

        .login-btn:active {
            transform: translateY(0);
        }

        .divider {
            text-align: center;
            margin: 30px 0;
            position: relative;
            color: #95a5a6;
        }

        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background-color: #ecf0f1;
            z-index: 1;
        }

        .divider span {
            background-color: white;
            padding: 0 15px;
            position: relative;
            z-index: 2;
        }

        .demo-accounts {
            background-color: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-top: 30px;
            border-left: 4px solid var(--accent-color);
        }

        .demo-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
        }

        .demo-title i {
            margin-right: 8px;
        }

        .demo-account {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 13px;
        }

        .demo-role {
            font-weight: 600;
            color: var(--dark-color);
        }

        .demo-credentials {
            color: #7f8c8d;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            color: #95a5a6;
            font-size: 14px;
        }

        .footer a {
            color: var(--secondary-color);
            text-decoration: none;
        }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            font-weight: 500;
        }

        .alert-error {
            background-color: rgba(231, 76, 60, 0.1);
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        .alert-success {
            background-color: rgba(46, 204, 113, 0.1);
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }

        .alert i {
            margin-right: 10px;
            font-size: 18px;
        }

        @media (max-width: 900px) {
            .login-container {
                flex-direction: column;
                max-width: 500px;
            }
            
            .left-panel {
                padding: 40px 30px;
            }
            
            .right-panel {
                padding: 40px 30px;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<?php
// تكرار اتصال قاعدة البيانات (موجود في الأصل، لم أغير شيئاً)
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "WISE";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("<div class='alert alert-error'><i class='fas fa-exclamation-circle'></i> Connection failed: " . $conn->connect_error . "</div>");
}

// Initialize variables
$email = $password = "";
$email_err = $password_err = "";
$login_err = "";

// Processing form data when form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Check if email is empty
    if (empty(trim($_POST["email"]))) {
        $email_err = "Please enter your email.";
        $login_err = "Please enter your email.";
    } else {
        $email = trim($_POST["email"]);
    }

    // Check if password is empty
    if (empty(trim($_POST["password"]))) {
        $password_err = "Please enter your password.";
        if (empty($login_err)) {
            $login_err = "Please enter your password.";
        }
    } else {
        $password = trim($_POST["password"]);
    }

    // Validate credentials
    if (empty($email_err) && empty($password_err)) {
        $sql = "SELECT employee_id, first_name, last_name, email, password_hash, role, department_id FROM EMPLOYEE WHERE email = ?";

        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $param_email);
            $param_email = $email;

            if ($stmt->execute()) {
                $stmt->store_result();

                if ($stmt->num_rows == 1) {
                    $stmt->bind_result($id, $first_name, $last_name, $email, $hashed_password, $role, $department_id);
                    if ($stmt->fetch()) {
                        if ($password === $hashed_password) {
                            session_start();

                            $_SESSION["loggedin"] = true;
                            $_SESSION["employee_id"] = $id;
                            $_SESSION["first_name"] = $first_name;
                            $_SESSION["last_name"] = $last_name;
                            $_SESSION["email"] = $email;
                            $_SESSION["role"] = $role;
                            $_SESSION["department_id"] = $department_id;

                            $_SESSION["login_success"] = "Login successful! Welcome, $first_name.";

                            if ($role === "admin") {
                                header("location: admin/dashboard.php");
                            } else {
                                header("location: employee/dashboard.php");
                            }
                            exit;
                        } else {
                            $login_err = "Invalid email or password.";
                        }
                    }
                } else {
                    $login_err = "Invalid email or password.";
                }
            } else {
                $login_err = "Oops! Something went wrong. Please try again later.";
            }

            $stmt->close();
        }
    }

    $conn->close();
}
?>

    
    <div class="login-container">
        <div class="left-panel">
            <div class="logo">
                <div class="logo-icon">W</div>
                <div class="logo-text">WISE</div>
            </div>
            <h1 class="welcome-title">Workplace Integrated Skills Enhancement</h1>
            <p class="welcome-text">Welcome back to the WISE Training & Development System. Access your personalized dashboard to continue your professional growth journey.</p>
            
            <ul class="features">
                <li><i class="fas fa-check-circle"></i> Track your training progress</li>
                <li><i class="fas fa-check-circle"></i> Access certification programs</li>
                <li><i class="fas fa-check-circle"></i> Monitor performance evaluations</li>
                <li><i class="fas fa-check-circle"></i> Manage leave requests</li>
                <li><i class="fas fa-check-circle"></i> Receive personalized notifications</li>
            </ul>
        </div>
        
        <div class="right-panel">
            <div class="login-header">
                <h1 class="login-title">Sign In</h1>
                <p class="login-subtitle">Enter your credentials to access your account</p>
            </div>
            
            <?php 
            if (!empty($login_err)) {
                echo '<div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> ' . $login_err . '</div>';
            }        
            ?>
            
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <div class="input-with-icon">
                        <i class="fas fa-envelope"></i>
                        <input type="email" name="email" class="form-control <?php echo (!empty($email_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $email; ?>" placeholder="Enter your email address">
                    </div>
                    <?php 
                    if (!empty($email_err)) {
                        echo '<div style="color: var(--danger-color); font-size: 14px; margin-top: 5px;">' . $email_err . '</div>';
                    }
                    ?>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Password</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" class="form-control <?php echo (!empty($password_err)) ? 'is-invalid' : ''; ?>" placeholder="Enter your password">
                        <button type="button" class="password-toggle" id="togglePassword">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <?php 
                    if (!empty($password_err)) {
                        echo '<div style="color: var(--danger-color); font-size: 14px; margin-top: 5px;">' . $password_err . '</div>';
                    }
                    ?>
                </div>
                
                <div class="remember-forgot">
                    <div class="remember-me">
                        <input type="checkbox" id="remember" name="remember">
                        <label for="remember">Remember me</label>
                    </div>
                    <a href="#" class="forgot-password">Forgot password?</a>
                </div>
                
                <button type="submit" class="login-btn">Sign In <i class="fas fa-arrow-right"></i></button>
            </form>
            
            <div class="divider"><span>For Demo Purpose</span></div>
            

            
            <div class="footer">
                <p>© 2026 WISE Training System. All rights reserved. <br>  <a href="#">WISE System Development</a></p>
            </div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // تم إزالة الفالديشن القديم الذي كان يعرض alert ويمنع الإرسال
        // ليعمل الفالديشن عبر السيرفر وتظهر الرسائل في الصندوق الأحمر العلوي
        
        // Add some interactive effects (نفس الكود لم يتغير)
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.parentElement.classList.add('focused');
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.parentElement.classList.remove('focused');
            });
        });
    </script>
</body>
</html>