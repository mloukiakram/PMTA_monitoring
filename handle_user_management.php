<?php
// handle_user_management.php
// Handles adding, editing, and deleting users by an admin.

header('Content-Type: application/json');
require_once('auth_session.php'); // For session management and role checking
require_once('db_connection.php'); // For database connection

$response = ['status' => 'error', 'message' => 'Invalid request.'];

// Ensure user is logged in and is an admin for all actions on this page
if (!is_logged_in()) {
    http_response_code(401); // Unauthorized
    $response['message'] = 'Authentication required. Please log in.';
    echo json_encode($response);
    exit;
}

if (!has_role('admin')) {
    http_response_code(403); // Forbidden
    $response['message'] = 'Access denied. You do not have permission to manage users.';
    echo json_encode($response);
    exit;
}

if (!$conn) {
    http_response_code(500); // Internal Server Error
    $response['message'] = 'Database connection error.';
    error_log("handle_user_management.php: Database connection failed.");
    echo json_encode($response);
    exit;
}

// --- Input Sanitization Helper ---
function sanitize_username($data) {
    $data = trim($data);
    if (preg_match('/^[a-zA-Z0-9_]{3,50}$/', $data)) {
        return $data;
    }
    return false;
}

// --- Function to count admin users ---
function count_admin_users($conn) {
    $stmt = $conn->prepare("SELECT COUNT(*) as admin_count FROM users WHERE role = 'admin'");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return (int)$row['admin_count'];
    }
    return 0; // Fallback in case of error
}


