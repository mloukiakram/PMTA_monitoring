<?php
// handle_pmta_server_form.php
// Handles adding, editing, and deleting individual PMTA server entries for an entity.

header('Content-Type: application/json');
require_once('db_connection.php');

$response = ['status' => 'error', 'message' => 'Invalid request.'];

if (!$conn) {
    $response['message'] = 'Database connection error.';
    error_log("handle_pmta_server_form.php: DB connection failed at start."); // Log DB connection failure
    echo json_encode($response);
    exit;
}

// --- Input Sanitization & Validation Helpers ---
function sanitize_string($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

function validate_ip($ip) {
    return filter_var($ip, FILTER_VALIDATE_IP);
}

function validate_port($port) {
    $port_int = filter_var($port, FILTER_VALIDATE_INT);
    if ($port_int !== false && $port_int >= 1 && $port_int <= 65535) {
        return $port_int;
    }
    return false;
}

function validate_entity_id($id) {
    return filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
}
function validate_pmta_server_id($id) {
     return filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
}


// --- Function to get PMTA count for an entity ---
function get_pmta_count($conn, $entity_id) {
    if (!$conn || !($conn instanceof mysqli)) { // Ensure $conn is valid
        error_log("get_pmta_count: Invalid DB connection.");
        return 0;
    }
    $stmt_count = $conn->prepare("SELECT COUNT(id) AS count FROM pmta_servers WHERE entity_id = ?");
    if ($stmt_count) {
        $stmt_count->bind_param("i", $entity_id);
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        $count_row = $result_count->fetch_assoc();
        $stmt_count->close();
        return $count_row ? (int)$count_row['count'] : 0;
    } else {
        error_log("get_pmta_count: Failed to prepare statement - " . $conn->error);
    }
    return 0; // Fallback
}


// --- Main Action Handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action']); 

    // Log received action and POST data for debugging any action
    // error_log("handle_pmta_server_form.php: Action='{$action}', POST Data: " . print_r($_POST, true));


    $entity_id = isset($_POST['entity_id']) ? validate_entity_id($_POST['entity_id']) : false;

    if ($entity_id === false && ($action === 'add_pmta_server' || $action === 'edit_pmta_server' || $action === 'add_bulk_pmta_servers' || $action === 'delete_bulk_pmta_servers')) {
        $response['message'] = 'Invalid or missing Entity ID for the specified action.';
        error_log("handle_pmta_server_form.php: Missing or invalid entity_id for action '{$action}'. POST: " . print_r($_POST, true));
        echo json_encode($response);
        exit;
    }


    switch ($action) {
        case 'add_pmta_server':
            if (isset($_POST['ip_address'], $_POST['port'])) {
                $pmta_name = isset($_POST['pmta_name']) ? sanitize_string($_POST['pmta_name']) : null;
                if (empty($pmta_name)) $pmta_name = null; 

                $ip_address = sanitize_string($_POST['ip_address']);
                $port = validate_port($_POST['port']);

                if (!validate_ip($ip_address)) {
                    $response['message'] = 'Invalid IP Address format.';
                } elseif ($port === false) {
                    $response['message'] = 'Invalid Port number (must be 1-65535).';
                } else {
                    $stmt_check_dup = $conn->prepare("SELECT id FROM pmta_servers WHERE entity_id = ? AND ip_address = ? AND port = ?");
                    if ($stmt_check_dup) {
                        $stmt_check_dup->bind_param("isi", $entity_id, $ip_address, $port);
                        $stmt_check_dup->execute();
                        $stmt_check_dup->store_result();
                        if ($stmt_check_dup->num_rows > 0) {
                            $response['message'] = 'This IP address and port combination already exists for this entity.';
                        } else {
                            $stmt_insert = $conn->prepare("INSERT INTO pmta_servers (entity_id, pmta_name, ip_address, port) VALUES (?, ?, ?, ?)");
                            if ($stmt_insert) {
                                $stmt_insert->bind_param("issi", $entity_id, $pmta_name, $ip_address, $port);
                                if ($stmt_insert->execute()) {
                                    $response['status'] = 'success';
                                    $response['message'] = 'PMTA server added successfully!';
                                    $response['newPmtaCount'] = get_pmta_count($conn, $entity_id);
                                } else {
                                    $response['message'] = 'Error adding PMTA server: ' . $stmt_insert->error;
                                    error_log('MySQL Error (add_pmta_server - execute): ' . $stmt_insert->error);
                                }
                                $stmt_insert->close();
                            } else {
                                $response['message'] = 'Error preparing insert statement: ' . $conn->error;
                                error_log('MySQL Error (add_pmta_server - prepare): ' . $conn->error);
                            }
                        }
                        $stmt_check_dup->close();
                    } else {
                        $response['message'] = 'Error preparing duplicate check: ' . $conn->error;
                        error_log('MySQL Error (add_pmta_server - prepare duplicate check): ' . $conn->error);
                    }
                }
            } else {
                $response['message'] = 'Required IP address or port not provided.';
            }
            break;

        case 'add_bulk_pmta_servers':
            if (isset($_POST['bulk_pmta_entries'])) {
                $bulk_entries_raw = $_POST['bulk_pmta_entries'];
                $lines = explode("\n", $bulk_entries_raw);
                
                $added_count = 0;
                $failed_count = 0;
                $error_messages = [];

                if (empty(trim($bulk_entries_raw))) {
                    $response['message'] = 'No entries provided for bulk add.';
                    break;
                }

                foreach ($lines as $index => $line) {
                    $line = trim($line);
                    if (empty($line)) continue; 

                    $parts = preg_split('/\s+/', $line);
                    $num_parts = count($parts);

                    $pmta_name_parsed = null;
                    $ip_address_parsed = null;
                    $port_parsed = null; 

                    if ($num_parts == 1) {
                        if (validate_ip($parts[0])) {
                            $ip_address_parsed = $parts[0];
                            $port_parsed = 8066; 
                        }
                    } elseif ($num_parts >= 2) {
                        $last_part = $parts[$num_parts - 1];
                        $second_last_part = $parts[$num_parts - 2];

                        if (validate_ip($second_last_part) && ($port_val = validate_port($last_part)) !== false) {
                            $ip_address_parsed = $second_last_part;
                            $port_parsed = $port_val;
                            if ($num_parts > 2) {
                                $pmta_name_parsed = sanitize_string(implode(' ', array_slice($parts, 0, $num_parts - 2)));
                                if(empty($pmta_name_parsed)) $pmta_name_parsed = null;
                            }
                        }
                        elseif (validate_ip($last_part)) {
                            $ip_address_parsed = $last_part;
                            $port_parsed = 8066; 
                            if ($num_parts > 1) { 
                                $pmta_name_parsed = sanitize_string(implode(' ', array_slice($parts, 0, $num_parts - 1)));
                                if(empty($pmta_name_parsed)) $pmta_name_parsed = null;
                            }
                        }
                    }

                    if ($ip_address_parsed === null || $port_parsed === false) { 
                        $failed_count++;
                        $error_messages[] = "Line " . ($index + 1) . ": Invalid format or data ('" . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . "'). Expected: [Optional Name] IP_Address [Port (defaults to 8066 if omitted)]";
                        continue;
                    }

                    $stmt_check_dup = $conn->prepare("SELECT id FROM pmta_servers WHERE entity_id = ? AND ip_address = ? AND port = ?");
                    if ($stmt_check_dup) {
                        $stmt_check_dup->bind_param("isi", $entity_id, $ip_address_parsed, $port_parsed);
                        $stmt_check_dup->execute();
                        $stmt_check_dup->store_result();
                        if ($stmt_check_dup->num_rows > 0) {
                            $failed_count++;
                            $error_messages[] = "Line " . ($index + 1) . ": IP " . htmlspecialchars($ip_address_parsed, ENT_QUOTES, 'UTF-8') . " Port " . $port_parsed . " already exists for this entity.";
                            $stmt_check_dup->close();
                            continue;
                        }
                        $stmt_check_dup->close();
                    } else {
                        $failed_count++;
                        $error_messages[] = "Line " . ($index + 1) . ": DB error checking duplicate for " . htmlspecialchars($ip_address_parsed, ENT_QUOTES, 'UTF-8');
                        error_log('MySQL Error (add_bulk_pmta_servers - prepare duplicate check): ' . $conn->error);
                        continue;
                    }
                    
                    $stmt_insert = $conn->prepare("INSERT INTO pmta_servers (entity_id, pmta_name, ip_address, port) VALUES (?, ?, ?, ?)");
                    if ($stmt_insert) {
                        $stmt_insert->bind_param("issi", $entity_id, $pmta_name_parsed, $ip_address_parsed, $port_parsed);
                        if ($stmt_insert->execute()) {
                            $added_count++;
                        } else {
                            $failed_count++;
                            $error_messages[] = "Line " . ($index + 1) . ": Error adding " . htmlspecialchars($ip_address_parsed, ENT_QUOTES, 'UTF-8') . " - " . $stmt_insert->error;
                            error_log('MySQL Error (add_bulk_pmta_servers - execute insert): ' . $stmt_insert->error);
                        }
                        $stmt_insert->close();
                    } else {
                        $failed_count++;
                        $error_messages[] = "Line " . ($index + 1) . ": DB error preparing to add " . htmlspecialchars($ip_address_parsed, ENT_QUOTES, 'UTF-8');
                        error_log('MySQL Error (add_bulk_pmta_servers - prepare insert): ' . $conn->error);
                    }
                }

                $response['status'] = ($added_count > 0 && $failed_count === 0) ? 'success' : (($added_count > 0) ? 'partial_success' : 'error');
                $message = [];
                if ($added_count > 0) $message[] = "$added_count PMTA server(s) added successfully.";
                if ($failed_count > 0) $message[] = "$failed_count entry/entries failed.";
                if (empty($message) && $failed_count > 0) { 
                     $response['status'] = 'error'; 
                } elseif (empty($message)) { 
                    $message[] = "No valid entries processed.";
                }
                
                $response['message'] = implode(' ', $message);
                if (!empty($error_messages)) {
                    $response['details'] = $error_messages; 
                }
                $response['newPmtaCount'] = get_pmta_count($conn, $entity_id);

            } else {
                $response['message'] = 'No bulk entries provided.';
            }
            break;


        case 'edit_pmta_server':
            if (isset($_POST['pmta_server_id'], $_POST['ip_address'], $_POST['port'])) {
                $pmta_server_id = validate_pmta_server_id($_POST['pmta_server_id']);
                $pmta_name = isset($_POST['pmta_name']) ? sanitize_string($_POST['pmta_name']) : null;
                 if (empty($pmta_name)) $pmta_name = null;

                $ip_address = sanitize_string($_POST['ip_address']);
                $port = validate_port($_POST['port']);

                if ($pmta_server_id === false) {
                    $response['message'] = 'Invalid PMTA Server ID.';
                } elseif (!validate_ip($ip_address)) {
                    $response['message'] = 'Invalid IP Address format.';
                } elseif ($port === false) {
                    $response['message'] = 'Invalid Port number (must be 1-65535).';
                } else {
                    $stmt_check_dup = $conn->prepare("SELECT id FROM pmta_servers WHERE entity_id = ? AND ip_address = ? AND port = ? AND id != ?");
                    if ($stmt_check_dup) {
                        $stmt_check_dup->bind_param("isii", $entity_id, $ip_address, $port, $pmta_server_id);
                        $stmt_check_dup->execute();
                        $stmt_check_dup->store_result();
                        if ($stmt_check_dup->num_rows > 0) {
                            $response['message'] = 'Another PMTA server with this IP and port combination already exists for this entity.';
                        } else {
                            $stmt_update = $conn->prepare("UPDATE pmta_servers SET pmta_name = ?, ip_address = ?, port = ? WHERE id = ? AND entity_id = ?");
                            if ($stmt_update) {
                                $stmt_update->bind_param("ssiii", $pmta_name, $ip_address, $port, $pmta_server_id, $entity_id);
                                if ($stmt_update->execute()) {
                                    if ($stmt_update->affected_rows > 0) {
                                        $response['status'] = 'success';
                                        $response['message'] = 'PMTA server updated successfully!';
                                    } else {
                                        $response['status'] = 'info';
                                        $response['message'] = 'No changes detected or PMTA server not found for this entity.';
                                    }
                                } else {
                                    $response['message'] = 'Error updating PMTA server: ' . $stmt_update->error;
                                    error_log('MySQL Error (edit_pmta_server - execute): ' . $stmt_update->error);
                                }
                                $stmt_update->close();
                            } else {
                                $response['message'] = 'Error preparing update statement: ' . $conn->error;
                                error_log('MySQL Error (edit_pmta_server - prepare): ' . $conn->error);
                            }
                        }
                        $stmt_check_dup->close();
                    } else {
                         $response['message'] = 'Error preparing duplicate check for edit: ' . $conn->error;
                         error_log('MySQL Error (edit_pmta_server - prepare duplicate check): ' . $conn->error);
                    }
                }
            } else {
                $response['message'] = 'Required data not provided for editing PMTA server.';
            }
            break;

        case 'delete_pmta_server':
            if (isset($_POST['pmta_server_id'])) {
                $pmta_server_id = validate_pmta_server_id($_POST['pmta_server_id']);
                
                if ($entity_id === false && isset($_POST['entity_id'])) { 
                     $response['message'] = 'Entity ID invalid for count update during delete.';
                     error_log("handle_pmta_server_form.php: Invalid entity_id for delete_pmta_server count. POST: " . print_r($_POST, true));
                     echo json_encode($response);
                     exit;
                }


                if ($pmta_server_id === false) {
                    $response['message'] = 'Invalid PMTA Server ID for deletion.';
                } else {
                    $stmt_delete = $conn->prepare("DELETE FROM pmta_servers WHERE id = ?");
                    if ($stmt_delete) {
                        $stmt_delete->bind_param("i", $pmta_server_id);
                        if ($stmt_delete->execute()) {
                            if ($stmt_delete->affected_rows > 0) {
                                $response['status'] = 'success';
                                $response['message'] = 'PMTA server deleted successfully!';
                                if ($entity_id) { 
                                    $response['newPmtaCount'] = get_pmta_count($conn, $entity_id);
                                }
                            } else {
                                $response['message'] = 'PMTA server not found or already deleted.';
                                $response['status'] = 'info';
                                if ($entity_id) {
                                     $response['newPmtaCount'] = get_pmta_count($conn, $entity_id); 
                                }
                            }
                        } else {
                            $response['message'] = 'Error deleting PMTA server: ' . $stmt_delete->error;
                            error_log('MySQL Error (delete_pmta_server - execute): ' . $stmt_delete->error);
                        }
                        $stmt_delete->close();
                    } else {
                        $response['message'] = 'Error preparing delete statement: ' . $conn->error;
                        error_log('MySQL Error (delete_pmta_server - prepare): ' . $conn->error);
                    }
                }
            } else {
                $response['message'] = 'PMTA Server ID not provided for deletion.';
            }
            break;

        case 'delete_bulk_pmta_servers':
            // error_log("handle_pmta_server_form.php: Entered 'delete_bulk_pmta_servers' case. POST Data: " . print_r($_POST, true)); 

            if (isset($_POST['pmta_server_ids']) && is_array($_POST['pmta_server_ids'])) {
                $pmta_ids_raw = $_POST['pmta_server_ids'];
                $pmta_ids_to_delete = [];
                foreach ($pmta_ids_raw as $id_raw) {
                    $validated_id = validate_pmta_server_id($id_raw);
                    if ($validated_id !== false) {
                        $pmta_ids_to_delete[] = $validated_id;
                    } else {
                        // error_log("handle_pmta_server_form.php: Invalid PMTA ID in bulk delete array: " . $id_raw); 
                    }
                }

                // error_log("handle_pmta_server_form.php: Validated PMTA IDs for deletion: " . print_r($pmta_ids_to_delete, true)); 

                if (empty($pmta_ids_to_delete)) {
                    $response['message'] = 'No valid PMTA Server IDs provided for bulk deletion.';
                    // error_log("handle_pmta_server_form.php: No valid PMTA IDs after validation for bulk delete."); 
                } else {
                    $placeholders = implode(',', array_fill(0, count($pmta_ids_to_delete), '?'));
                    $types = str_repeat('i', count($pmta_ids_to_delete));
                    
                    $sql = "DELETE FROM pmta_servers WHERE id IN ($placeholders) AND entity_id = ?";
                    $types .= "i"; 
                    
                    $params_for_bind_values = $pmta_ids_to_delete;
                    $params_for_bind_values[] = $entity_id; 

                    // error_log("handle_pmta_server_form.php: Bulk Delete SQL: $sql"); 
                    // error_log("handle_pmta_server_form.php: Bulk Delete Types: $types"); 
                    // error_log("handle_pmta_server_form.php: Bulk Delete Params Values: " . print_r($params_for_bind_values, true)); 

                    $stmt_bulk_delete = $conn->prepare($sql);
                    if ($stmt_bulk_delete) {
                        // Create an array of references for bind_param
                        $bind_params_with_references = [];
                        $bind_params_with_references[] = &$types; // First element is the types string (passed by value, but that's okay for the first arg)
                        
                        // Create references for each ID and the entity_id
                        // Need to assign to temporary variables first if they are not already variables
                        // In this case, $params_for_bind_values elements are already values.
                        // We need to ensure that the variables passed to bind_param are actual variables that can be referenced.
                        
                        // Create references for each parameter
                        // $params_for_bind_values already holds the values. We need an array of references to these values.
                        // However, directly creating references to array elements for call_user_func_array can be tricky.
                        // A more straightforward way for mysqli with variable number of params is often to use execute with an array (PHP 8.1+)
                        // or build the query carefully if not using PHP 8.1+ and not wanting to use call_user_func_array with references.
                        // For call_user_func_array, the elements themselves in the array passed must be references.

                        // Let's use a loop to build the referenced parameters array
                        // This is a common workaround for call_user_func_array with bind_param
                        $referenced_params = [];
                        foreach($params_for_bind_values as $key => $value) {
                            $referenced_params[$key] = &$params_for_bind_values[$key];
                        }
                        
                        if (!call_user_func_array([$stmt_bulk_delete, 'bind_param'], array_merge([$types], $referenced_params))) {
                             error_log('MySQL Error (delete_bulk_pmta_servers - bind_param): ' . $stmt_bulk_delete->error);
                             $response['message'] = 'Error binding parameters for bulk delete: ' . $stmt_bulk_delete->error; // Include actual error
                        } else {
                            if ($stmt_bulk_delete->execute()) {
                                $affected_rows = $stmt_bulk_delete->affected_rows;
                                if ($affected_rows > 0) {
                                    $response['status'] = 'success';
                                    $response['message'] = "$affected_rows PMTA server(s) deleted successfully!";
                                } else {
                                    $response['status'] = 'info';
                                    $response['message'] = 'No PMTA servers were deleted (they may have already been removed or IDs were invalid for this entity).';
                                }
                                if ($entity_id) { 
                                    $response['newPmtaCount'] = get_pmta_count($conn, $entity_id);
                                }
                            } else {
                                $response['message'] = 'Error executing bulk delete: ' . $stmt_bulk_delete->error;
                                error_log('MySQL Error (delete_bulk_pmta_servers - execute): ' . $stmt_bulk_delete->error);
                            }
                        }
                        $stmt_bulk_delete->close();
                    } else {
                        $response['message'] = 'Error preparing bulk delete statement: ' . $conn->error;
                        error_log('MySQL Error (delete_bulk_pmta_servers - prepare): ' . $conn->error);
                    }
                }
            } else {
                $response['message'] = 'PMTA Server IDs not provided or not in correct format for bulk deletion.';
                error_log("handle_pmta_server_form.php: 'pmta_server_ids' not set or not an array for bulk delete. POST: " . print_r($_POST, true)); 
            }
            break;


        default:
            $response['message'] = 'Unknown action specified for PMTA server.';
            error_log("handle_pmta_server_form.php: Unknown action '{$action}'. POST: " . print_r($_POST, true)); 
            break;
    }
} else {
    $response['message'] = 'Invalid request method or action not set for PMTA server.';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error_log("handle_pmta_server_form.php: Invalid request method - " . $_SERVER['REQUEST_METHOD']);
    } else {
        error_log("handle_pmta_server_form.php: Action not set in POST. POST Data: " . print_r($_POST, true));
    }
}

if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}

echo json_encode($response);
exit;
?>
