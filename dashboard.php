<?php
// AegisVault Dashboard Backend API
// Start output buffering early to capture any accidental/stray output
// from included files so we can return clean JSON to the frontend.
ob_start();
header('Content-Type: application/json');
session_start();

// Include required classes
require_once 'includes/Encryption.php';
require_once 'includes/Auth.php';
require_once 'includes/HashTable.php';
require_once 'includes/Trie.php';
require_once 'includes/Stack.php';
require_once 'includes/Queue.php';
require_once 'includes/ActivityLog.php';
require_once 'includes/Sorting.php';
require_once 'includes/PasswordGenerator.php';
require_once 'includes/CredentialManager.php';
// Removed Storage.php dependency - implementing direct save/load with Encryption

try {
    $REQUEST_ID = bin2hex(random_bytes(6));
} catch (Exception $e) {
    $REQUEST_ID = uniqid('req_', true);
}

function aegis_dash_log($event, array $context = []) {
    global $REQUEST_ID;
    $payload = $context;
    $payload['event'] = $event;
    $payload['session_id'] = session_id();
    $payload['request_id'] = $REQUEST_ID;
    $payload['remote_addr'] = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    if (!isset($payload['action']) && isset($_GET['action'])) {
        $payload['action'] = $_GET['action'];
    }
    error_log('[AegisVault][dashboard] ' . json_encode($payload));
}

$response = ['success' => false, 'message' => ''];

// Initialize components
$encryption = new Encryption();
if (isset($_SESSION['encryption_key'])) {
    $encryption->setKey($_SESSION['encryption_key']);
} else {
    aegis_dash_log('missing_encryption_key', ['session_vars' => array_keys($_SESSION)]);
}
$auth = new Auth($encryption);

aegis_dash_log('request_received', [
    'session_vars' => array_keys($_SESSION),
]);

// Check authentication
if (!$auth->isLoggedIn()) {
    $response['message'] = 'Not authenticated';
    aegis_dash_log('auth_failure', ['reason' => 'session_not_logged_in']);
    echo json_encode($response);
    exit;
}

// Initialize data structures
$credentials = new HashTable();
$searchTrie = new Trie();
$undoStack = new Stack(50);
$recentQueue = new Queue(20);
$activityLog = new ActivityLog(50);  // Track all activities
$passwordGenerator = new PasswordGenerator();

// Initialize credential manager with all data structures
$credentialManager = new CredentialManager($credentials, $searchTrie, $undoStack, $recentQueue, $passwordGenerator);

// Initialize user data file path
$userDataFile = $auth->getUserDataFile($auth->getCurrentUser());

aegis_dash_log('user_context', [
    'user' => $auth->getCurrentUser(),
    'data_file_exists' => file_exists($userDataFile),
]);

// Load existing data directly using encryption
loadUserData($credentialManager, $encryption, $userDataFile, $activityLog);

// Get action
$action = $_GET['action'] ?? '';
if (empty($action) && isset($_POST['action'])) {
    $action = $_POST['action'];
}

aegis_dash_log('action_resolved', ['action' => $action]);

