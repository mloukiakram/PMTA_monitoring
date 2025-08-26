<?php
// logout.php
// Handles user logout.

require_once('auth_session.php'); // This will start the session if not already started.

// 1. Unset all of the session variables.
$_SESSION = array();

// 2. If it's desired to kill the session, also delete the session cookie.
// Note: This will destroy the session, and not just the session data!
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, // Set to a past time
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. Finally, destroy the session.
session_destroy();

// 4. Redirect to login page with a success message.
// We use GET parameters for the message as the session is now destroyed.
$login_url = "login.php?status=success&message=" . urlencode("You have been logged out successfully.");
header("Location: " . $login_url);
exit;
?>
