<?php
// Start session
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'peertutor_db');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$email = $password = "";
$email_err = $password_err = $login_err = "";
$remember = false;

// Check if user is already logged in
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("location: dashboard.php");
    exit;
}

// Process login form when submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // Check if email is empty
    if (empty(trim($_POST["email"]))) {
        $email_err = "Please enter email.";
    } else {
        $email = trim($_POST["email"]);
    }
    
    // Check if password is empty
    if (empty(trim($_POST["password"]))) {
        $password_err = "Please enter your password.";
    } else {
        $password = trim($_POST["password"]);
    }
    
    // Check if remember me is checked
    if (isset($_POST["remember"])) {
        $remember = true;
    }
    
    // Validate credentials
    if (empty($email_err) && empty($password_err)) {
        
        // Prepare a select statement
        $sql = "SELECT id, username, email, password, role, full_name, avatar, is_verified, created_at FROM users WHERE email = ?";
        
        if ($stmt = $conn->prepare($sql)) {
            // Bind variables to the prepared statement as parameters
            $stmt->bind_param("s", $param_email);
            
            // Set parameters
            $param_email = $email;
            
            // Attempt to execute the prepared statement
            if ($stmt->execute()) {
                // Store result
                $stmt->store_result();
                
                // Check if email exists, if yes then verify password
                if ($stmt->num_rows == 1) {
                    // Bind result variables
                    $stmt->bind_result($id, $username, $db_email, $hashed_password, $role, $full_name, $avatar, $is_verified, $created_at);
                    
                    if ($stmt->fetch()) {
                        if (password_verify($password, $hashed_password)) {
                            // Password is correct, start a new session
                            
                            // Store data in session variables
                            $_SESSION["loggedin"] = true;
                            $_SESSION["id"] = $id;
                            $_SESSION["username"] = $username;
                            $_SESSION["email"] = $db_email;
                            $_SESSION["role"] = $role;
                            $_SESSION["full_name"] = $full_name;
                            $_SESSION["avatar"] = $avatar;
                            $_SESSION["is_verified"] = $is_verified;
                            
                            // Set remember me cookie if requested
                            if ($remember) {
                                $token = bin2hex(random_bytes(32));
                                $expiry = time() + (86400 * 30); // 30 days
                                
                                // Store token in database
                                $token_sql = "INSERT INTO user_tokens (user_id, token, expiry) VALUES (?, ?, FROM_UNIXTIME(?))";
                                if ($token_stmt = $conn->prepare($token_sql)) {
                                    $token_stmt->bind_param("isi", $id, $token, $expiry);
                                    $token_stmt->execute();
                                    $token_stmt->close();
                                }
                                
                                // Set cookie
                                setcookie("remember_token", $token, $expiry, "/", "", true, true);
                            }
                            
                            // Log login activity
                            $ip_address = $_SERVER['REMOTE_ADDR'];
                            $user_agent = $_SERVER['HTTP_USER_AGENT'];
                            $login_time = date('Y-m-d H:i:s');
                            
                            $log_sql = "INSERT INTO login_logs (user_id, login_time, ip_address, user_agent) VALUES (?, ?, ?, ?)";
                            if ($log_stmt = $conn->prepare($log_sql)) {
                                $log_stmt->bind_param("isss", $id, $login_time, $ip_address, $user_agent);
                                $log_stmt->execute();
                                $log_stmt->close();
                            }
                            
                            // Update last login time
                            $update_sql = "UPDATE users SET last_login = NOW() WHERE id = ?";
                            if ($update_stmt = $conn->prepare($update_sql)) {
                                $update_stmt->bind_param("i", $id);
                                $update_stmt->execute();
                                $update_stmt->close();
                            }
                            
                            // Redirect user based on role
                            if ($role == 'admin') {
                                header("location: admin/dashboard.php");
                            } else {
                                header("location: dashboard.php");
                            }
                            exit();
                        } else {
                            // Password is not valid
                            $login_err = "Invalid email or password.";
                        }
                    }
                } else {
                    // Email doesn't exist
                    $login_err = "Invalid email or password.";
                }
            } else {
                $login_err = "Oops! Something went wrong. Please try again later.";
            }
            
            // Close statement
            $stmt->close();
        }
    }
    
    // Close connection
    $conn->close();
}

