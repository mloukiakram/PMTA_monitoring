<?php
// auth_session.php
// Handles session starting and provides basic authentication functions.

if (session_status() == PHP_SESSION_NONE) {
    
    $current_cookie_params = session_get_cookie_params();
    
    // Ensure all parameters are explicitly scalar and provide safe defaults
    $lifetime = isset($current_cookie_params['lifetime']) ? (int)$current_cookie_params['lifetime'] : 0;
    $path = isset($current_cookie_params['path']) && is_string($current_cookie_params['path']) ? $current_cookie_params['path'] : '/';
    $domain = isset($current_cookie_params['domain']) && is_string($current_cookie_params['domain']) ? $current_cookie_params['domain'] : ''; 
    $secure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'); 
    $httponly = true;
    $samesite = 'Lax'; // We'll try to set this via ini_set

    // Attempt to set SameSite attribute via ini_set (works for PHP 7.3+)
    // This should be done before session_start()
    if (PHP_VERSION_ID >= 70300) {
        ini_set('session.cookie_samesite', $samesite);
    }

    // Log the parameters just before setting them (optional, for debugging)
    // error_log("Session cookie params to be set (positional): " . 
    //           "lifetime=" . var_export($lifetime, true) . ", " .
    //           "path=" . var_export($path, true) . ", " .
    //           "domain=" . var_export($domain, true) . ", " .
    //           "secure=" . var_export($secure, true) . ", " .
    //           "httponly=" . var_export($httponly, true)
    // );

    // Call session_set_cookie_params with positional arguments
    // bool session_set_cookie_params ( int $lifetime [, string $path [, string $domain [, bool $secure = FALSE [, bool $httponly = FALSE ]]]] )
    // Note: The 'samesite' option is not available as a direct parameter in this older syntax.
    // We've attempted to set it via ini_set above for PHP 7.3+.
    if (!session_set_cookie_params($lifetime, $path, $domain, $secure, $httponly)) {
        error_log("auth_session.php: session_set_cookie_params() call returned false.");
    }
    
    session_start(); // This was previously line 40, now line 37 or similar depending on comments
}

/**
 * Checks if a user is currently logged in.
 * @return bool True if logged in, false otherwise.
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

/**
 * Checks if the logged-in user has a specific role.
 * @param string $role The role to check for (e.g., 'admin', 'viewer').
 * @return bool True if the user has the specified role, false otherwise.
 */
function has_role($role) {
    return is_logged_in() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Redirects to the login page if the user is not logged in.
 * Call this at the top of protected pages.
 * @param string $redirect_to The URL to redirect to after successful login (optional).
 */
function require_login($redirect_to = null) {
    if (!is_logged_in()) {
        $login_url = "login.php";
        if ($redirect_to) {
            $login_url .= "?redirect=" . urlencode($redirect_to);
        }
        header("Location: " . $login_url);
        exit;
    }
}

/**
 * Redirects if the user does not have the required role.
 * @param string $role The required role.
 */
function require_role($role) {
    if (!has_role($role)) {
        $_SESSION['status_message'] = "Access Denied: You do not have permission to view this page.";
        $_SESSION['status_type'] = "error";
        header("Location: index.php"); 
        exit;
    }
}

?>