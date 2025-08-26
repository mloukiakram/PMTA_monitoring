// dashboard_script.js

let domContentLoadedFired = false; // Guard against multiple executions

document.addEventListener('DOMContentLoaded', () => {
    if (domContentLoadedFired) {
        console.warn("DOMContentLoaded fired more than once. Exiting subsequent calls.");
        return;
    }
    domContentLoadedFired = true;
    
    // --- DOM Elements Cache ---
    const entitiesTableBody = document.getElementById('entitiesTableBody');
    const addEntityBtn = document.getElementById('addEntityBtn');
    const refreshPmtaIframesBtn = document.getElementById('refreshPmtaIframesBtn');
    const userManagementBtn = document.getElementById('userManagementBtn'); 
    
    const pmtaDisplayHeader = document.getElementById('pmtaDisplayHeader');
    const currentEntityNameDisplay = document.getElementById('currentEntityNameDisplay');
    const pmtaPaginationContainer = document.getElementById('pmtaPaginationContainer');
    const pmtaDisplayContainer = document.getElementById('pmtaDisplayContainer');

    const dashboardOverviewSection = document.getElementById('dashboardOverview');

    // Modals
    const entityModal = document.getElementById('entityModal');
    const entityModalContent = document.getElementById('entityModalContent');
    const managePmtasModal = document.getElementById('managePmtasModal');
    const managePmtasModalContent = document.getElementById('managePmtasModalContent');
    const confirmationModal = document.getElementById('confirmationModal');
    const confirmationModalContent = document.getElementById('confirmationModalContent');
    const userManagementModal = document.getElementById('userManagementModal'); 
    const userManagementModalContent = document.getElementById('userManagementModalContent'); 
    const editUserModal = document.getElementById('editUserModal'); 
    const editUserModalContent = document.getElementById('editUserModalContent'); 
    
    // Message Box
    const messageBox = document.getElementById('messageBox'); 
    const messageText = document.getElementById('messageText'); 
    
    // PMTA Display Controls
    const iframesPerPageSelect = document.getElementById('iframesPerPage'); 
    const iframesPerRowSelect = document.getElementById('iframesPerRow');   

    // --- Configuration Constants ---
    const PMTA_SERVER_FORM_HANDLER_URL = 'handle_pmta_server_form.php';
    const ENTITY_FORM_HANDLER_URL = 'handle_entity_form.php';
    const GET_PMTA_SERVERS_URL = 'get_pmta_servers.php';
    const USER_MANAGEMENT_FORM_HANDLER_URL = 'handle_user_management.php'; 
    const GET_USERS_URL = 'get_users.php'; 
    const GET_ENTITIES_URL = 'get_entities.php'; // New endpoint for fetching entities

    // --- Global State ---
    let currentPmtaServers = []; 
    let currentPmtaPage = 1;
    let currentSelectedEntityRow = null; 
    // PHP_USER_ID is now passed from index.php <script> block
    // let PHP_USER_ID = null; // Placeholder, should be set by PHP if used for client-side checks

    // Attempt to get user ID if passed from PHP (example, adjust as needed)
    // This is now directly available via the global const PHP_USER_ID from index.php
    // if (typeof window.LOGGED_IN_USER_ID !== 'undefined') {
    //     PHP_USER_ID = window.LOGGED_IN_USER_ID;
    // }


    // --- HELPER FUNCTIONS ---
    function sanitizeHTML(str) {
        if (typeof str !== 'string') return '';
        const temp = document.createElement('div');
        temp.textContent = str;
        return temp.innerHTML;
    }

    function showModal(modalElement, modalContentElement) {
        if (!modalElement || !modalContentElement) {
            console.error("showModal: Modal or content element is null.", modalElement, modalContentElement); 
            return;
        }
        modalElement.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        void modalElement.offsetWidth; 
        modalElement.classList.add('opacity-100');
        modalContentElement.classList.add('opacity-100', 'scale-100');
        modalContentElement.classList.remove('opacity-0', 'scale-95');

        const firstFocusable = modalContentElement.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not(.closeModalBtn):not([disabled])');
        if (firstFocusable) {
            firstFocusable.focus();
        } else {
            const closeModalButton = modalContentElement.querySelector('.closeModalBtn');
            if(closeModalButton) closeModalButton.focus();
        }
    }

    function hideModal(modalElement, modalContentElement) {
        if (!modalElement || !modalContentElement) return;
        modalElement.classList.remove('opacity-100');
        modalContentElement.classList.remove('opacity-100', 'scale-100');
        modalContentElement.classList.add('opacity-0', 'scale-95');
        setTimeout(() => {
            modalElement.classList.add('hidden');
            document.body.style.overflow = '';
            if (modalContentElement) modalContentElement.innerHTML = ''; 
        }, 300); 
    }

    function showToast(message, type = 'info', duration = 3000) {
        if (!messageBox || !messageText) { 
            console.warn("Toast elements (messageBox or messageText) not found or not ready for message:", message);
            return; 
        }
        messageText.textContent = message;
        messageBox.classList.remove('bg-success', 'bg-error', 'bg-info', 'opacity-0', 'translate-x-full', 'hidden');
        messageBox.classList.add(`bg-${type}`); 
        requestAnimationFrame(() => {
            messageBox.classList.remove('opacity-0', 'translate-x-full');
            messageBox.classList.add('opacity-100', 'translate-x-0');
        });
        setTimeout(() => {
            messageBox.classList.remove('opacity-100', 'translate-x-0');
            messageBox.classList.add('opacity-0', 'translate-x-full');
            setTimeout(() => messageBox.classList.add('hidden'), 300); 
        }, duration);
    }

    function displayInitialStatusMessage() {
        if (typeof PHP_STATUS_MESSAGE !== 'undefined' && PHP_STATUS_MESSAGE &&
            typeof PHP_STATUS_TYPE !== 'undefined' && PHP_STATUS_TYPE) {
            showToast(PHP_STATUS_MESSAGE, PHP_STATUS_TYPE, 5000);
        }
    }

    function getCurrentTimestamp() {
        return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    
    async function setLoadingState(button, isLoading, loadingText = "Saving...") {
        if (!button) return;
        if (isLoading) {
            button.dataset.originalText = button.innerHTML;
            button.innerHTML = `<span class="spinner inline-block w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin mr-2"></span>${loadingText}`;
            button.disabled = true;
        } else {
            if (button.dataset.originalText) {
                button.innerHTML = button.dataset.originalText;
            }
            button.disabled = false;
        }
    }

    // --- ENTITY MANAGEMENT ---
    async function fetchAllEntities() {
        try {
            const response = await fetch(GET_ENTITIES_URL);
            if (!response.ok) {
                const errorData = await response.json().catch(() => ({ message: `HTTP error! status: ${response.status}` }));
                throw new Error(errorData.message || `HTTP error! status: ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.error('Error fetching entities:', error);
            showToast(`Error fetching entities: ${error.message}`, 'error');
            return []; 
        }
    }

    function renderEntitiesTable(entities) {
        if (!entitiesTableBody) return;
        entitiesTableBody.innerHTML = ''; 

        if (!Array.isArray(entities) || entities.length === 0) {
            const colSpan = IS_ADMIN ? 4 : 3; // IS_ADMIN is from index.php <script>
            entitiesTableBody.innerHTML = `<tr><td colspan="${colSpan}" class="text-center px-5 py-10 bg-white text-sm text-gray-500"><i class="fas fa-folder-open fa-3x text-gray-400 mb-3"></i><p>No entities found. Click "Add Entity" to get started.</p></td></tr>`;
            return;
        }

        entities.forEach(entity => {
            const row = document.createElement('tr');
            row.className = 'hover:bg-gray-50 transition duration-150 ease-in-out';
            row.dataset.entityId = entity.entity_id;
            row.dataset.ownerId = entity.entity_owner_id || '';

            let actionsHtml = `
                <button class="text-green-600 hover:text-green-800 transition duration-150 ease-in-out p-1 view-pmtas-btn" title="View PMTA Servers for ${sanitizeHTML(entity.entity_name)}" aria-label="View PMTAs for ${sanitizeHTML(entity.entity_name)}" data-entity-id="${entity.entity_id}" data-entity-name="${sanitizeHTML(entity.entity_name)}"><i class="fas fa-eye fa-fw text-base"></i></button>`;
            
            // Updated logic: Show manage/edit/delete if user is admin OR they own the entity.
            // PHP_USER_ID is passed from index.php <script> block
            const canManageEntity = IS_ADMIN || (entity.entity_owner_id && typeof PHP_USER_ID !== 'undefined' && entity.entity_owner_id == PHP_USER_ID );

            if (canManageEntity) { 
                 actionsHtml += `
                    <button class="text-indigo-600 hover:text-indigo-800 transition duration-150 ease-in-out p-1 manage-pmtas-btn" title="Manage PMTA Servers for ${sanitizeHTML(entity.entity_name)}" aria-label="Manage PMTAs for ${sanitizeHTML(entity.entity_name)}" data-entity-id="${entity.entity_id}" data-entity-name="${sanitizeHTML(entity.entity_name)}"><i class="fas fa-network-wired fa-fw text-base"></i></button>
                    <button class="text-yellow-600 hover:text-yellow-800 transition duration-150 ease-in-out p-1 edit-entity-btn" title="Edit Entity ${sanitizeHTML(entity.entity_name)}" aria-label="Edit Entity ${sanitizeHTML(entity.entity_name)}" data-entity-id="${entity.entity_id}" data-entity-name="${sanitizeHTML(entity.entity_name)}"><i class="fas fa-edit fa-fw text-base"></i></button>
                    <button class="text-red-600 hover:text-red-800 transition duration-150 ease-in-out p-1 delete-entity-btn" title="Delete Entity ${sanitizeHTML(entity.entity_name)}" aria-label="Delete Entity ${sanitizeHTML(entity.entity_name)}" data-entity-id="${entity.entity_id}" data-entity-name="${sanitizeHTML(entity.entity_name)}"><i class="fas fa-trash-alt fa-fw text-base"></i></button>`;
            }

            row.innerHTML = `
                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm">
                    <span class="font-medium text-gray-800">${sanitizeHTML(entity.entity_name)}</span>
                </td>
                ${IS_ADMIN ? `<td class="px-5 py-4 border-b border-gray-200 bg-white text-sm">${sanitizeHTML(entity.owner_username || 'N/A')}</td>` : ''}
                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm text-center">
                    <span class="inline-block bg-blue-100 text-blue-700 px-2 py-1 rounded-full text-xs font-semibold">${entity.pmta_count}</span>
                </td>
                <td class="px-5 py-4 border-b border-gray-200 bg-white text-sm text-center">
                    <div class="flex items-center justify-center space-x-2">${actionsHtml}</div>
                </td>
            `;
            entitiesTableBody.appendChild(row);
        });
    }
    
    async function refreshEntityData() {
        const entities = await fetchAllEntities();
        renderEntitiesTable(entities);
        updateDashboardOverview(entities);
    }

    function updateDashboardOverview(entities) {
        if (!dashboardOverviewSection) return;

        const totalEntitiesCardP = dashboardOverviewSection.querySelector('div:nth-child(1) p.text-3xl'); // More specific selector
        const totalPmtasCardP = dashboardOverviewSection.querySelector('div:nth-child(4) p.text-3xl'); 

        if (totalEntitiesCardP) {
            totalEntitiesCardP.textContent = entities.length;
        }

        if (totalPmtasCardP) {
            let totalPmtas = 0;
            entities.forEach(entity => {
                totalPmtas += parseInt(entity.pmta_count || 0);
            });
            totalPmtasCardP.textContent = totalPmtas;
        }
    }

    async function loadEntityForm(entityId = null, entityName = '') {
        const action = entityId ? 'edit_entity' : 'add_entity';
        const title = entityId ? 'Edit Entity' : 'Add New Entity';
        let formHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">${sanitizeHTML(title)}</h3>
                <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <form id="entityForm" class="modal-body custom-scrollbar">
                <input type="hidden" name="action" value="${action}">
                ${entityId ? `<input type="hidden" name="entity_id" value="${entityId}">` : ''}
                <div class="mb-4">
                    <label for="entity_name" class="block text-sm font-medium text-gray-700 mb-1">Entity Name:</label>
                    <input type="text" name="entity_name" id="entity_name" value="${sanitizeHTML(entityName)}"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" required minlength="3">
                    <p class="text-xs text-gray-500 mt-1">Min 3 characters. A unique name for this group of PMTA servers.</p>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="submit" form="entityForm" id="submitEntityFormBtn" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 border border-transparent rounded-md shadow-sm">
                    ${entityId ? 'Update Entity' : 'Add Entity'}
                </button>
            </div>
        `;
        entityModalContent.innerHTML = formHtml; 
        showModal(entityModal, entityModalContent); 
        document.getElementById('entityForm').addEventListener('submit', handleEntityFormSubmit);
    }

    async function handleEntityFormSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const submitButton = form.querySelector('button[type="submit"]');
        const formData = new FormData(form);
        
        await setLoadingState(submitButton, true);
        try {
            const response = await fetch(ENTITY_FORM_HANDLER_URL, { method: 'POST', body: formData });
            const result = await response.json();
            if (result.status === 'success') {
                showToast(result.message, 'success');
                hideModal(entityModal, entityModalContent);
                await refreshEntityData(); 
            } else {
                showToast(result.message || 'An error occurred.', 'error');
            }
        } catch (error) {
            console.error('Error submitting entity form:', error);
            showToast('A network error occurred. Please try again.', 'error');
        } finally {
            await setLoadingState(submitButton, false);
        }
    }

    function confirmDeleteEntity(entityId, entityName) {
        let confirmationHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">Confirm Deletion</h3>
                 <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the entity "<strong>${sanitizeHTML(entityName)}</strong>"?</p>
                <p class="text-sm text-red-600 mt-2">This action cannot be undone and will also delete all associated PMTA servers.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="button" id="confirmDeleteBtnFinal" class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 border border-transparent rounded-md shadow-sm">Delete Entity</button>
            </div>
        `;
        confirmationModalContent.innerHTML = confirmationHtml; 
        if (confirmationModal) confirmationModal.style.zIndex = '1020';
        showModal(confirmationModal, confirmationModalContent); 
        
        const finalDeleteButton = document.getElementById('confirmDeleteBtnFinal');
        finalDeleteButton.onclick = async () => {
            await setLoadingState(finalDeleteButton, true, "Deleting...");
            const formData = new FormData();
            formData.append('action', 'delete_entity');
            formData.append('entity_id', entityId);
            try {
                const response = await fetch(ENTITY_FORM_HANDLER_URL, { method: 'POST', body: formData });
                const result = await response.json();
                if (result.status === 'success') {
                    showToast(result.message, 'success');
                    await refreshEntityData(); 
                } else {
                    showToast(result.message || 'Error deleting entity.', 'error');
                }
            } catch (error) {
                showToast('A network error occurred.', 'error');
            } finally {
                await setLoadingState(finalDeleteButton, false);
                hideModal(confirmationModal, confirmationModalContent);
            }
        };
    }

    // --- PMTA SERVER MANAGEMENT (in Modal) ---
    async function loadManagePmtasModal(entityId, entityName) {
        managePmtasModalContent.innerHTML = `<div class="modal-body text-center"><div class="spinner"></div><p class="mt-2">Loading PMTA Servers for ${sanitizeHTML(entityName)}...</p></div>`;
        showModal(managePmtasModal, managePmtasModalContent);
        try {
            const response = await fetch(`${GET_PMTA_SERVERS_URL}?entity_id=${entityId}`);
            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
            const pmtas = await response.json();
            
            let tableRowsHtml = '';
            if (pmtas.length > 0) {
                pmtas.forEach(pmta => {
                    const portDisplay = pmta.port == 8066 ? `${pmta.port} (Default)` : pmta.port;
                    tableRowsHtml += `
                        <tr data-pmta-id="${pmta.id}">
                            <td class="px-2 py-2 border-b border-gray-200 text-center">
                                <input type="checkbox" class="pmta-select-checkbox form-checkbox h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                            </td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm">${sanitizeHTML(pmta.pmta_name) || 'N/A'}</td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm">${sanitizeHTML(pmta.ip_address)}</td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm">${sanitizeHTML(portDisplay)}</td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm text-center">
                                <button class="text-yellow-600 hover:text-yellow-800 p-1 edit-pmta-server-btn" title="Edit PMTA Server"><i class="fas fa-edit"></i></button>
                                <button class="text-red-600 hover:text-red-800 p-1 delete-pmta-server-btn" title="Delete PMTA Server"><i class="fas fa-trash-alt"></i></button>
                            </td>
                        </tr>
                    `;
                });
            } else {
                tableRowsHtml = `<tr><td colspan="5" class="text-center py-4 text-gray-500">No PMTA servers configured for this entity.</td></tr>`;
            }
            
            const modalHtml = `
                <div class="modal-header flex justify-between items-center">
                    <h3 class="text-lg font-semibold">Manage PMTA Servers for "${sanitizeHTML(entityName)}"</h3>
                    <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
                </div>
                <div class="modal-body-fixed-top p-4 border-b border-gray-200"> 
                    <div class="mb-4 border-b border-gray-200">
                        <nav class="-mb-px flex space-x-4" aria-label="Tabs">
                            <button type="button" id="singlePmtaTab" class="tab-button whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm border-blue-500 text-blue-600" aria-current="page">Add Single PMTA</button>
                            <button type="button" id="bulkPmtaTab" class="tab-button whitespace-nowrap py-3 px-1 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">Add Bulk PMTAs</button>
                        </nav>
                    </div>
                    <div id="singlePmtaFormContainer">
                        <h4 class="text-md font-semibold mb-2" id="pmtaServerFormTitle">Add New PMTA Server</h4>
                        <form id="pmtaServerForm">
                            <input type="hidden" name="action" value="add_pmta_server">
                            <input type="hidden" name="entity_id" value="${entityId}">
                            <input type="hidden" name="pmta_server_id" id="pmta_server_id_field" value="">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                                <div>
                                    <label for="pmta_name" class="block text-sm font-medium text-gray-700">Name (Optional):</label>
                                    <input type="text" name="pmta_name" id="pmta_name" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                </div>
                                <div>
                                    <label for="ip_address" class="block text-sm font-medium text-gray-700">IP Address:</label>
                                    <input type="text" name="ip_address" id="ip_address" required pattern="^(?:[0-9]{1,3}\.){3}[0-9]{1,3}$" title="Enter a valid IPv4 address" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                </div>
                                <div>
                                    <label for="port" class="block text-sm font-medium text-gray-700">Port:</label>
                                    <input type="number" name="port" id="port" value="8066" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" min="1" max="65535">
                                </div>
                            </div>
                            <div class="flex justify-end items-center gap-2">
                                <button type="button" id="cancelEditPmtaServerBtn" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm hidden">Cancel Edit</button>
                                <button type="submit" id="submitPmtaServerFormBtn" class="px-3 py-1.5 text-xs font-medium text-white bg-green-600 hover:bg-green-700 border border-transparent rounded-md shadow-sm">Add PMTA Server</button>
                            </div>
                        </form>
                    </div>
                    <div id="bulkPmtaFormContainer" class="hidden">
                        <h4 class="text-md font-semibold mb-2">Add Bulk PMTA Servers</h4>
                        <form id="bulkPmtaServerForm">
                            <input type="hidden" name="action" value="add_bulk_pmta_servers">
                            <input type="hidden" name="entity_id" value="${entityId}">
                            <div class="mb-3">
                                <label for="bulk_pmta_entries" class="block text-sm font-medium text-gray-700">PMTA Entries:</label>
                                <textarea name="bulk_pmta_entries" id="bulk_pmta_entries" rows="4"
                                          class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                          placeholder="One entry per line: [Optional Name] IP_Address Port&#10;Example: Server1 192.168.1.100 8080&#10;Example: 192.168.1.101 8066"></textarea>
                                <p class="text-xs text-gray-500 mt-1">Format: <strong>[Optional Name] IP_Address [Port]</strong>. Port defaults to 8066 if omitted.</p>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" id="submitBulkPmtaFormBtn" class="px-3 py-1.5 text-xs font-medium text-white bg-green-600 hover:bg-green-700 border border-transparent rounded-md shadow-sm">Add Bulk PMTA Servers</button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="modal-body-scrollable p-4 custom-scrollbar"> 
                    <div class="mb-3 flex justify-end">
                        <button id="deleteSelectedPmtasBtn" class="bg-red-500 hover:bg-red-700 text-white font-bold py-1 px-3 rounded-md text-xs shadow-sm hidden items-center">
                            <i class="fas fa-trash-alt mr-1.5"></i>Delete Selected (<span id="selectedPmtaCount">0</span>)
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full">
                            <thead>
                                <tr>
                                    <th class="px-2 py-2 border-b-2 border-gray-200 bg-gray-50 text-center w-10"><input type="checkbox" id="selectAllPmtasCheckbox" class="form-checkbox h-4 w-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500"></th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase">Name</th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase">IP Address</th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase">Port</th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-center text-xs font-semibold text-gray-600 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="pmtaServersListBody">${tableRowsHtml}</tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Close</button>
                </div>
            `;
            managePmtasModalContent.innerHTML = modalHtml;
            document.getElementById('pmtaServerForm').addEventListener('submit', handlePmtaServerFormSubmit);
            document.getElementById('bulkPmtaServerForm').addEventListener('submit', handlePmtaServerFormSubmit);
            
            const singleTab = document.getElementById('singlePmtaTab');
            const bulkTab = document.getElementById('bulkPmtaTab');
            const singleForm = document.getElementById('singlePmtaFormContainer');
            const bulkForm = document.getElementById('bulkPmtaFormContainer');

            singleTab.addEventListener('click', () => {
                singleTab.classList.add('border-blue-500', 'text-blue-600');
                singleTab.classList.remove('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'hover:border-gray-300');
                bulkTab.classList.add('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'hover:border-gray-300');
                bulkTab.classList.remove('border-blue-500', 'text-blue-600');
                singleForm.classList.remove('hidden');
                bulkForm.classList.add('hidden');
                resetPmtaServerForm(entityId);
            });
            bulkTab.addEventListener('click', () => {
                bulkTab.classList.add('border-blue-500', 'text-blue-600');
                bulkTab.classList.remove('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'hover:border-gray-300');
                singleTab.classList.add('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'hover:border-gray-300');
                singleTab.classList.remove('border-blue-500', 'text-blue-600');
                bulkForm.classList.remove('hidden');
                singleForm.classList.add('hidden');
            });

            attachPmtaServerActionListeners(entityId, entityName);
            attachPmtaBulkDeleteListeners(entityId, entityName); 

        } catch (error) {
            console.error('Error loading PMTA servers for management:', error);
            managePmtasModalContent.innerHTML = `<div class="modal-body text-red-500">Error loading PMTA servers. ${error.message}</div>`;
        }
    }

    async function handlePmtaServerFormSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const submitButton = form.querySelector('button[type="submit"]');
        const formData = new FormData(form);
        const entityId = formData.get('entity_id');
        const entityNameRow = document.querySelector(`#entitiesTableBody tr[data-entity-id="${entityId}"]`);
        const entityName = entityNameRow ? entityNameRow.querySelector('td:first-child span').textContent : 'Selected Entity'; 
        
        await setLoadingState(submitButton, true);
        try {
            const response = await fetch(PMTA_SERVER_FORM_HANDLER_URL, { method: 'POST', body: formData });
            const result = await response.json();
            if (result.status === 'success' || result.status === 'partial_success') {
                showToast(result.message, result.status === 'success' ? 'success' : 'info');
                if (result.details && result.details.length > 0) {
                    result.details.forEach(detailMsg => showToast(detailMsg, 'error', 6000));
                }
                loadManagePmtasModal(entityId, entityName); 
                if (result.newPmtaCount !== undefined) {
                     await refreshEntityData(); 
                }
                if (form.id === 'bulkPmtaServerForm') { 
                    form.querySelector('#bulk_pmta_entries').value = '';
                } else {
                    resetPmtaServerForm(entityId); 
                }
            } else {
                showToast(result.message || 'An error occurred.', 'error');
                 if (result.details && result.details.length > 0) { 
                    result.details.forEach(detailMsg => showToast(detailMsg, 'error', 6000));
                }
            }
        } catch (error) {
            console.error('Error submitting PMTA server form:', error);
            showToast('A network error occurred. Please try again.', 'error');
        } finally {
            await setLoadingState(submitButton, false);
        }
    }
    
    function confirmBulkDeletePmtaServers(pmtaIds, entityId, entityName) {
        let confirmationHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">Confirm Bulk Deletion</h3>
                <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the selected <strong>${pmtaIds.length}</strong> PMTA server(s) from entity "${sanitizeHTML(entityName)}"?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="button" id="confirmBulkDeletePmtaServerBtnFinal" class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 border border-transparent rounded-md shadow-sm">Delete Selected</button>
            </div>
        `;
        confirmationModalContent.innerHTML = confirmationHtml;
        if (confirmationModal) confirmationModal.style.zIndex = '1020';
        showModal(confirmationModal, confirmationModalContent);

        const finalDeleteButton = document.getElementById('confirmBulkDeletePmtaServerBtnFinal');
        finalDeleteButton.onclick = async () => {
            await setLoadingState(finalDeleteButton, true, "Deleting...");
            const formData = new FormData();
            formData.append('action', 'delete_bulk_pmta_servers');
            pmtaIds.forEach(id => formData.append('pmta_server_ids[]', id));
            formData.append('entity_id', entityId); 

            try {
                const response = await fetch(PMTA_SERVER_FORM_HANDLER_URL, { method: 'POST', body: formData });
                const result = await response.json();
                if (result.status === 'success' || result.status === 'partial_success') {
                    showToast(result.message, result.status === 'success' ? 'success' : 'info');
                     if (result.details && result.details.length > 0) {
                        result.details.forEach(detailMsg => showToast(detailMsg, 'error', 6000));
                    }
                    loadManagePmtasModal(entityId, entityName); 
                    if (result.newPmtaCount !== undefined) {
                         await refreshEntityData(); 
                    }
                } else {
                    showToast(result.message || 'Error deleting PMTA servers.', 'error');
                }
            } catch (error) {
                showToast('A network error occurred.', 'error');
            } finally {
               await setLoadingState(finalDeleteButton, false);
               hideModal(confirmationModal, confirmationModalContent);
            }
        };
    }
    
    function confirmDeletePmtaServer(pmtaId, pmtaIdentifier, entityId, entityName) {
        let confirmationHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">Confirm Deletion</h3>
                <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the PMTA server "<strong>${sanitizeHTML(pmtaIdentifier)}</strong>" from entity "${sanitizeHTML(entityName)}"?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="button" id="confirmDeletePmtaServerBtnFinal" class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 border border-transparent rounded-md shadow-sm">Delete PMTA Server</button>
            </div>
        `;
        confirmationModalContent.innerHTML = confirmationHtml;
        if (confirmationModal) confirmationModal.style.zIndex = '1020';
        showModal(confirmationModal, confirmationModalContent);

        const finalDeleteButton = document.getElementById('confirmDeletePmtaServerBtnFinal');
        finalDeleteButton.onclick = async () => {
            await setLoadingState(finalDeleteButton, true, "Deleting...");
            const formData = new FormData();
            formData.append('action', 'delete_pmta_server');
            formData.append('pmta_server_id', pmtaId);
            formData.append('entity_id', entityId); 
            try {
                const response = await fetch(PMTA_SERVER_FORM_HANDLER_URL, { method: 'POST', body: formData });
                const result = await response.json();
                if (result.status === 'success') {
                    showToast(result.message, 'success');
                    loadManagePmtasModal(entityId, entityName);
                    if (result.newPmtaCount !== undefined) { 
                         await refreshEntityData(); 
                    }
                } else {
                    showToast(result.message || 'Error deleting PMTA server.', 'error');
                }
            } catch (error) {
                showToast('A network error occurred.', 'error');
            } finally {
               await setLoadingState(finalDeleteButton, false);
               hideModal(confirmationModal, confirmationModalContent);
            }
        };
    }

    function attachPmtaServerActionListeners(entityId, entityName) {
        managePmtasModalContent.querySelectorAll('.edit-pmta-server-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                document.getElementById('singlePmtaTab').click(); 
                const row = e.target.closest('tr');
                const pmtaId = row.dataset.pmtaId;
                const pmtaName = row.cells[1].textContent; 
                const ipAddress = row.cells[2].textContent; 
                let portText = row.cells[3].textContent; 
                portText = portText.replace(/\s*\(Default\)$/i, ''); 

                document.getElementById('pmtaServerFormTitle').textContent = 'Edit PMTA Server';
                document.querySelector('#pmtaServerForm input[name="action"]').value = 'edit_pmta_server';
                document.getElementById('pmta_server_id_field').value = pmtaId;
                document.getElementById('pmta_name').value = pmtaName === 'N/A' ? '' : pmtaName;
                document.getElementById('ip_address').value = ipAddress;
                document.getElementById('port').value = portText;
                document.getElementById('submitPmtaServerFormBtn').textContent = 'Update PMTA Server';
                document.getElementById('submitPmtaServerFormBtn').classList.remove('bg-green-600', 'hover:bg-green-700');
                document.getElementById('submitPmtaServerFormBtn').classList.add('bg-yellow-500', 'hover:bg-yellow-600');
                document.getElementById('cancelEditPmtaServerBtn').classList.remove('hidden');
                document.getElementById('pmta_name').focus();
            });
        });
        const cancelEditBtn = document.getElementById('cancelEditPmtaServerBtn');
        if(cancelEditBtn) {
            cancelEditBtn.addEventListener('click', () => resetPmtaServerForm(entityId));
        }
        managePmtasModalContent.querySelectorAll('.delete-pmta-server-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const row = e.target.closest('tr');
                const pmtaId = row.dataset.pmtaId;
                const pmtaIdentifier = row.cells[1].textContent !== 'N/A' ? row.cells[1].textContent : row.cells[2].textContent;  
                confirmDeletePmtaServer(pmtaId, pmtaIdentifier, entityId, entityName);
            });
        });
    }

    function resetPmtaServerForm(entityId) {
        const form = document.getElementById('pmtaServerForm');
        if (!form) return;
        document.getElementById('pmtaServerFormTitle').textContent = 'Add New PMTA Server';
        form.querySelector('input[name="action"]').value = 'add_pmta_server';
        document.getElementById('pmta_server_id_field').value = '';
        form.reset(); 
        document.getElementById('port').value = '8066'; 
        form.querySelector('input[name="entity_id"]').value = entityId; 
        const submitBtn = document.getElementById('submitPmtaServerFormBtn');
        submitBtn.textContent = 'Add PMTA Server';
        submitBtn.classList.remove('bg-yellow-500', 'hover:bg-yellow-600');
        submitBtn.classList.add('bg-green-600', 'hover:bg-green-700');
        document.getElementById('cancelEditPmtaServerBtn').classList.add('hidden');
    }

    function updateSelectedPmtaCount() {
        const selectedCheckboxes = managePmtasModalContent.querySelectorAll('.pmta-select-checkbox:checked');
        const count = selectedCheckboxes.length;
        const deleteSelectedBtn = document.getElementById('deleteSelectedPmtasBtn');
        const selectedPmtaCountSpan = document.getElementById('selectedPmtaCount');

        if (deleteSelectedBtn && selectedPmtaCountSpan) {
            selectedPmtaCountSpan.textContent = count;
            if (count > 0) {
                deleteSelectedBtn.classList.remove('hidden');
                deleteSelectedBtn.classList.add('flex'); 
            } else {
                deleteSelectedBtn.classList.add('hidden');
                deleteSelectedBtn.classList.remove('flex');
            }
        }
        const selectAllCheckbox = document.getElementById('selectAllPmtasCheckbox');
        if(selectAllCheckbox) {
            const allCheckboxes = managePmtasModalContent.querySelectorAll('.pmta-select-checkbox');
            selectAllCheckbox.checked = allCheckboxes.length > 0 && count === allCheckboxes.length;
        }
    }

    function attachPmtaBulkDeleteListeners(entityId, entityName) {
        const selectAllCheckbox = document.getElementById('selectAllPmtasCheckbox');
        const pmtaListBody = document.getElementById('pmtaServersListBody');
        const deleteSelectedBtn = document.getElementById('deleteSelectedPmtasBtn');

        if (selectAllCheckbox && pmtaListBody) { // Ensure pmtaListBody exists
            selectAllCheckbox.addEventListener('change', (event) => {
                const isChecked = event.target.checked;
                pmtaListBody.querySelectorAll('.pmta-select-checkbox').forEach(cb => cb.checked = isChecked);
                updateSelectedPmtaCount();
            });
        }

        if (pmtaListBody) {
            pmtaListBody.addEventListener('change', (event) => {
                if (event.target.classList.contains('pmta-select-checkbox')) {
                    updateSelectedPmtaCount();
                }
            });
        }
        
        if (deleteSelectedBtn && pmtaListBody) { // Ensure pmtaListBody exists
            deleteSelectedBtn.addEventListener('click', () => {
                const selectedCheckboxes = pmtaListBody.querySelectorAll('.pmta-select-checkbox:checked');
                const pmtaIdsToDelete = Array.from(selectedCheckboxes).map(cb => cb.closest('tr').dataset.pmtaId);
                if (pmtaIdsToDelete.length > 0) {
                    confirmBulkDeletePmtaServers(pmtaIdsToDelete, entityId, entityName);
                } else {
                    showToast('No PMTA servers selected for deletion.', 'info');
                }
            });
        }
        updateSelectedPmtaCount(); 
    }


    // --- PMTA IFRAME DISPLAY ---
    function renderPmtaIframes() {
        pmtaDisplayContainer.innerHTML = '';
        const perPage = parseInt(iframesPerPageSelect.value); 
        const perRow = parseInt(iframesPerRowSelect.value);   
        pmtaDisplayContainer.className = 'grid gap-6'; 
        pmtaDisplayContainer.classList.add(`grid-cols-1`, `sm:grid-cols-${Math.min(perRow, 2)}`, `md:grid-cols-${Math.min(perRow, 3)}`, `lg:grid-cols-${perRow}`);

        if (currentPmtaServers.length === 0) {
            pmtaDisplayContainer.innerHTML = `<div class="col-span-full text-center py-10 text-gray-500"><i class="fas fa-server fa-3x text-gray-400 mb-3"></i><p>No PMTA servers configured for this entity.</p></div>`;
            return;
        }

        const startIndex = (currentPmtaPage - 1) * perPage;
        const endIndex = Math.min(startIndex + perPage, currentPmtaServers.length);
        const pagePmtas = currentPmtaServers.slice(startIndex, endIndex);

        pagePmtas.forEach(pmta => {
            const pmtaUrl = `http://${pmta.ip_address}:${pmta.port}`;
            const displayName = pmta.pmta_name || pmta.ip_address;
            const portDisplay = pmta.port == 8066 ? `${pmta.port}&nbsp;(Default)` : pmta.port;

            const wrapper = document.createElement('div');
            wrapper.className = 'iframe-container-wrapper'; 
            wrapper.dataset.pmtaId = pmta.id;

            const titleDiv = document.createElement('div');
            titleDiv.className = 'iframe-title'; 
            titleDiv.innerHTML = `
                <a href="${pmtaUrl}" target="_blank" rel="noopener noreferrer" title="Open in new tab">${sanitizeHTML(displayName)}</a>
                <span class="text-xs text-gray-400">Port: ${portDisplay}</span>`;
            
            const timestampSpan = document.createElement('span');
            timestampSpan.className = 'block text-xs text-gray-400 mt-1 iframe-load-timestamp';
            timestampSpan.textContent = `Loaded: ${getCurrentTimestamp()}`;
            
            // Create a container for title and timestamp to be siblings
            const headerContentDiv = document.createElement('div');
            headerContentDiv.className = 'flex-grow'; // Allow title to take space
            headerContentDiv.appendChild(titleDiv);
            headerContentDiv.appendChild(timestampSpan);

            const iframeHeaderDiv = document.createElement('div'); // Main header for iframe card
            iframeHeaderDiv.className = 'p-3 border-b border-gray-200 bg-gray-50'; // Style as needed
            iframeHeaderDiv.appendChild(headerContentDiv); // Add the title/timestamp container


            wrapper.appendChild(iframeHeaderDiv); // Add styled header to wrapper


            const iframeContentDiv = document.createElement('div');
            iframeContentDiv.className = 'iframe-content'; 

            const iframe = document.createElement('iframe');
            iframe.className = 'iframe-element'; 
            iframe.src = pmtaUrl;
            iframe.title = `PowerMTA Interface for ${sanitizeHTML(displayName)}`;
            iframe.setAttribute('loading', 'lazy'); 
            iframe.onload = () => { 
                const ts = wrapper.querySelector('.iframe-load-timestamp');
                if (ts) ts.textContent = `Loaded: ${getCurrentTimestamp()}`;
            };
            iframe.onerror = () => {
                iframeContentDiv.innerHTML = `<p class="iframe-error-message">Could not load PMTA at ${sanitizeHTML(pmtaUrl)}. Check connection & PMTA status.</p>`;
                const ts = wrapper.querySelector('.iframe-load-timestamp');
                if (ts) ts.textContent = `Failed: ${getCurrentTimestamp()}`;
                const titleLink = titleDiv.querySelector('a');
                if(titleLink) {
                    titleLink.style.textDecoration = 'line-through';
                    titleLink.style.color = '#ef4444'; 
                }
            };
            
            iframeContentDiv.appendChild(iframe);
            wrapper.appendChild(iframeContentDiv);
            pmtaDisplayContainer.appendChild(wrapper);
        });
    }
    
    function refreshAllDisplayedIframes() {
        const iframes = pmtaDisplayContainer.querySelectorAll('.iframe-element');
        if (iframes.length === 0) {
            showToast('No PMTA interfaces are currently loaded to refresh.', 'info');
            return;
        }
        let refreshedCount = 0;
        iframes.forEach(iframe => {
            const originalSrc = iframe.src;
            if (originalSrc && originalSrc !== 'about:blank') { 
                const wrapper = iframe.closest('.iframe-container-wrapper');
                const titleLink = wrapper?.querySelector('.iframe-title a');
                const errorMsg = wrapper?.querySelector('.iframe-error-message');
                const timestampSpan = wrapper?.querySelector('.iframe-load-timestamp');

                if(titleLink) {
                    titleLink.style.textDecoration = '';
                    titleLink.style.color = ''; 
                }
                if(errorMsg) errorMsg.remove(); 
                if(timestampSpan) timestampSpan.textContent = `Loading...`;


                const currentIframeSrc = iframe.src;
                iframe.src = 'about:blank'; 
                setTimeout(() => { 
                    iframe.src = currentIframeSrc; 
                }, 50); 
                refreshedCount++;
            }
        });
        if (refreshedCount > 0) {
            showToast(`Attempting to refresh ${refreshedCount} PMTA interface(s).`, 'success', 2000);
        }
    }

    async function viewPmtaServers(entityId, entityName) {
        pmtaDisplayContainer.innerHTML = `<div class="col-span-full text-center py-10"><div class="spinner"></div><p class="mt-2">Loading PMTA Servers for ${sanitizeHTML(entityName)}...</p></div>`;
        pmtaDisplayHeader.classList.remove('hidden');
        pmtaDisplayHeader.classList.add('flex');
        currentEntityNameDisplay.textContent = `Displaying PMTAs for: ${sanitizeHTML(entityName)}`;
        if (currentSelectedEntityRow) currentSelectedEntityRow.classList.remove('selected-row');
        currentSelectedEntityRow = document.querySelector(`#entitiesTableBody tr[data-entity-id="${entityId}"]`);
        if (currentSelectedEntityRow) currentSelectedEntityRow.classList.add('selected-row');
        try {
            const response = await fetch(`${GET_PMTA_SERVERS_URL}?entity_id=${entityId}`);
            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
            currentPmtaServers = await response.json();
            currentPmtaPage = 1;
            renderPmtaIframes();
            renderPmtaPagination();
            pmtaDisplayHeader.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            console.error('Error fetching PMTA servers:', error);
            pmtaDisplayContainer.innerHTML = `<div class="col-span-full text-center py-10 text-red-500">Error loading PMTA servers: ${error.message}</div>`;
            currentPmtaServers = [];
            renderPmtaPagination();
        }
    }

    function renderPmtaPagination() {
        pmtaPaginationContainer.innerHTML = '';
        const perPage = parseInt(iframesPerPageSelect.value); 
        const totalItems = currentPmtaServers.length;
        const totalPages = Math.ceil(totalItems / perPage);
        if (totalPages <= 1) return; 
        const createButton = (text, pageNum, isDisabled = false, isActive = false) => {
            const button = document.createElement('button');
            button.innerHTML = text; 
            button.dataset.page = pageNum;
            button.disabled = isDisabled;
            button.className = `px-3 py-1 sm:px-4 sm:py-2 rounded-md mx-0.5 text-xs sm:text-sm font-medium border transition-colors duration-150 ease-in-out
                ${isDisabled ? 'bg-gray-100 text-gray-400 cursor-not-allowed border-gray-200' : 'bg-white text-gray-700 hover:bg-gray-50 border-gray-300'}
                ${isActive ? '!bg-blue-600 !text-white !border-blue-600 active-page' : ''}`; 
            return button;
        };
        pmtaPaginationContainer.appendChild(createButton('&laquo; Prev', currentPmtaPage - 1, currentPmtaPage === 1));
        let startPage = Math.max(1, currentPmtaPage - 2);
        let endPage = Math.min(totalPages, currentPmtaPage + 2);
        if (currentPmtaPage <=3) endPage = Math.min(totalPages, 5); 
        if (currentPmtaPage > totalPages - 3) startPage = Math.max(1, totalPages - 4); 

        if (startPage > 1) {
            pmtaPaginationContainer.appendChild(createButton('1', 1, false, currentPmtaPage === 1));
            if (startPage > 2) pmtaPaginationContainer.appendChild(createButton('...', 0, true)); 
        }
        for (let i = startPage; i <= endPage; i++) {
            pmtaPaginationContainer.appendChild(createButton(i, i, false, i === currentPmtaPage));
        }
        if (endPage < totalPages) {
            if (endPage < totalPages - 1) pmtaPaginationContainer.appendChild(createButton('...', 0, true)); 
            pmtaPaginationContainer.appendChild(createButton(totalPages, totalPages, false, currentPmtaPage === totalPages));
        }
        pmtaPaginationContainer.appendChild(createButton('Next &raquo;', currentPmtaPage + 1, currentPmtaPage === totalPages));
    }

    function handlePmtaPaginationClick(event) {
        const button = event.target.closest('button');
        if (!button || !button.dataset.page || button.disabled) return;
        const pageNum = parseInt(button.dataset.page);
        if (pageNum === 0) return; 
        currentPmtaPage = pageNum;
        renderPmtaIframes();
        renderPmtaPagination();
    }

    // --- USER MANAGEMENT (in Modal) ---
    async function loadUserManagementModal() { 
        if (!userManagementModal || !userManagementModalContent) {
            console.error('User management modal elements NOT FOUND!'); 
            return;
        }
        userManagementModalContent.innerHTML = `<div class="modal-body text-center"><div class="spinner"></div><p class="mt-2">Loading users...</p></div>`;
        showModal(userManagementModal, userManagementModalContent);

        try {
            const usersResponse = await fetch(GET_USERS_URL); 
            if (!usersResponse.ok) throw new Error(`HTTP error! status: ${usersResponse.status}`);
            const users = await usersResponse.json();

            let usersTableRowsHtml = '';
            if (Array.isArray(users) && users.length > 0) { 
                users.forEach(user => { 
                    usersTableRowsHtml += `
                        <tr data-user-id="${user.id}">
                            <td class="px-3 py-2 border-b border-gray-200 text-sm">${sanitizeHTML(user.username)}</td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm">${sanitizeHTML(user.role)}</td>
                            <td class="px-3 py-2 border-b border-gray-200 text-sm text-center">
                                <button class="text-yellow-600 hover:text-yellow-800 p-1 edit-user-btn" title="Edit User" 
                                        data-user-id="${user.id}" 
                                        data-username="${sanitizeHTML(user.username)}" 
                                        data-user-role="${sanitizeHTML(user.role)}">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="text-red-600 hover:text-red-800 p-1 delete-user-btn" title="Delete User" 
                                        data-user-id="${user.id}" 
                                        data-username="${sanitizeHTML(user.username)}">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </td>
                        </tr>
                    `;
                });
            } else if (users.error) { 
                 usersTableRowsHtml = `<tr><td colspan="3" class="text-center py-4 text-red-500">${sanitizeHTML(users.error)}</td></tr>`;
            }
            else {
                usersTableRowsHtml = `<tr><td colspan="3" class="text-center py-4 text-gray-500">No users found.</td></tr>`;
            }
            
            const modalHtml = `
                <div class="modal-header flex justify-between items-center">
                    <h3 class="text-lg font-semibold">User Management</h3>
                    <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
                </div>
                <div class="modal-body-fixed-top p-4 border-b border-gray-200">
                    <h4 class="text-md font-semibold mb-3">Add New User</h4>
                    <form id="addNewUserForm">
                        <input type="hidden" name="action" value="add_user">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3">
                            <div>
                                <label for="new_username" class="block text-sm font-medium text-gray-700">Username:</label>
                                <input type="text" name="new_username" id="new_username" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" minlength="3">
                            </div>
                            <div>
                                <label for="new_password" class="block text-sm font-medium text-gray-700">Password:</label>
                                <input type="password" name="new_password" id="new_password" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" minlength="6">
                            </div>
                            <div>
                                <label for="new_role" class="block text-sm font-medium text-gray-700">Role:</label>
                                <select name="new_role" id="new_role" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm bg-white">
                                    <option value="viewer">Viewer</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" id="addNewUserSubmitBtn" class="px-4 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 border border-transparent rounded-md shadow-sm">Add User</button>
                        </div>
                    </form>
                </div>
                <div class="modal-body-scrollable p-4 custom-scrollbar">
                    <h4 class="text-md font-semibold mb-2">Existing Users</h4>
                    <div class="overflow-x-auto">
                        <table class="min-w-full">
                            <thead>
                                <tr>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase">Username</th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-left text-xs font-semibold text-gray-600 uppercase">Role</th>
                                    <th class="px-3 py-2 border-b-2 border-gray-200 bg-gray-50 text-center text-xs font-semibold text-gray-600 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="usersListTableBody">${usersTableRowsHtml}</tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Close</button>
                </div>
            `;
            userManagementModalContent.innerHTML = modalHtml;
            document.getElementById('addNewUserForm').addEventListener('submit', handleAddNewUserFormSubmit);
            
            userManagementModalContent.querySelectorAll('.edit-user-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const button = e.target.closest('.edit-user-btn');
                    loadEditUserModal(
                        button.dataset.userId,
                        button.dataset.username,
                        button.dataset.userRole 
                    );
                });
            });
            userManagementModalContent.querySelectorAll('.delete-user-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    const button = e.target.closest('.delete-user-btn');
                    confirmDeleteUser(button.dataset.userId, button.dataset.username);
                });
            });

        } catch (error) { 
            console.error('Error loading user management modal:', error);
            userManagementModalContent.innerHTML = `<div class="modal-body text-red-500">Error loading user data. ${error.message}</div>`;
        }
    }

    async function handleAddNewUserFormSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const submitButton = form.querySelector('button[type="submit"]'); // Or by ID if you add one
        const formData = new FormData(form);
        
        await setLoadingState(submitButton, true, "Adding User...");
        try {
            const response = await fetch(USER_MANAGEMENT_FORM_HANDLER_URL, { method: 'POST', body: formData });
            const result = await response.json();
            if (result.status === 'success') {
                showToast(result.message, 'success');
                form.reset(); 
                if (typeof IS_ADMIN !== 'undefined' && IS_ADMIN) { 
                     loadUserManagementModal(); 
                }
            } else {
                showToast(result.message || 'An error occurred while adding the user.', 'error');
            }
        } catch (error) {
            console.error('Error submitting new user form:', error);
            showToast('A network error occurred. Please try again.', 'error');
        } finally {
            await setLoadingState(submitButton, false);
        }
    }
    
    async function loadEditUserModal(userId, username, role) { 
        if (!editUserModal || !editUserModalContent) { 
            console.error("Edit user modal elements not found! Make sure the HTML for editUserModal and editUserModalContent exists in index.php.");
            return; 
        }

        const formHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">Edit User: ${sanitizeHTML(username)}</h3>
                <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <form id="editUserForm" class="modal-body custom-scrollbar">
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" value="${userId}">
                
                <div class="mb-4">
                    <label for="edit_username" class="block text-sm font-medium text-gray-700 mb-1">Username:</label>
                    <input type="text" name="edit_username" id="edit_username" value="${sanitizeHTML(username)}"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" required minlength="3">
                </div>
                
                <div class="mb-4">
                    <label for="edit_password" class="block text-sm font-medium text-gray-700 mb-1">New Password (leave blank to keep current):</label>
                    <input type="password" name="edit_password" id="edit_password"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" placeholder="Enter new password" minlength="6">
                </div>
                <div class="mb-4">
                    <label for="edit_confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password:</label>
                    <input type="password" name="edit_confirm_password" id="edit_confirm_password"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm" placeholder="Confirm new password">
                </div>
                <div class="mb-4">
                    <label for="edit_role" class="block text-sm font-medium text-gray-700 mb-1">Role:</label>
                    <select name="edit_role" id="edit_role" required class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 sm:text-sm bg-white">
                        <option value="viewer" ${role === 'viewer' ? 'selected' : ''}>Viewer</option>
                        <option value="admin" ${role === 'admin' ? 'selected' : ''}>Admin</option>
                    </select>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="submit" form="editUserForm" id="submitEditUserFormBtn" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 border border-transparent rounded-md shadow-sm">Update User</button>
            </div>
        `;
        editUserModalContent.innerHTML = formHtml;
        if (editUserModal) editUserModal.style.zIndex = '1010'; 
        showModal(editUserModal, editUserModalContent);
        document.getElementById('editUserForm').addEventListener('submit', handleEditUserFormSubmit);
    }

    async function handleEditUserFormSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const submitButton = form.querySelector('button[type="submit"]'); // Or by ID
        const formData = new FormData(form);
        
        const password = formData.get('edit_password');
        const confirmPassword = formData.get('edit_confirm_password');

        if (password && password !== confirmPassword) {
            showToast('New passwords do not match.', 'error');
            return;
        }
        if (!password) { // If password field is empty, don't send it for update
            formData.delete('edit_password'); 
            formData.delete('edit_confirm_password');
        }
        
        await setLoadingState(submitButton, true, "Updating User...");
        try {
            const response = await fetch(USER_MANAGEMENT_FORM_HANDLER_URL, { method: 'POST', body: formData });
            const result = await response.json();
            if (result.status === 'success') {
                showToast(result.message, 'success');
                hideModal(editUserModal, editUserModalContent);
                loadUserManagementModal(); 
            } else {
                showToast(result.message || 'An error occurred while updating the user.', 'error');
            }
        } catch (error) {
            console.error('Error submitting edit user form:', error);
            showToast('A network error occurred. Please try again.', 'error');
        } finally {
            await setLoadingState(submitButton, false);
        }
    }

    function confirmDeleteUser(userId, username) {
        let confirmationHtml = `
            <div class="modal-header flex justify-between items-center">
                <h3 class="text-lg font-semibold">Confirm User Deletion</h3>
                 <button type="button" class="text-gray-500 hover:text-gray-700 closeModalBtn text-2xl leading-none p-1 rounded-full focus:outline-none focus:ring-2 focus:ring-gray-400" aria-label="Close modal">&times;</button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the user "<strong>${sanitizeHTML(username)}</strong>"?</p>
                <p class="text-sm text-red-600 mt-2">This action cannot be undone. Associated entities will have their owner set to NULL.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded-md shadow-sm closeModalBtn">Cancel</button>
                <button type="button" id="confirmDeleteUserBtnFinal" class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 border border-transparent rounded-md shadow-sm">Delete User</button>
            </div>
        `;
        confirmationModalContent.innerHTML = confirmationHtml; 
        if (confirmationModal) confirmationModal.style.zIndex = '1020'; 
        showModal(confirmationModal, confirmationModalContent); 

        const finalDeleteButton = document.getElementById('confirmDeleteUserBtnFinal');
        finalDeleteButton.onclick = async () => {
            await setLoadingState(finalDeleteButton, true, "Deleting...");
            const formData = new FormData();
            formData.append('action', 'delete_user');
            formData.append('user_id', userId);
            try {
                const response = await fetch(USER_MANAGEMENT_FORM_HANDLER_URL, { method: 'POST', body: formData });
                const result = await response.json();
                if (result.status === 'success') {
                    showToast(result.message, 'success');
                    loadUserManagementModal(); 
                } else {
                    showToast(result.message || 'Error deleting user.', 'error');
                }
            } catch (error) {
                showToast('A network error occurred.', 'error');
            } finally {
               await setLoadingState(finalDeleteButton, false);
               hideModal(confirmationModal, confirmationModalContent);
            }
        };
    }

    // --- INITIALIZATION & EVENT LISTENERS ---
    displayInitialStatusMessage(); 
    if (entitiesTableBody && dashboardOverviewSection) { 
        refreshEntityData(); 
    }

    function handleEntityActionsClick(event) {
        const button = event.target.closest('button');
        if (!button) return;
        const entityRow = button.closest('tr'); 
        if (!entityRow) return;

        const entityId = entityRow.dataset.entityId || button.dataset.entityId; 
        const entityNameSpan = entityRow.querySelector('td:first-child span'); 
        const entityName = entityNameSpan ? entityNameSpan.textContent : button.dataset.entityName;
        
        if (!entityId || !entityName) {
            console.warn("Could not determine entityId or entityName from button click.", button);
            return;
        }

        if (button.classList.contains('view-pmtas-btn')) {
            viewPmtaServers(parseInt(entityId), entityName);
        } else if (button.classList.contains('manage-pmtas-btn')) {
            loadManagePmtasModal(parseInt(entityId), entityName);
        } else if (button.classList.contains('edit-entity-btn')) {
            loadEntityForm(parseInt(entityId), entityName);
        } else if (button.classList.contains('delete-entity-btn')) {
            confirmDeleteEntity(parseInt(entityId), entityName);
        }
    }
    if(entitiesTableBody) { 
        entitiesTableBody.addEventListener('click', handleEntityActionsClick);
    }

    if (addEntityBtn) { addEntityBtn.addEventListener('click', () => loadEntityForm());}
    if (userManagementBtn) { userManagementBtn.addEventListener('click', loadUserManagementModal); }
    if (refreshPmtaIframesBtn) { refreshPmtaIframesBtn.addEventListener('click', refreshAllDisplayedIframes); }
    
    document.addEventListener('click', (event) => {
        if (event.target.classList.contains('closeModalBtn') || event.target.closest('.closeModalBtn')) {
            const modalToClose = event.target.closest('.fixed.inset-0');
            if (modalToClose) {
                const contentToClose = modalToClose.querySelector('[id$="ModalContent"]'); 
                hideModal(modalToClose, contentToClose);
            }
        }
        if (event.target.matches('#entityModal') || 
            event.target.matches('#managePmtasModal') || 
            event.target.matches('#confirmationModal') || 
            event.target.matches('#userManagementModal') ||
            event.target.matches('#editUserModal') 
           ) {
             const contentToClose = event.target.querySelector('[id$="ModalContent"]');
             hideModal(event.target, contentToClose);
        }
    });

    if (pmtaPaginationContainer) {
        pmtaPaginationContainer.addEventListener('click', handlePmtaPaginationClick);
    }

    if (iframesPerPageSelect) { 
        iframesPerPageSelect.addEventListener('change', () => {
            if (currentPmtaServers.length > 0) { 
                currentPmtaPage = 1; 
                renderPmtaIframes();
                renderPmtaPagination();
            }
        });
    }

    if (iframesPerRowSelect) {
        iframesPerRowSelect.addEventListener('change', () => {
            if (currentPmtaServers.length > 0) { 
                renderPmtaIframes(); 
            }
        });
    }
});