// --- Main Action Handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action']);

    switch ($action) {
        case 'add_user':
            if (isset($_POST['new_username'], $_POST['new_password'], $_POST['new_role'])) {
                
                $username = sanitize_username($_POST['new_username']);
                $password = $_POST['new_password']; 
                $role = $_POST['new_role'];
                // Email field removed

                // Validate Username
                if ($username === false) {
                    $response['message'] = 'Username is invalid. Must be 3-50 alphanumeric characters or underscores.';
                    break;
                }

                // Validate Password
                if (strlen($password) < 6) { 
                    $response['message'] = 'Password must be at least 6 characters long.';
                    break;
                }

                // Validate Role
                if ($role !== 'admin' && $role !== 'viewer') {
                    $response['message'] = 'Invalid role selected.';
                    break;
                }
                
                // Email validation removed

                // Check if username already exists
                $stmt_check_user = $conn->prepare("SELECT id FROM users WHERE username = ?");
                if (!$stmt_check_user) {
                    $response['message'] = 'Error preparing username check: ' . $conn->error;
                    error_log('MySQL Error (add_user - prepare username check): ' . $conn->error);
                    break;
                }
                $stmt_check_user->bind_param("s", $username);
                $stmt_check_user->execute();
                $stmt_check_user->store_result();

                if ($stmt_check_user->num_rows > 0) {
                    $response['message'] = 'Username already exists. Please choose a different one.';
                    $stmt_check_user->close();
                    break;
                }
                $stmt_check_user->close();

                // Email uniqueness check removed

                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                if ($password_hash === false) {
                    $response['message'] = 'Error hashing password.';
                    error_log('Password hashing failed for user: ' . $username);
                    break;
                }

                // Updated INSERT query to exclude email
                $stmt_insert = $conn->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)");
                if ($stmt_insert) {
                    // Updated bind_param to exclude email
                    $stmt_insert->bind_param("sss", $username, $password_hash, $role);
                    if ($stmt_insert->execute()) {
                        $response['status'] = 'success';
                        $response['message'] = 'User "' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '" added successfully!';
                    } else {
                        $response['message'] = 'Error adding user: ' . $stmt_insert->error;
                        error_log('MySQL Error (add_user - execute insert): ' . $stmt_insert->error);
                    }
                    $stmt_insert->close();
                } else {
                    $response['message'] = 'Error preparing insert statement: ' . $conn->error;
                    error_log('MySQL Error (add_user - prepare insert): ' . $conn->error);
                }
            } else {
                $response['message'] = 'Required user data not provided (username, password, role).';
            }
            break;

        case 'edit_user':
            if (isset($_POST['user_id'], $_POST['edit_username'], $_POST['edit_role'])) {
                $user_id_to_edit = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);
                $new_username = sanitize_username($_POST['edit_username']);
                // $new_email removed
                $new_role = $_POST['edit_role'];
                $new_password = isset($_POST['edit_password']) && !empty($_POST['edit_password']) ? $_POST['edit_password'] : null;

                if ($user_id_to_edit === false || $user_id_to_edit <= 0) {
                    $response['message'] = 'Invalid User ID.'; break;
                }
                if ($new_username === false) {
                    $response['message'] = 'New username is invalid.'; break;
                }
                if ($new_role !== 'admin' && $new_role !== 'viewer') {
                    $response['message'] = 'Invalid role selected.'; break;
                }
                // $new_email validation removed
                if ($new_password !== null && strlen($new_password) < 6) {
                    $response['message'] = 'New password must be at least 6 characters long.'; break;
                }

                // Security: Prevent admin from changing their own role to viewer if they are the last admin
                if ($user_id_to_edit == $_SESSION['user_id'] && $new_role === 'viewer') {
                    $admin_count = count_admin_users($conn);
                    if ($admin_count <= 1) {
                        $response['message'] = 'Cannot change your role. You are the only administrator.';
                        break;
                    }
                }

                // Check username uniqueness if changed
                $stmt_check_username = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                if (!$stmt_check_username) { $response['message'] = 'DB error (username check).'; break;}
                $stmt_check_username->bind_param("si", $new_username, $user_id_to_edit);
                $stmt_check_username->execute();
                $stmt_check_username->store_result();
                if ($stmt_check_username->num_rows > 0) {
                    $response['message'] = 'This username is already taken by another user.';
                    $stmt_check_username->close();
                    break;
                }
                $stmt_check_username->close();

                // Email uniqueness check removed

                // Prepare update query
                $sql_update_parts = [];
                $types = "";
                $params = [];

                $sql_update_parts[] = "username = ?"; $types .= "s"; $params[] = &$new_username;
                // email update part removed
                $sql_update_parts[] = "role = ?";     $types .= "s"; $params[] = &$new_role;

                if ($new_password !== null) {
                    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                    if ($new_password_hash === false) {
                        $response['message'] = 'Error hashing new password.'; break;
                    }
                    $sql_update_parts[] = "password_hash = ?"; $types .= "s"; $params[] = &$new_password_hash;
                }
                
                $types .= "i"; // For user_id in WHERE clause
                $params[] = &$user_id_to_edit;

                $sql_update = "UPDATE users SET " . implode(", ", $sql_update_parts) . " WHERE id = ?";
                $stmt_update = $conn->prepare($sql_update);

                if ($stmt_update) {
                    if (!call_user_func_array([$stmt_update, 'bind_param'], array_merge([$types], $params))) {
                         $response['message'] = 'Error binding parameters for update: ' . $stmt_update->error;
                         error_log('MySQL Error (edit_user - bind_param): ' . $stmt_update->error);
                    } else {
                        if ($stmt_update->execute()) {
                            if ($stmt_update->affected_rows > 0) {
                                $response['status'] = 'success';
                                $response['message'] = 'User "' . htmlspecialchars($new_username, ENT_QUOTES, 'UTF-8') . '" updated successfully!';
                            } else {
                                // If password was the only thing changed, and it was the same, affected_rows might be 0
                                // Or if all fields submitted were identical to existing values.
                                $response['status'] = 'info'; 
                                $response['message'] = 'No changes detected or user not found.';
                            }
                        } else {
                            $response['message'] = 'Error updating user: ' . $stmt_update->error;
                            error_log('MySQL Error (edit_user - execute update): ' . $stmt_update->error);
                        }
                    }
                    $stmt_update->close();
                } else {
                    $response['message'] = 'Error preparing update statement: ' . $conn->error;
                    error_log('MySQL Error (edit_user - prepare update): ' . $conn->error);
                }

            } else {
                $response['message'] = 'Required data not provided for editing user.';
            }
            break;

        case 'delete_user':
            if (isset($_POST['user_id'])) {
                $user_id_to_delete = filter_var($_POST['user_id'], FILTER_VALIDATE_INT);

                if ($user_id_to_delete === false || $user_id_to_delete <= 0) {
                    $response['message'] = 'Invalid User ID for deletion.';
                    break;
                }

                if ($user_id_to_delete == $_SESSION['user_id']) {
                    $response['message'] = 'You cannot delete your own account.';
                    break;
                }

                $stmt_get_role = $conn->prepare("SELECT role FROM users WHERE id = ?");
                if (!$stmt_get_role) { $response['message'] = 'DB error (get role).'; break; }
                $stmt_get_role->bind_param("i", $user_id_to_delete);
                $stmt_get_role->execute();
                $result_role = $stmt_get_role->get_result();
                if ($result_role->num_rows === 0) {
                    $response['message'] = 'User not found for deletion.';
                    $stmt_get_role->close();
                    break;
                }
                $user_to_delete = $result_role->fetch_assoc();
                $stmt_get_role->close();

                if ($user_to_delete['role'] === 'admin') {
                    $admin_count = count_admin_users($conn);
                    if ($admin_count <= 1) {
                        $response['message'] = 'Cannot delete this user. This is the only administrator account.';
                        break;
                    }
                }
                
                $stmt_delete = $conn->prepare("DELETE FROM users WHERE id = ?");
                if ($stmt_delete) {
                    $stmt_delete->bind_param("i", $user_id_to_delete);
                    if ($stmt_delete->execute()) {
                        if ($stmt_delete->affected_rows > 0) {
                            $response['status'] = 'success';
                            $response['message'] = 'User deleted successfully!';
                        } else {
                            $response['message'] = 'User not found or already deleted.';
                            $response['status'] = 'info';
                        }
                    } else {
                        $response['message'] = 'Error deleting user: ' . $stmt_delete->error;
                        error_log('MySQL Error (delete_user - execute): ' . $stmt_delete->error);
                    }
                    $stmt_delete->close();
                } else {
                    $response['message'] = 'Error preparing delete statement: ' . $conn->error;
                    error_log('MySQL Error (delete_user - prepare delete): ' . $conn->error);
                }
            } else {
                $response['message'] = 'User ID not provided for deletion.';
            }
            break;

        default:
            $response['message'] = 'Unknown user management action specified.';
            break;
    }
} else {
    $response['message'] = 'Invalid request method or action not set for user management.';
}

if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}

echo json_encode($response);
exit;
?>