// Check for remember me cookie
if (!isset($_SESSION["loggedin"]) && isset($_COOKIE["remember_token"])) {
    // Reconnect to database
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    $token = $_COOKIE["remember_token"];
    
    // Verify token from database
    $sql = "SELECT user_id FROM user_tokens WHERE token = ? AND expiry > NOW()";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows == 1) {
            $stmt->bind_result($user_id);
            $stmt->fetch();
            
            // Get user data
            $user_sql = "SELECT id, username, email, role, full_name, avatar, is_verified FROM users WHERE id = ?";
            if ($user_stmt = $conn->prepare($user_sql)) {
                $user_stmt->bind_param("i", $user_id);
                $user_stmt->execute();
                $user_stmt->store_result();
                
                if ($user_stmt->num_rows == 1) {
                    $user_stmt->bind_result($id, $username, $email, $role, $full_name, $avatar, $is_verified);
                    $user_stmt->fetch();
                    
                    $_SESSION["loggedin"] = true;
                    $_SESSION["id"] = $id;
                    $_SESSION["username"] = $username;
                    $_SESSION["email"] = $email;
                    $_SESSION["role"] = $role;
                    $_SESSION["full_name"] = $full_name;
                    $_SESSION["avatar"] = $avatar;
                    $_SESSION["is_verified"] = $is_verified;
                    
                    // Update last login
                    $update_sql = "UPDATE users SET last_login = NOW() WHERE id = ?";
                    if ($update_stmt = $conn->prepare($update_sql)) {
                        $update_stmt->bind_param("i", $id);
                        $update_stmt->execute();
                        $update_stmt->close();
                    }
                    
                    header("location: dashboard.php");
                    exit();
                }
                $user_stmt->close();
            }
        }
        $stmt->close();
    }
    $conn->close();
}

