<?php
// handle_entity_form.php
// Handles adding, editing, and deleting entities.

header('Content-Type: application/json');
require_once('auth_session.php');     // Session management (needed for $_SESSION['user_id'])
require_once('db_connection.php');     // Database connection

$response = ['status' => 'error', 'message' => 'Invalid request.'];

// All actions on this page require a user to be logged in.
if (!is_logged_in()) {
    http_response_code(401);
    $response['message'] = 'Authentication required. Please log in.';
    echo json_encode($response);
    exit;
}

if (!$conn) {
    $response['message'] = 'Database connection error.';
    error_log("handle_entity_form.php: DB connection failed.");
    echo json_encode($response);
    exit;
}

// --- Input Sanitization Helper ---
function sanitize_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// --- Main Action Handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    switch ($action) {
        case 'add_entity':
            if (isset($_POST['entity_name'])) {
                $entity_name = sanitize_input($_POST['entity_name']);
                $user_id = $_SESSION['user_id']; // Get the ID of the logged-in user

                if (empty($entity_name)) {
                    $response['message'] = 'Entity name cannot be empty.';
                } elseif (empty($user_id) || !filter_var($user_id, FILTER_VALIDATE_INT)) {
                    // This should not happen if require_login() is effective
                    $response['message'] = 'User session error. Cannot add entity.';
                    error_log("handle_entity_form.php (add_entity): Missing or invalid user_id from session.");
                } else {
                    // Check if entity name already exists FOR THIS USER or GLOBALLY (depending on requirements)
                    // For now, let's assume entity names must be unique per user.
                    // If entity names must be globally unique, the check needs to be different.
                    // For simplicity, we'll keep the global unique check for now, but ownership is per user.
                    // A better approach might be: unique (user_id, name) combination.
                    // For now, keeping global unique name as per previous logic, but associating with user.

                    $stmt_check = $conn->prepare("SELECT id FROM entities WHERE name = ?");
                    if ($stmt_check) {
                        $stmt_check->bind_param("s", $entity_name);
                        $stmt_check->execute();
                        $stmt_check->store_result();
                        if ($stmt_check->num_rows > 0) {
                            $response['message'] = 'An entity with this name already exists globally. Please choose a different name.';
                        } else {
                            // Insert new entity with user_id
                            $stmt_insert = $conn->prepare("INSERT INTO entities (name, user_id) VALUES (?, ?)");
                            if ($stmt_insert) {
                                $stmt_insert->bind_param("si", $entity_name, $user_id);
                                if ($stmt_insert->execute()) {
                                    $response['status'] = 'success';
                                    $response['message'] = 'Entity "' . htmlspecialchars($entity_name, ENT_QUOTES, 'UTF-8') . '" added successfully!';
                                } else {
                                    $response['message'] = 'Error adding entity: ' . $stmt_insert->error;
                                    error_log('MySQL Error (add_entity - execute): ' . $stmt_insert->error);
                                }
                                $stmt_insert->close();
                            } else {
                                $response['message'] = 'Error preparing insert statement: ' . $conn->error;
                                error_log('MySQL Error (add_entity - prepare insert): ' . $conn->error);
                            }
                        }
                        $stmt_check->close();
                    } else {
                         $response['message'] = 'Error preparing check statement: ' . $conn->error;
                         error_log('MySQL Error (add_entity - prepare check): ' . $conn->error);
                    }
                }
            } else {
                $response['message'] = 'Entity name not provided for adding.';
            }
            break;

        case 'edit_entity':
            // Ensure only admin or owner can edit
            if (isset($_POST['entity_id'], $_POST['entity_name'])) {
                $entity_id_to_edit = filter_var($_POST['entity_id'], FILTER_VALIDATE_INT);
                $new_entity_name = sanitize_input($_POST['entity_name']);
                $current_user_id = $_SESSION['user_id'];

                if ($entity_id_to_edit === false || $entity_id_to_edit <= 0) {
                    $response['message'] = 'Invalid Entity ID.';
                    break;
                }
                if (empty($new_entity_name)) {
                    $response['message'] = 'Entity name cannot be empty.';
                    break;
                }

                // Fetch current owner of the entity
                $stmt_owner = $conn->prepare("SELECT user_id FROM entities WHERE id = ?");
                if (!$stmt_owner) {
                    $response['message'] = 'Error checking entity ownership (prepare).'; break;
                }
                $stmt_owner->bind_param("i", $entity_id_to_edit);
                $stmt_owner->execute();
                $result_owner = $stmt_owner->get_result();
                $entity_details = $result_owner->fetch_assoc();
                $stmt_owner->close();

                if (!$entity_details) {
                    $response['message'] = 'Entity not found.'; break;
                }

                // Check permission: user must be admin or owner of the entity
                if (!has_role('admin') && $entity_details['user_id'] != $current_user_id) {
                    $response['message'] = 'Access Denied: You do not own this entity.';
                    http_response_code(403);
                    break;
                }

                // Check if the new entity name already exists globally (excluding the current entity being edited)
                $stmt_check_name = $conn->prepare("SELECT id FROM entities WHERE name = ? AND id != ?");
                if (!$stmt_check_name) {
                    $response['message'] = 'Error preparing name check: ' . $conn->error; break;
                }
                $stmt_check_name->bind_param("si", $new_entity_name, $entity_id_to_edit);
                $stmt_check_name->execute();
                $stmt_check_name->store_result();

                if ($stmt_check_name->num_rows > 0) {
                    $response['message'] = 'Another entity with this name already exists.';
                    $stmt_check_name->close();
                    break;
                }
                $stmt_check_name->close();
                
                // Update entity name
                $stmt_update = $conn->prepare("UPDATE entities SET name = ? WHERE id = ?");
                if ($stmt_update) {
                    $stmt_update->bind_param("si", $new_entity_name, $entity_id_to_edit);
                    if ($stmt_update->execute()) {
                        if ($stmt_update->affected_rows > 0) {
                            $response['status'] = 'success';
                            $response['message'] = 'Entity "' . htmlspecialchars($new_entity_name, ENT_QUOTES, 'UTF-8') . '" updated successfully!';
                        } else {
                            $response['status'] = 'info'; 
                            $response['message'] = 'No changes detected for entity.';
                        }
                    } else {
                        $response['message'] = 'Error updating entity: ' . $stmt_update->error;
                        error_log('MySQL Error (edit_entity - execute): ' . $stmt_update->error);
                    }
                    $stmt_update->close();
                } else {
                    $response['message'] = 'Error preparing update statement: ' . $conn->error;
                    error_log('MySQL Error (edit_entity - prepare update): ' . $conn->error);
                }
            } else {
                $response['message'] = 'Required data not provided for editing entity.';
            }
            break;

        case 'delete_entity':
            if (isset($_POST['entity_id'])) {
                $entity_id_to_delete = filter_var($_POST['entity_id'], FILTER_VALIDATE_INT);
                $current_user_id = $_SESSION['user_id'];

                if ($entity_id_to_delete === false || $entity_id_to_delete <= 0) {
                    $response['message'] = 'Invalid Entity ID for deletion.';
                    break;
                }

                // Fetch current owner of the entity
                $stmt_owner_del = $conn->prepare("SELECT user_id FROM entities WHERE id = ?");
                if (!$stmt_owner_del) {
                    $response['message'] = 'Error checking entity ownership (prepare delete).'; break;
                }
                $stmt_owner_del->bind_param("i", $entity_id_to_delete);
                $stmt_owner_del->execute();
                $result_owner_del = $stmt_owner_del->get_result();
                $entity_details_del = $result_owner_del->fetch_assoc();
                $stmt_owner_del->close();

                if (!$entity_details_del) {
                    $response['message'] = 'Entity not found for deletion.'; break;
                }

                // Check permission: user must be admin or owner of the entity
                if (!has_role('admin') && $entity_details_del['user_id'] != $current_user_id) {
                    $response['message'] = 'Access Denied: You do not own this entity to delete it.';
                    http_response_code(403);
                    break;
                }
                
                $stmt_delete = $conn->prepare("DELETE FROM entities WHERE id = ?");
                if ($stmt_delete) {
                    $stmt_delete->bind_param("i", $entity_id_to_delete);
                    if ($stmt_delete->execute()) {
                        if ($stmt_delete->affected_rows > 0) {
                            $response['status'] = 'success';
                            $response['message'] = 'Entity and its associated PMTA servers deleted successfully!';
                        } else {
                            $response['message'] = 'Entity not found or already deleted.';
                            $response['status'] = 'info'; 
                        }
                    } else {
                        $response['message'] = 'Error deleting entity: ' . $stmt_delete->error;
                        error_log('MySQL Error (delete_entity - execute): ' . $stmt_delete->error);
                    }
                    $stmt_delete->close();
                } else {
                    $response['message'] = 'Error preparing delete statement: ' . $conn->error;
                    error_log('MySQL Error (delete_entity - prepare delete): ' . $conn->error);
                }
            } else {
                $response['message'] = 'Entity ID not provided for deletion.';
            }
            break;

        default:
            $response['message'] = 'Unknown entity action specified.';
            break;
    }
} else {
    $response['message'] = 'Invalid request method or action not set for entity.';
}

if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}

echo json_encode($response);
exit;
?>
