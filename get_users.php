<?php
// get_users.php
// Fetches a list of users (id, username, role) for display in user management.
// This script should only be accessible to admin users.

header('Content-Type: application/json');
require_once('auth_session.php'); // For session management and role checking
require_once('db_connection.php'); // For database connection

$response = [];

// Ensure user is logged in and is an admin
if (!is_logged_in()) {
    http_response_code(401); // Unauthorized
    $response = ['error' => 'Authentication required. Please log in.'];
    echo json_encode($response);
    exit;
}

if (!has_role('admin')) {
    http_response_code(403); // Forbidden
    $response = ['error' => 'Access denied. You do not have permission to view user data.'];
    echo json_encode($response);
    exit;
}

if (!$conn) {
    http_response_code(500); // Internal Server Error
    $response = ['error' => 'Database connection error.'];
    error_log("get_users.php: Database connection failed.");
    echo json_encode($response);
    exit;
}

// Fetch users - excluding password_hash and email for this view
$sql = "SELECT id, username, role FROM users ORDER BY username ASC";
$stmt = $conn->prepare($sql);

if ($stmt) {
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $users = [];
        while ($row = $result->fetch_assoc()) {
            // Sanitize output for safety
            $row['username'] = htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8');
            $row['role'] = htmlspecialchars($row['role'], ENT_QUOTES, 'UTF-8');
            // ID is an integer, generally safe
            $users[] = $row;
        }
        $response = $users; // The response is the array of user objects
        $stmt->free_result();
    } else {
        http_response_code(500);
        error_log("MySQL Error (get_users.php - execute): " . $stmt->error);
        $response = ['error' => 'Error executing statement: ' . $stmt->error];
    }
    $stmt->close();
} else {
    http_response_code(500);
    error_log("MySQL Error (get_users.php - prepare): " . $conn->error);
    $response = ['error' => 'Error preparing statement: ' . $conn->error];
}

if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}

echo json_encode($response);
exit;
?>