try {
    switch ($action) {
        case 'init_manager':
            // Return a lightweight manager placeholder and stats for frontend initialization
            $response = [
                'success' => true,
                'manager' => [
                    'initialized' => true,
                    'stats' => $credentialManager->getStats()
                ]
            ];
            aegis_dash_log('init_manager_success', ['stats' => $response['manager']['stats']]);
            break;

        // 'performance' endpoint removed per site policy (internal metrics not exposed)

        case 'check_auth':
            $response = [
                'success' => true,
                'user' => $auth->getCurrentUser()
            ];
            aegis_dash_log('check_auth_success', ['user' => $response['user']]);
            break;

        case 'get_stats':
            $stats = $credentialManager->getStats();
            $response = [
                'success' => true,
                'stats' => $stats
            ];
            aegis_dash_log('get_stats', ['stats' => $stats]);
            break;

        case 'get_credentials':
            $credentialData = $credentialManager->getAllCredentials();
            $response = [
                'success' => true,
                'credentials' => $credentialData
            ];
            aegis_dash_log('get_credentials', ['count' => count($credentialData)]);
            break;

        case 'save_credential':
            $input = json_decode(file_get_contents('php://input'), true);

            if (!$input || !isset($input['service']) || !isset($input['password'])) {
                $response['message'] = 'Invalid credential data';
                break;
            }

            // Detect edit vs new: frontend includes 'original_service' when editing
            if (!empty($input['original_service'])) {
                $original = $input['original_service'];

                // Prepare updates array (exclude original_service)
                $updates = [
                    'service' => trim($input['service']),
                    'username' => trim($input['username'] ?? ''),
                    'password' => $input['password'],
                    'group' => trim($input['group'] ?? ''),
                    'notes' => trim($input['notes'] ?? ''),
                    'favorite' => isset($input['favorite']) ? (bool)$input['favorite'] : false,
                    'url' => trim($input['url'] ?? '')
                ];

                $result = $credentialManager->updateCredential($original, $updates);
                $actionType = 'edited';

            } else {
                $result = $credentialManager->addCredential(
                    trim($input['service']),
                    trim($input['username'] ?? ''),
                    $input['password'],
                    trim($input['group'] ?? ''),
                    trim($input['notes'] ?? ''),
                    trim($input['url'] ?? '')
                );
                $actionType = 'created';
            }

            // Log the activity
            $activityLog->logActivity($actionType, trim($input['service']), [
                'group' => trim($input['group'] ?? ''),
                'username' => trim($input['username'] ?? '')
            ]);

            // Save to encrypted file directly
            saveUserData($credentialManager, $encryption, $userDataFile, $activityLog);

            if ($result['success']) {
                $response = [
                    'success' => true,
                    'message' => $result['message'] ?? 'Credential saved successfully'
                ];
                aegis_dash_log('save_credential_success', [
                    'service' => $input['service'] ?? null,
                    'renamed' => !empty($input['original_service']),
                    'action' => $actionType
                ]);
            } else {
                $response = [
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to save credential'
                ];
                aegis_dash_log('save_credential_failure', [
                    'service' => $input['service'] ?? null,
                    'reason' => $result['message'] ?? 'unknown'
                ]);
            }
            break;

        case 'delete_credential':
            $input = json_decode(file_get_contents('php://input'), true);

            if (!$input || !isset($input['service'])) {
                $response['message'] = 'Service name required';
                break;
            }

            $result = $credentialManager->deleteCredential($input['service']);

            if ($result && !empty($result['success'])) {
                // Log the activity
                $activityLog->logActivity('deleted', $input['service'], []);

                // Save to encrypted file directly
                saveUserData($credentialManager, $encryption, $userDataFile, $activityLog);

                $response = [
                    'success' => true,
                    'message' => $result['message'] ?? 'Credential deleted successfully'
                ];
                aegis_dash_log('delete_credential_success', ['service' => $input['service']]);
            } else {
                $response = [
                    'success' => false,
                    'message' => $result['message'] ?? 'Credential not found'
                ];
                aegis_dash_log('delete_credential_failure', [
                    'service' => $input['service'],
                    'reason' => $result['message'] ?? 'unknown'
                ]);
            }
            break;

        case 'search':
            $query = $_GET['query'] ?? '';
            $fuzzy = isset($_GET['fuzzy']) && $_GET['fuzzy'] === 'true';

            if (empty($query)) {
                $response['message'] = 'Search query required';
                break;
            }

            $results = $credentialManager->searchCredentials($query, $fuzzy);
            $response = [
                'success' => true,
                'results' => $results
            ];
            aegis_dash_log('search', ['query' => $query, 'fuzzy' => $fuzzy, 'count' => count($results)]);
            break;

        case 'generate_password':
            $length = (int)($_GET['length'] ?? 12);
            $uppercase = isset($_GET['uppercase']) && $_GET['uppercase'] === 'true';
            $numbers = isset($_GET['numbers']) && $_GET['numbers'] === 'true';
            $symbols = isset($_GET['symbols']) && $_GET['symbols'] === 'true';
            $excludeAmbiguous = isset($_GET['exclude_ambiguous']) && $_GET['exclude_ambiguous'] === 'true';

            $password = $passwordGenerator->generate($length, $uppercase, $numbers, $symbols, $excludeAmbiguous);

            $response = [
                'success' => true,
                'password' => $password
            ];
            aegis_dash_log('generate_password', [
                'length' => $length,
                'uppercase' => $uppercase,
                'numbers' => $numbers,
                'symbols' => $symbols,
                'exclude_ambiguous' => $excludeAmbiguous
            ]);
            break;

        case 'export':
            $type = $_GET['type'] ?? 'json';

            if ($type === 'json') {
                $exportData = json_encode($credentials->toArray(), JSON_PRETTY_PRINT);
            } elseif ($type === 'csv') {
                $exportData = generateCSV($credentials->toArray());
            } else {
                $response['message'] = 'Invalid export type';
                aegis_dash_log('export_failure', ['type' => $type]);
                break;
            }

            $response = [
                'success' => true,
                'data' => $exportData
            ];
            aegis_dash_log('export_success', ['type' => $type]);
            break;

        case 'clear_data':
            $credentialManager->clearAll();

            // Clear storage file
            if (file_exists($userDataFile)) {
                unlink($userDataFile);
            }

            $response = [
                'success' => true,
                'message' => 'All data cleared'
            ];
            aegis_dash_log('clear_data_success');
            break;

        case 'get_groups':
            $groups = $credentialManager->getGroups();
            $response = [
                'success' => true,
                'groups' => $groups
            ];
            aegis_dash_log('get_groups', ['count' => count($groups)]);
            break;

        case 'get_favorites':
            $favorites = $credentialManager->getFavorites();
            $response = [
                'success' => true,
                'favorites' => $favorites
            ];
            aegis_dash_log('get_favorites', ['count' => count($favorites)]);
            break;

        case 'get_recent':
            $recent = $credentialManager->getRecentCredentials();
            $response = [
                'success' => true,
                'recent' => $recent
            ];
            aegis_dash_log('get_recent', ['count' => count($recent)]);
            break;


        case 'toggle_favorite':
            // Toggle favorite status for a credential
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input || !isset($input['service'])) {
                $response['message'] = 'Service name required';
                break;
            }

            $result = $credentialManager->toggleFavorite($input['service']);
            if ($result['success']) {
                // Determine if favorited or unfavorited
                $credential = $credentialManager->getCredential($input['service']);
                $actionType = isset($credential['favorite']) && $credential['favorite'] ? 'favorited' : 'unfavorited';

                // Log the activity
                $activityLog->logActivity($actionType, $input['service'], []);

                // persist changes
                saveUserData($credentialManager, $encryption, $userDataFile, $activityLog);
                $response = [
                    'success' => true,
                    'message' => 'Favorite status updated'
                ];
                aegis_dash_log('toggle_favorite_success', [
                    'service' => $input['service'],
                    'action' => $actionType
                ]);
            } else {
                $response = [
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to update favorite status'
                ];
                aegis_dash_log('toggle_favorite_failure', [
                    'service' => $input['service'],
                    'reason' => $result['message'] ?? 'unknown'
                ]);
            }
            break;
        
        case 'record_access':
            // Record that a credential was accessed (updates accessCount and lastAccessed)
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input || !isset($input['service'])) {
                $response['message'] = 'Service name required';
                break;
            }

            $service = $input['service'];
            $credential = $credentialManager->getCredential($service);
            if ($credential) {
                // Log access activity
                $activityLog->logActivity('accessed', $service, []);

                // Persist updated access metadata and report persistence result
                $persisted = saveUserData($credentialManager, $encryption, $userDataFile, $activityLog);
                // Ensure service key is present in returned credential
                if (!isset($credential['service'])) $credential['service'] = $service;
                $response = [ 'success' => true, 'credential' => $credential, 'persisted' => $persisted ];
                aegis_dash_log('record_access_success', ['service' => $service, 'persisted' => $persisted]);
            } else {
                $response = [ 'success' => false, 'message' => 'Credential not found' ];
                aegis_dash_log('record_access_failure', ['service' => $service]);
            }
            break;

        case 'record_copy':
            // Record that a password/username was copied
            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input || !isset($input['service'])) {
                $response['message'] = 'Service name required';
                break;
            }

            $copyType = $input['copyType'] ?? 'password'; // 'password', 'username', or 'url'
            $activityLog->logActivity('copied', $input['service'], ['copyType' => $copyType]);
            saveUserData($credentialManager, $encryption, $userDataFile, $activityLog);

            $response = ['success' => true, 'message' => 'Copy action recorded'];
            aegis_dash_log('record_copy', ['service' => $input['service'], 'type' => $copyType]);
            break;
            
        case 'get_activities':
            // Get recent activities for display
            $limit = (int)($_GET['limit'] ?? 15);
            $activities = $activityLog->getRecentActivities($limit);
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'count' => count($activities)
            ];
            aegis_dash_log('get_activities', ['count' => count($activities), 'limit' => $limit]);
            break;
            
        case 'undo_delete':
            $result = $credentialManager->undoLastDelete();
            
            if ($result) {
                saveUserData($credentialManager, $encryption, $userDataFile);
                $response = [
                    'success' => true,
                    'message' => 'Successfully restored deleted credential'
                ];
                aegis_dash_log('undo_delete_success');
            } else {
                $response = [
                    'success' => false,
                    'message' => 'No recent deletion to undo'
                ];
                aegis_dash_log('undo_delete_failure');
            }
            break;

        default:
            $response['message'] = 'Invalid action';
            aegis_dash_log('invalid_action', ['action' => $action]);
    }

} catch (Exception $e) {
    error_log('Dashboard API error: ' . $e->getMessage());
    $response['message'] = 'An error occurred: ' . $e->getMessage();
    aegis_dash_log('exception', ['message' => $e->getMessage()]);
}

