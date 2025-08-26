<?php
// index.php
// Main page for the PowerMTA Dashboard application.

// --- Authentication & Session Management ---
require_once('auth_session.php');
require_login(); 

// --- Setup ---
error_reporting(E_ALL);
ini_set('display_errors', 1); // Should be 0 in production
require_once('db_connection.php'); 

// --- Page Configuration ---
$page_title = "PowerMTA Dashboard";

// --- Handle Status Messages ---
$status_message = '';
$status_type = ''; 
if (isset($_GET['status']) && isset($_GET['message'])) {
    $status_type = htmlspecialchars($_GET['status']);
    $status_message = htmlspecialchars(urldecode($_GET['message']));
} 
elseif (isset($_SESSION['status_message']) && isset($_SESSION['status_type'])) {
    $status_type = $_SESSION['status_type'];
    $status_message = $_SESSION['status_message'];
    unset($_SESSION['status_message']);
    unset($_SESSION['status_type']);
}

// --- Fetch Entities and their PMTA Counts ---
$entities_data = [];
$fetch_error = '';

if ($conn) {
    $sql_fetch_entities = "";
    $params_values = []; 
    $types = "";

    // Ensure user_id column exists in your 'entities' table.
    // The original error "Unknown column 'e.user_id'" means this column was missing.
    // If you've added it as per previous instructions, this query should work.
    if (has_role('admin')) {
        // Admin sees all entities, and we can join with users to see owner
        $sql_fetch_entities = "
            SELECT e.id AS entity_id, e.name AS entity_name, e.user_id AS entity_owner_id, COUNT(ps.id) AS pmta_count, u.username AS owner_username
            FROM entities e
            LEFT JOIN pmta_servers ps ON e.id = ps.entity_id
            LEFT JOIN users u ON e.user_id = u.id  -- This requires 'user_id' in 'entities'
            GROUP BY e.id, e.name, u.username, e.user_id
            ORDER BY e.name ASC
        ";
    } else {
        // Regular user (viewer) sees only their own entities
        $sql_fetch_entities = "
            SELECT e.id AS entity_id, e.name AS entity_name, e.user_id AS entity_owner_id, COUNT(ps.id) AS pmta_count
            FROM entities e
            LEFT JOIN pmta_servers ps ON e.id = ps.entity_id
            WHERE e.user_id = ? -- This requires 'user_id' in 'entities'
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
            foreach ($params_values as $key => &$value) { 
                $bind_args[] = &$value;
            }
            unset($value); 

            if (!call_user_func_array([$stmt_entities, 'bind_param'], $bind_args)) {
                 $fetch_error = "Error binding parameters: " . $stmt_entities->error;
                 error_log("Index page - Error binding parameters: " . $stmt_entities->error);
            }
        }
        
        if (empty($fetch_error) && $stmt_entities->execute()) {
            $result_entities = $stmt_entities->get_result();
            if ($result_entities) {
                while ($row = $result_entities->fetch_assoc()) {
                    $entities_data[] = $row;
                }
                $result_entities->free();
            } else {
                $fetch_error = "Error fetching entities result (get_result): " . $stmt_entities->error;
                error_log("Index page - Error fetching entities result (get_result): " . $stmt_entities->error);
            }
        } elseif(empty($fetch_error)) { 
            $fetch_error = "Error executing entities statement: " . $stmt_entities->error;
            error_log("Index page - Error executing entities statement: " . $stmt_entities->error);
        }
        $stmt_entities->close();
    } else {
        $fetch_error = "Error preparing entities statement: " . $conn->error; // This is where the 'e.user_id' error likely originated
        error_log("Index page - Error preparing entities statement: " . $conn->error); 
    }
} else {
    $fetch_error = "Database connection is not available.";
    error_log("Index page - Database connection is not available.");
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="dashboard_style.css"> 
    <script>
        // Pass PHP variables to JavaScript
        const PHP_STATUS_MESSAGE = <?php echo json_encode($status_message); ?>;
        const PHP_STATUS_TYPE = <?php echo json_encode($status_type); ?>;
        const IS_ADMIN = <?php echo json_encode(has_role('admin')); ?>;
        const PHP_USER_ID = <?php echo json_encode($_SESSION['user_id']); ?>; 
    </script>
</head>
<body class="bg-gray-100 flex flex-col min-h-screen" style="font-family: var(--body-font);">

    <header class="bg-white shadow-md sticky top-0 z-50">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center">
                    <i class="fas fa-server text-blue-600 text-2xl mr-3"></i> <h1 class="text-xl font-bold text-gray-800" style="font-family: var(--heading-font);"><?php echo htmlspecialchars($page_title); ?></h1>
                </div>
                <div class="flex items-center space-x-3">
                    <span class="text-sm text-gray-600">
                        Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!
                    </span>
                    <button
                        id="addEntityBtn"
                        class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg shadow-md flex items-center transition duration-300 ease-in-out text-sm"
                        title="Add New Entity"
                    >
                        <i class="fas fa-plus-circle mr-2"></i> Add Entity
                    </button>
                    <?php if (has_role('admin')): ?>
                    <button
                        id="userManagementBtn"
                        class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg shadow-md flex items-center transition duration-300 ease-in-out text-sm"
                        title="Manage Users"
                    >
                        <i class="fas fa-users-cog mr-2"></i> Manage Users
                    </button>
                    <?php endif; ?>
                    <button
                        id="refreshPmtaIframesBtn"
                        class="bg-purple-500 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded-lg shadow-md flex items-center transition duration-300 ease-in-out text-sm"
                        title="Refresh Currently Displayed PMTA Iframes"
                    >
                        <i class="fas fa-sync-alt mr-2"></i> Refresh PMTAs
                    </button>
                    <a href="logout.php"
                       class="bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg shadow-md flex items-center transition duration-300 ease-in-out text-sm"
                       title="Logout">
                       <i class="fas fa-sign-out-alt mr-2"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <main class="container mx-auto p-4 sm:p-6 lg:p-8 flex-grow">
        
        <section id="dashboardOverview" class="mb-8 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-white p-6 rounded-lg shadow-lg">
                <h3 class="text-lg font-semibold text-gray-700 mb-2">Total Entities</h3>
                <p class="text-3xl font-bold text-blue-600"><?php echo count($entities_data); ?></p>
                </div>
            <div class="bg-white p-6 rounded-lg shadow-lg">
                <h3 class="text-lg font-semibold text-gray-700 mb-2">Active PMTAs</h3>
                <p class="text-3xl font-bold text-green-600">N/A</p> 
                </div>
            <div class="bg-white p-6 rounded-lg shadow-lg">
                <h3 class="text-lg font-semibold text-gray-700 mb-2">PMTAs with Issues</h3>
                <p class="text-3xl font-bold text-red-600">N/A</p>
                 </div>
             <div class="bg-white p-6 rounded-lg shadow-lg">
                <h3 class="text-lg font-semibold text-gray-700 mb-2">Total PMTA Servers</h3>
                <p class="text-3xl font-bold text-gray-700">
                    <?php 
                        $totalPmtas = 0;
                        foreach ($entities_data as $entity) {
                            $totalPmtas += $entity['pmta_count'];
                        }
                        echo $totalPmtas;
                    ?>
                </p>
            </div>
        </section>


        <div class="bg-white shadow-lg rounded-lg overflow-x-auto mb-8">
            <table class="min-w-full leading-normal">
                <thead>
                    <tr>
                        <th class="px-5 py-3 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                            Entity Name
                        </th>
                        <?php if (has_role('admin')): ?>
                        <th class="px-5 py-3 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                            Owner
                        </th>
                        <?php endif; ?>
                        <th class="px-5 py-3 border-b-2 border-gray-200 bg-gray-50 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">
                            PMTA Servers
                        </th>
                        <th class="px-5 py-3 border-b-2 border-gray-200 bg-gray-50 text-center text-xs font-semibold text-gray-600 uppercase tracking-wider">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody id="entitiesTableBody">
                    <?php if (!empty($entities_data)): ?>
                        <?php foreach ($entities_data as $entity): ?>
                            <tr class="hover:bg-gray-50 transition duration-150 ease-in-out" data-entity-id="<?php echo $entity['entity_id']; ?>" data-owner-id="<?php echo isset($entity['entity_owner_id']) ? $entity['entity_owner_id'] : ''; ?>">
                                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm">
                                    <span class="font-medium text-gray-800"><?php echo htmlspecialchars($entity['entity_name']); ?></span>
                                </td>
                                <?php if (has_role('admin')): ?>
                                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm">
                                    <?php echo isset($entity['owner_username']) ? htmlspecialchars($entity['owner_username']) : 'N/A'; ?>
                                </td>
                                <?php endif; ?>
                                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm text-center">
                                    <span class="inline-block bg-blue-100 text-blue-700 px-2 py-1 rounded-full text-xs font-semibold">
                                        <?php echo $entity['pmta_count']; ?>
                                    </span>
                                </td>
                                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm text-center">
                                    <div class="flex items-center justify-center space-x-2">
                                        <button
                                            class="text-green-600 hover:text-green-800 transition duration-150 ease-in-out p-1 view-pmtas-btn"
                                            title="View PMTA Servers for <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            aria-label="View PMTAs for <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            data-entity-id="<?php echo $entity['entity_id']; ?>"
                                            data-entity-name="<?php echo htmlspecialchars($entity['entity_name']); ?>"
                                        >
                                            <i class="fas fa-eye fa-fw text-base"></i>
                                        </button>
                                        <?php 
                                        // Updated logic: Show manage/edit/delete if user is admin OR they own the entity.
                                        $can_manage_entity = has_role('admin') || (isset($entity['entity_owner_id']) && $entity['entity_owner_id'] == $_SESSION['user_id']);
                                        if ($can_manage_entity): 
                                        ?>
                                        <button
                                            class="text-indigo-600 hover:text-indigo-800 transition duration-150 ease-in-out p-1 manage-pmtas-btn"
                                            title="Manage PMTA Servers for <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            aria-label="Manage PMTAs for <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            data-entity-id="<?php echo $entity['entity_id']; ?>"
                                            data-entity-name="<?php echo htmlspecialchars($entity['entity_name']); ?>"
                                        >
                                            <i class="fas fa-network-wired fa-fw text-base"></i>
                                        </button>
                                        <button
                                            class="text-yellow-600 hover:text-yellow-800 transition duration-150 ease-in-out p-1 edit-entity-btn"
                                            title="Edit Entity <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            aria-label="Edit Entity <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            data-entity-id="<?php echo $entity['entity_id']; ?>"
                                            data-entity-name="<?php echo htmlspecialchars($entity['entity_name']); ?>"
                                        >
                                            <i class="fas fa-edit fa-fw text-base"></i>
                                        </button>
                                        <button
                                            class="text-red-600 hover:text-red-800 transition duration-150 ease-in-out p-1 delete-entity-btn"
                                            title="Delete Entity <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            aria-label="Delete Entity <?php echo htmlspecialchars($entity['entity_name']); ?>"
                                            data-entity-id="<?php echo $entity['entity_id']; ?>"
                                            data-entity-name="<?php echo htmlspecialchars($entity['entity_name']); ?>"
                                        >
                                            <i class="fas fa-trash-alt fa-fw text-base"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php elseif (!empty($fetch_error)): ?>
                        <tr>
                            <td colspan="<?php echo has_role('admin') ? '4' : '3'; ?>" class="text-center px-5 py-10 bg-white text-sm text-red-500">
                                <i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br>
                                <?php echo htmlspecialchars($fetch_error); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <tr>
                             <td colspan="<?php echo has_role('admin') ? '4' : '3'; ?>" class="text-center px-5 py-10 bg-white text-sm text-gray-500">
                                <i class="fas fa-folder-open fa-3x text-gray-400 mb-3"></i>
                                <p>No entities found. Click "Add Entity" to get started.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div id="pmtaDisplayHeader" class="hidden flex-col md:flex-row justify-between items-center mb-4 gap-4 border-t border-gray-300 pt-6">
            <h2 id="currentEntityNameDisplay" class="text-xl font-semibold text-gray-700"></h2>
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center">
                    <label for="iframesPerPage" class="mr-2 text-gray-700 text-sm font-medium whitespace-nowrap">PMTAs per page:</label>
                    <select name="iframesPerPage" id="iframesPerPage" class="border rounded-md py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline text-sm shadow-sm hover:border-gray-400 transition">
                        <option value="10">10</option><option value="20" selected>20</option><option value="30">30</option><option value="50">50</option><option value="100">100</option>
                    </select>
                </div>
                <div class="flex items-center">
                    <label for="iframesPerRow" class="mr-2 text-gray-700 text-sm font-medium whitespace-nowrap">PMTAs per row:</label>
                    <select name="iframesPerRow" id="iframesPerRow" class="border rounded-md py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline text-sm shadow-sm hover:border-gray-400 transition">
                        <option value="1">1</option><option value="2" selected>2</option><option value="3">3</option><option value="4">4</option>
                    </select>
                </div>
            </div>
        </div>

        <div id="pmtaPaginationContainer" class="flex justify-center mb-6 flex-wrap gap-1"></div>
        <div id="pmtaDisplayContainer" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            </div>
    </main>

    <footer class="bg-white border-t border-gray-200 mt-auto">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-4 text-center text-sm text-gray-500">
            &copy; <?php echo date("Y"); ?> PowerMTA Dashboard. All rights reserved.
        </div>
    </footer>

    <div id="entityModal" class="fixed inset-0 bg-gray-600 bg-opacity-75 overflow-y-auto h-full w-full flex items-center justify-center z-[1000] hidden opacity-0 transition-opacity duration-300">
        <div id="entityModalContent" class="bg-white p-6 sm:p-8 rounded-lg shadow-xl max-w-md w-11/12 sm:w-full m-4 transform scale-95 opacity-0 transition-all duration-300">
            </div>
    </div>
    <div id="managePmtasModal" class="fixed inset-0 bg-gray-600 bg-opacity-75 overflow-y-auto h-full w-full flex items-center justify-center z-[1000] hidden opacity-0 transition-opacity duration-300">
        <div id="managePmtasModalContent" class="bg-white p-6 sm:p-8 rounded-lg shadow-xl max-w-3xl w-11/12 sm:w-full m-4 transform scale-95 opacity-0 transition-all duration-300">
            </div>
    </div>
    <div id="confirmationModal" class="fixed inset-0 bg-gray-600 bg-opacity-75 overflow-y-auto h-full w-full flex items-center justify-center z-[1001] hidden opacity-0 transition-opacity duration-300">
        <div id="confirmationModalContent" class="bg-white p-6 sm:p-8 rounded-lg shadow-xl max-w-sm w-11/12 sm:w-full m-4 transform scale-95 opacity-0 transition-all duration-300">
            </div>
    </div>
    <div id="userManagementModal" class="fixed inset-0 bg-gray-600 bg-opacity-75 overflow-y-auto h-full w-full flex items-center justify-center z-[1000] hidden opacity-0 transition-opacity duration-300">
        <div id="userManagementModalContent" class="bg-white p-6 sm:p-8 rounded-lg shadow-xl max-w-2xl w-11/12 sm:w-full m-4 transform scale-95 opacity-0 transition-all duration-300">
            </div>
    </div>
    <div id="editUserModal" class="fixed inset-0 bg-gray-600 bg-opacity-75 overflow-y-auto h-full w-full flex items-center justify-center z-[1000] hidden opacity-0 transition-opacity duration-300">
        <div id="editUserModalContent" class="bg-white p-6 sm:p-8 rounded-lg shadow-xl max-w-md w-11/12 sm:w-full m-4 transform scale-95 opacity-0 transition-all duration-300">
            </div>
    </div>


    <div id="messageBox" class="fixed top-5 right-5 p-4 rounded-md shadow-lg z-[1050] text-white text-sm max-w-xs w-auto hidden opacity-0 transform translate-x-full transition-all duration-300 ease-in-out">
        <p id="messageText"></p>
    </div>

    <script src="dashboard_script.js"></script>

</body>
</html>
<?php
if (isset($conn) && ($conn instanceof mysqli)) {
    $conn->close();
}
?>
