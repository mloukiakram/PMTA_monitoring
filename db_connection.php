<?php
// db_connection.php
// This file establishes the connection to the MySQL database.

// --- Database Configuration ---
// IMPORTANT: Update these values to match your WAMP MySQL setup and the new database you created.
$servername = "localhost";       // Usually "localhost" for WAMP
$username = "root";              // Default username for WAMP MySQL, change if you have a different one
$password = "";                  // Default password for WAMP MySQL (empty), change if you've set one
$dbname = "pmta_dashboard_v2";   // <<<< IMPORTANT: Change this to the exact name of the new database you created.
// $port = 3306; // MySQL Port (optional, mysqli constructor can take it as a 5th parameter if needed)

// --- Create Database Connection ---
// If you need to specify the port explicitly, you can add it as the 5th parameter:
// $conn = new mysqli($servername, $username, $password, $dbname, $port);
$conn = new mysqli($servername, $username, $password, $dbname);

// --- Check Connection ---
if ($conn->connect_error) {
    // If connection fails, stop script execution and display a detailed error message.
    // In a production environment, you might want to log this error instead of displaying it directly to the user.
    die("Database Connection Failed: " . $conn->connect_error . " (Error Code: " . $conn->connect_errno . ")");
}

// --- Set Character Set (Recommended) ---
// Ensures that data is stored and retrieved correctly, especially if dealing with various languages.
if (!$conn->set_charset("utf8mb4")) {
    // If setting charset fails, you could log this or handle it, but it's usually not critical enough to die().
    // For simplicity here, we'll just note it. In production, you might log this.
    // printf("Error loading character set utf8mb4: %s\n", $conn->error);
}

// The $conn object will now be available for use in any script that includes this file.
// The connection should be closed at the end of the script that uses it, or when it's no longer needed.
?>