// Helper functions for CSV export
function generateCSV($credentials) {
    $csv = "Service,Username,Group,URL,Favorite,Date Added\n";

    foreach ($credentials as $service => $credential) {
        $csv .= sprintf(
            "%s,%s,%s,%s,%s,%s\n",
            $service,
            $credential['username'] ?? '',
            $credential['group'] ?? '',
            $credential['url'] ?? '',
            $credential['favorite'] ? 'Yes' : 'No',
            date('Y-m-d H:i:s', $credential['dateAdded'] ?? time())
        );
    }

    return $csv;
}

// Helper functions for direct save/load without Storage.php
function saveUserData($credentialManager, $encryption, $dataFile, $activityLog = null) {
    // Use exportCredentials() to get raw credentials (keeps keys intact)
    $export = method_exists($credentialManager, 'exportCredentials') ? $credentialManager->exportCredentials() : null;

    $credentialsData = [];
    if ($export && isset($export['credentials'])) {
        $credentialsData = $export['credentials'];
    } elseif (method_exists($credentialManager, 'getCredentialsHashTable')) {
        $ht = $credentialManager->getCredentialsHashTable();
        if (method_exists($ht, 'toArray')) {
            $credentialsData = $ht->toArray();
        }
    }

    $data = [
        'credentials' => $credentialsData,
        'searchTrie' => $credentialManager->getSearchTrieData(),
        'recentQueue' => $credentialManager->getRecentQueueData(),
        'activityLog' => $activityLog ? $activityLog->serialize() : [],
        'timestamp' => time()
    ];

    $jsonData = json_encode($data);
    if ($jsonData === false) {
        error_log("Failed to encode data to JSON");
        return false;
    }

    $encryptedData = $encryption->encrypt($jsonData);
    if (!$encryptedData) {
        error_log("Failed to encrypt data");
        return false;
    }

    // Ensure directory exists and is writable
    $dir = dirname($dataFile);
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0755, true)) {
            error_log("Failed to create data directory: " . $dir);
            return false;
        }
    }

    $result = file_put_contents($dataFile, $encryptedData);
    if ($result === false) {
        error_log("Failed to write data to file: " . $dataFile);
        return false;
    }

    return true;
}

