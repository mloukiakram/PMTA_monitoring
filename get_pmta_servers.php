<?php
// get_pmta_servers.php
// Fetches all PMTA server details for a given entity_id.

header('Content-Type: application/json');
require_once('db_connection.php');

$response = []; // Initialize empty array for JSON response

if (!$conn) {
    // This case should ideally be caught by db_connection.php's die()
    // but as a fallback for JSON response:
    http_response_code(500); // Internal Server Error
    echo json_encode(['error' => 'Database connection failed.']);
    exit;
}

if (isset($_GET['entity_id'])) {
    $entity_id = filter_var($_GET['entity_id'], FILTER_VALIDATE_INT);

    if ($entity_id === false || $entity_id <= 0) {
        http_response_code(400); // Bad Request
        echo json_encode(['error' => 'Invalid Entity ID provided.']);
        exit;
    }

    // Prepare SQL statement to fetch PMTA servers for the given entity_id
    // Order them by pmta_name if available, then by IP address for consistent ordering
    $stmt = $conn->prepare("SELECT id, pmta_name, ip_address, port FROM pmta_servers WHERE entity_id = ? ORDER BY COALESCE(pmta_name, ''), ip_address ASC");

    if ($stmt) {
        $stmt->bind_param("i", $entity_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $pmta_servers = [];
            while ($row = $result->fetch_assoc()) {
                // Sanitize output just in case, though data from DB should be trustworthy if input was sanitized
                $row['pmta_name'] = $row['pmta_name'] ? htmlspecialchars($row['pmta_name'], ENT_QUOTES, 'UTF-8') : null;
                $row['ip_address'] = htmlspecialchars($row['ip_address'], ENT_QUOTES, 'UTF-8');
                // Port is an integer, no need for htmlspecialchars unless displaying directly in HTML without context
                $pmta_servers[] = $row;
            }
            $response = $pmta_servers; // The response is the array of PMTA servers
            $stmt->free_result();
        } else {
            http_response_code(500);
            error_log("MySQL Error (get_pmta_servers - execute): " . $stmt->error);
            $response = ['error' => 'Error executing statement: ' . $stmt->error];
        }
        $stmt->close();
    } else {
        http_response_code(500);
        error_log("MySQL Error (get_pmta_servers - prepare): " . $conn->error);
        $response = ['error' => 'Error preparing statement: ' . $conn->error];
    }
} else {
    http_response_code(400); // Bad Request
    $response = ['error' => 'Entity ID not provided.'];
}

// Close the database connection
if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}

echo json_encode($response);
exit;
?>
