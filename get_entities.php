<?php
// get_entities.php
require_once('auth_session.php');
require_login(); // Ensure user is logged in
require_once('db_connection.php');

$entities_data = [];
$fetch_error = ''; // In case you want to return errors

// Your existing PHP logic from index.php to fetch entities
// This logic should populate the $entities_data array with items like:
// [
//   { "entity_id": 1, "entity_name": "Client A", "entity_owner_id": 1, "pmta_count": 5, "owner_username": "admin" },
//   { "entity_id": 2, "entity_name": "Campaign X", "entity_owner_id": 2, "pmta_count": 3, "owner_username": "user2" }
//   // ... etc.
// ]
// Make sure to handle admin vs non-admin views correctly if needed.

// --- Start of example fetching logic (adapt from your index.php) ---
if ($conn) {
    $sql_fetch_entities = "";
    $params_values = []; 
    $types = "";

    if (has_role('admin')) {
        $sql_fetch_entities = "
            SELECT e.id AS entity_id, e.name AS entity_name, e.user_id AS entity_owner_id, COUNT(ps.id) AS pmta_count, u.username AS owner_username
            FROM entities e
            LEFT JOIN pmta_servers ps ON e.id = ps.entity_id
            LEFT JOIN users u ON e.user_id = u.id
            GROUP BY e.id, e.name, u.username, e.user_id
            ORDER BY e.name ASC
        ";
    } else {
        $sql_fetch_entities = "
            SELECT e.id AS entity_id, e.name AS entity_name, e.user_id AS entity_owner_id, COUNT(ps.id) AS pmta_count
            FROM entities e
            LEFT JOIN pmta_servers ps ON e.id = ps.entity_id
            WHERE e.user_id = ?
            GROUP BY e.id, e.name, e.user_id
            ORDER BY e.name ASC
        ";
        $params_values[] = $_SESSION['user_id']; 
        $types = "i";
    }

    $stmt_entities = $conn->prepare($sql_fetch_entities);

    if ($stmt_entities) {
        if (!empty($params_values) && !empty($types)) {
            $bind_args = [];
            $bind_args[] = $types; 
            foreach ($params_values as $key => &$value) { $bind_args[] = &$value; }
            unset($value); 
            if (!call_user_func_array([$stmt_entities, 'bind_param'], $bind_args)) {
                 $fetch_error = "Error binding parameters: " . $stmt_entities->error;
            }
        }
        if (empty($fetch_error) && $stmt_entities->execute()) {
            $result_entities = $stmt_entities->get_result();
            if ($result_entities) {
                while ($row = $result_entities->fetch_assoc()) { $entities_data[] = $row; }
                $result_entities->free();
            } else { $fetch_error = "Error fetching result: " . $stmt_entities->error; }
        } elseif(empty($fetch_error)) { $fetch_error = "Error executing: " . $stmt_entities->error; }
        $stmt_entities->close();
    } else { $fetch_error = "Error preparing: " . $conn->error; }
    if ($conn) $conn->close();
} else {
    $fetch_error = "Database connection failed.";
}
// --- End of example fetching logic ---


if (!empty($fetch_error)) {
    header('Content-Type: application/json');
    http_response_code(500); // Or appropriate error code
    echo json_encode(['error' => $fetch_error, 'data' => []]); // Send empty data on error
    exit;
}

header('Content-Type: application/json');
echo json_encode($entities_data);
?>