// Get current page for redirect
$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : 'dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - PeerTutor</title>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --primary-light: #818cf8;
            --primary-soft: #eef2ff;
            --secondary: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --dark: #1f2937;
            --gray: #6b7280;
            --gray-soft: #9ca3af;
            --light: #e5e7eb;
            --light-soft: #f3f4f6;
            --white: #ffffff;
            --bg-light: #f9fafb;
            --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 25px -5px rgba(0,0,0,0.1);
            --radius: 12px;
            --radius-full: 9999px;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 1100px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: var(--white);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            animation: slideUp 0.5s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Left Panel - Branding */
        .brand-panel {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            padding: 60px 40px;
            color: var(--white);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .brand-logo {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 40px;
        }

        .brand-logo span {
            color: rgba(255,255,255,0.9);
            font-weight: 300;
        }

        .brand-content h2 {
            font-size: 2.2rem;
            margin-bottom: 20px;
            line-height: 1.3;
        }

        .brand-content p {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 40px;
            line-height: 1.6;
        }

        .features {
            list-style: none;
        }

        .features li {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
            font-size: 1rem;
        }

        .features li i {
            width: 24px;
            font-size: 1.2rem;
        }

        .testimonial {
            margin-top: 40px;
            padding: 20px;
            background: rgba(255,255,255,0.1);
            border-radius: var(--radius);
            backdrop-filter: blur(10px);
        }

        .testimonial p {
            font-style: italic;
            margin-bottom: 10px;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .testimonial-author img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        /* Right Panel - Login Form */
        .form-panel {
            padding: 60px 40px;
            background: var(--white);
        }

        .form-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .form-header h2 {
            font-size: 2rem;
            color: var(--dark);
            margin-bottom: 10px;
        }

        .form-header p {
            color: var(--gray);
        }

        .form-header p a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        .form-header p a:hover {
            text-decoration: underline;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 25px;
            display: <?php echo !empty($login_err) || isset($_GET['registered']) || isset($_GET['reset']) ? 'flex' : 'none'; ?>;
            align-items: center;
            gap: 10px;
            font-size: 0.95rem;
            animation: slideIn 0.3s ease;
        }

        .alert.error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert.success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert.info {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .alert i {
            font-size: 1.1rem;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Form Groups */
        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 15px;
            color: var(--gray);
            font-size: 1rem;
        }

        .input-group input {
            width: 100%;
            padding: 14px 20px 14px 45px;
            border: 2px solid var(--light);
            border-radius: var(--radius);
            font-size: 1rem;
            transition: all 0.3s;
        }

        .input-group input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-soft);
        }

        .input-group input.error {
            border-color: var(--danger);
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            cursor: pointer;
            color: var(--gray);
            font-size: 1rem;
        }

        .toggle-password:hover {
            color: var(--primary);
        }

        .error-message {
            color: var(--danger);
            font-size: 0.85rem;
            margin-top: 5px;
            display: <?php echo !empty($email_err) || !empty($password_err) ? 'block' : 'none'; ?>;
        }

        /* Form Options */
        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .remember-me input[type="checkbox"] {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        .forgot-password {
            color: var(--primary);
            text-decoration: none;
            font-size: 0.95rem;
        }

        .forgot-password:hover {
            text-decoration: underline;
        }

        /* Buttons */
        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: var(--white);
            border: none;
            border-radius: var(--radius);
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 25px;
        }

        .btn-login:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-login:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .btn-demo {
            width: 100%;
            padding: 12px;
            background: transparent;
            color: var(--primary);
            border: 2px solid var(--primary);
            border-radius: var(--radius);
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 25px;
        }

        .btn-demo:hover {
            background: var(--primary-soft);
        }

        /* Social Login */
        .social-login {
            text-align: center;
            margin-bottom: 25px;
        }

        .social-login p {
            color: var(--gray);
            margin-bottom: 20px;
            position: relative;
        }

        .social-login p::before,
        .social-login p::after {
            content: "";
            position: absolute;
            top: 50%;
            width: 30%;
            height: 1px;
            background: var(--light);
        }

        .social-login p::before {
            left: 0;
        }

        .social-login p::after {
            right: 0;
        }

        .social-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .btn-social {
            width: 50px;
            height: 50px;
            border: 2px solid var(--light);
            background: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 1.2rem;
            color: var(--gray);
        }

        .btn-social:hover {
            border-color: var(--primary);
            color: var(--primary);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        /* Signup Link */
        .signup-link {
            text-align: center;
            color: var(--gray);
        }

        .signup-link a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        .signup-link a:hover {
            text-decoration: underline;
        }

        /* Loading Spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: var(--white);
            animation: spin 1s ease-in-out infinite;
            margin-right: 8px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Demo Credentials */
        .demo-credentials {
            background: var(--light-soft);
            border-radius: var(--radius);
            padding: 15px;
            margin-top: 20px;
            font-size: 0.9rem;
        }

        .demo-credentials h4 {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            color: var(--dark);
        }

        .demo-credentials p {
            margin-bottom: 5px;
            color: var(--gray);
        }

        .demo-credentials code {
            background: var(--white);
            padding: 2px 8px;
            border-radius: var(--radius-full);
            font-size: 0.85rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                grid-template-columns: 1fr;
            }

            .brand-panel {
                display: none;
            }

            .form-panel {
                padding: 40px 30px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Left Brand Panel -->
        <div class="brand-panel">
            <div class="brand-logo">
                Peer<span>Tutor</span>
            </div>
            
            <div class="brand-content">
                <h2>Welcome Back to PeerTutor</h2>
                <p>Connect with top student tutors and excel in your courses</p>
                
                <ul class="features">
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>500+ qualified student tutors</span>
                    </li>
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>50+ subjects available</span>
                    </li>
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>Flexible scheduling</span>
                    </li>
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>Free for basic tutoring</span>
                    </li>
                    <li>
                        <i class="fas fa-check-circle"></i>
                        <span>24/7 support</span>
                    </li>
                </ul>

                <div class="testimonial">
                    <p>"PeerTutor helped me raise my GPA from 2.8 to 3.5. The tutors are amazing!"</p>
                    <div class="testimonial-author">
                        <img src="https://randomuser.me/api/portraits/women/45.jpg" alt="Student">
                        <div>
                            <strong>Sarah Johnson</strong>
                            <div style="font-size: 0.85rem; opacity: 0.8;">Computer Science</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Login Form Panel -->
        <div class="form-panel">
            <div class="form-header">
                <h2>Login to Your Account</h2>
                <p>New here? <a href="register.php">Create an account</a></p>
            </div>

            <!-- Alert Messages -->
            <?php if(!empty($login_err)): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $login_err; ?></span>
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['registered']) && $_GET['registered'] == 1): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i>
                    <span>Registration successful! Please login with your credentials.</span>
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['reset']) && $_GET['reset'] == 1): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i>
                    <span>Password reset successful! Please login with your new password.</span>
                </div>
            <?php endif; ?>

            <?php if(isset($_GET['verified']) && $_GET['verified'] == 1): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i>
                    <span>Email verified successfully! You can now login.</span>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" id="loginForm">
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
                
                <!-- Email Field -->
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <div class="input-group">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" 
                               id="email" 
                               name="email" 
                               placeholder="Enter your email"
                               value="<?php echo htmlspecialchars($email); ?>"
                               class="<?php echo (!empty($email_err)) ? 'error' : ''; ?>"
                               required
                               autofocus>
                    </div>
                    <?php if(!empty($email_err)): ?>
                        <div class="error-message"><?php echo $email_err; ?></div>
                    <?php endif; ?>
                </div>

                <!-- Password Field -->
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-group">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" 
                               id="password" 
                               name="password" 
                               placeholder="Enter your password"
                               class="<?php echo (!empty($password_err)) ? 'error' : ''; ?>"
                               required>
                        <i class="fas fa-eye toggle-password" onclick="togglePassword()"></i>
                    </div>
                    <?php if(!empty($password_err)): ?>
                        <div class="error-message"><?php echo $password_err; ?></div>
                    <?php endif; ?>
                </div>

                <!-- Form Options -->
                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember" id="remember" <?php echo $remember ? 'checked' : ''; ?>>
                        <span>Remember me</span>
                    </label>
                    <a href="forgot-password.php" class="forgot-password">Forgot Password?</a>
                </div>

                <!-- Login Button -->
                <button type="submit" class="btn-login" id="loginButton">
                    <span id="buttonText">Login</span>
                    <span id="buttonSpinner" style="display: none;">
                        <span class="spinner"></span> Logging in...
                    </span>
                </button>

                <!-- Demo Login Button -->
                <button type="button" class="btn-demo" onclick="fillDemoCredentials()">
                    <i class="fas fa-rocket"></i> Try Demo Account
                </button>

                <!-- Social Login -->
                <div class="social-login">
                    <p>or continue with</p>
                    <div class="social-buttons">
                        <button type="button" class="btn-social" onclick="socialLogin('google')">
                            <i class="fab fa-google"></i>
                        </button>
                        <button type="button" class="btn-social" onclick="socialLogin('github')">
                            <i class="fab fa-github"></i>
                        </button>
                        <button type="button" class="btn-social" onclick="socialLogin('facebook')">
                            <i class="fab fa-facebook-f"></i>
                        </button>
                    </div>
                </div>

                <!-- Sign Up Link (Mobile) -->
                <div class="signup-link" style="display: none;">
                    Don't have an account? <a href="register.php">Sign up</a>
                </div>
            </form>

            <!-- Demo Credentials -->
            <div class="demo-credentials">
                <h4><i class="fas fa-info-circle"></i> Demo Credentials</h4>
                <p><strong>Student:</strong> <code>student@demo.com</code> / <code>Student123!</code></p>
                <p><strong>Tutor:</strong> <code>tutor@demo.com</code> / <code>Tutor123!</code></p>
                <p><strong>Admin:</strong> <code>admin@demo.com</code> / <code>Admin123!</code></p>
            </div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.querySelector('.toggle-password');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Set loading state
        function setLoading(isLoading) {
            const loginButton = document.getElementById('loginButton');
            const buttonText = document.getElementById('buttonText');
            const buttonSpinner = document.getElementById('buttonSpinner');
            
            if (isLoading) {
                loginButton.disabled = true;
                buttonText.style.display = 'none';
                buttonSpinner.style.display = 'inline-block';
            } else {
                loginButton.disabled = false;
                buttonText.style.display = 'inline-block';
                buttonSpinner.style.display = 'none';
            }
        }

        // Show alert message
        function showAlert(message, type = 'info') {
            // Remove existing alerts
            const existingAlerts = document.querySelectorAll('.alert');
            existingAlerts.forEach(alert => alert.remove());
            
            // Create new alert
            const alert = document.createElement('div');
            alert.className = `alert ${type}`;
            alert.innerHTML = `
                <i class="fas fa-${type === 'error' ? 'exclamation-circle' : 
                                   type === 'success' ? 'check-circle' : 'info-circle'}"></i>
                <span>${message}</span>
            `;
            
            // Insert at top of form
            const form = document.getElementById('loginForm');
            form.parentNode.insertBefore(alert, form);
        }

        // Fill demo credentials
        function fillDemoCredentials() {
            document.getElementById('email').value = 'student@demo.com';
            document.getElementById('password').value = 'Student123!';
            document.getElementById('remember').checked = true;
            
            // Highlight the fields
            ['email', 'password'].forEach(id => {
                const input = document.getElementById(id);
                input.style.transition = 'background-color 0.3s';
                input.style.backgroundColor = '#d1fae5';
                setTimeout(() => {
                    input.style.backgroundColor = '';
                }, 500);
            });
            
            showAlert('Demo credentials loaded. Click Login to continue.', 'info');
        }

        // Social login handler
        function socialLogin(provider) {
            setLoading(true);
            
            // Simulate social login redirect
            setTimeout(() => {
                showAlert(`Connecting to ${provider}...`, 'info');
                
                // In real implementation, redirect to OAuth provider
                // window.location.href = `auth/${provider}.php`;
            }, 500);
        }

        // Form validation
        function validateForm() {
            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;
            
            if (!email) {
                showAlert('Please enter your email', 'error');
                return false;
            }
            
            if (!isValidEmail(email)) {
                showAlert('Please enter a valid email address', 'error');
                return false;
            }
            
            if (!password) {
                showAlert('Please enter your password', 'error');
                return false;
            }
            
            return true;
        }

        // Email validation
        function isValidEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        }

        // Form submission handler
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            if (!validateForm()) {
                e.preventDefault();
                return false;
            }
            
            setLoading(true);
        });

        // Check for demo parameter
        window.onload = function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('demo') === 'true') {
                fillDemoCredentials();
            }
            
            // Auto-focus email field
            document.getElementById('email').focus();
        };

        // Handle Enter key
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') {
                e.preventDefault();
                document.getElementById('loginForm').submit();
            }
        });

        // Clear error messages on input
        document.getElementById('email').addEventListener('input', function() {
            this.classList.remove('error');
            const errorMsg = this.parentElement.parentElement.querySelector('.error-message');
            if (errorMsg) errorMsg.style.display = 'none';
        });

        document.getElementById('password').addEventListener('input', function() {
            this.classList.remove('error');
            const errorMsg = this.parentElement.parentElement.querySelector('.error-message');
            if (errorMsg) errorMsg.style.display = 'none';
        });
    </script>
</body>
</html>