function loadUserData($credentialManager, $encryption, $dataFile, $activityLog = null) {
    if (!file_exists($dataFile)) {
        return;
    }

    $encryptedData = file_get_contents($dataFile);
    if (!$encryptedData) {
        return;
    }

    $jsonData = $encryption->decrypt($encryptedData);
    if (!$jsonData) {
        // Handle decryption failure - could be wrong key or corrupted data
        error_log("Failed to decrypt data file: " . $dataFile);
        $backupName = $dataFile . '.corrupt-' . date('Ymd-His');
        if (@rename($dataFile, $backupName)) {
            error_log("Backed up unreadable vault to: " . $backupName);
        } else {
            error_log("Unable to move unreadable vault; leaving file in place for manual inspection");
        }
        return;
    }

    $data = json_decode($jsonData, true);
    if (!$data) {
        error_log("Failed to decode JSON data from: " . $dataFile);
        return;
    }

    $credentialManager->importData($data);

    // Load activity log if provided
    if ($activityLog && isset($data['activityLog'])) {
        $activityLog->deserialize($data['activityLog']);
    }
}

// Clean any accidental output captured in the buffer and return clean JSON
if (ob_get_length() !== false) {
    // Discard any buffered output (warnings, stray whitespace, etc.)
    @ob_end_clean();
}
echo json_encode($response);
exit;
?> 