<?php
// login.php
// Handles user login.

require_once('auth_session.php'); // Includes session_start() and auth functions
require_once('db_connection.php'); // Database connection

$page_title = "Login - PowerMTA Dashboard";
$error_message = '';
$redirect_url = isset($_GET['redirect']) ? htmlspecialchars($_GET['redirect']) : 'index.php';

// If user is already logged in, redirect them to the dashboard or intended page
if (is_logged_in()) {
    header("Location: " . $redirect_url);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty(trim($_POST['username'])) || empty(trim($_POST['password']))) {
        $error_message = "Username and password are required.";
    } else {
        $username = trim($_POST['username']);
        $password = trim($_POST['password']);

        if ($conn) {
            $stmt = $conn->prepare("SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $username);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows === 1) {
                    $user = $result->fetch_assoc();
                    // Verify the password
                    if (password_verify($password, $user['password_hash'])) {
                        // Password is correct, start session and set session variables
                        session_regenerate_id(true); // Regenerate session ID for security

                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['user_role'] = $user['role'];

                        // Redirect to the dashboard or the intended page
                        header("Location: " . $redirect_url);
                        exit;
                    } else {
                        $error_message = "Invalid username or password.";
                    }
                } else {
                    $error_message = "Invalid username or password.";
                }
                $stmt->close();
            } else {
                $error_message = "Login failed. Please try again later. (Error: DB Statement Prepare)";
                error_log("Login error - prepare statement failed: " . $conn->error);
            }
            $conn->close();
        } else {
            $error_message = "Login failed. Please try again later. (Error: DB Connection)";
            error_log("Login error - DB connection failed.");
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="dashboard_style.css">
    <style>
        body {
            background-image: linear-gradient(to bottom right, #cae5ff, #6A97FF); /* Light blue gradient */
        }
        .login-container {
            max-width: 400px;
            margin-top: 8rem; /* More space from top */
        }
    </style>
</head>
<body class="flex items-center justify-center min-h-screen">

    <div class="login-container w-full bg-white p-8 rounded-xl shadow-2xl">
        <div class="text-center mb-8">
            <i class="fas fa-server text-blue-600 text-5xl mb-3"></i>
            <h1 class="text-2xl font-bold text-gray-700">PowerMTA Dashboard Login</h1>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="mb-4 p-3 bg-red-100 border border-red-400 text-red-700 rounded-md text-sm">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php<?php echo isset($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : ''; ?>">
            <div class="mb-5">
                <label for="username" class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                        <i class="fas fa-user text-gray-400"></i>
                    </span>
                    <input type="text" name="username" id="username"
                           class="mt-1 block w-full pl-10 pr-3 py-2.5 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                           placeholder="Enter your username"
                           required
                           value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                </div>
            </div>

            <div class="mb-6">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                 <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                        <i class="fas fa-lock text-gray-400"></i>
                    </span>
                    <input type="password" name="password" id="password"
                           class="mt-1 block w-full pl-10 pr-3 py-2.5 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                           placeholder="Enter your password"
                           required>
                </div>
            </div>

            <div class="mb-6">
                <button type="submit"
                        class="w-full flex justify-center py-2.5 px-4 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition duration-150 ease-in-out">
                    Sign In
                </button>
            </div>
        </form>
        <!--
        <div class="text-center text-sm">
            <a href="forgot_password.php" class="font-medium text-blue-600 hover:text-blue-500">Forgot your password?</a>
        </div>
        -->
    </div>

</body>
</html>
