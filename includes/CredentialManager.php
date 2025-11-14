<?php

require_once 'HashTable.php';
require_once 'Trie.php';
require_once 'Stack.php';
require_once 'Queue.php';
require_once 'Sorting.php';
require_once 'PasswordGenerator.php';

/**
 * CredentialManager - Pure Data Structure Manager for CRUD Operations
 * Orchestrates all data structures for credential management
 * Provides high-level API for all credential operations
 */
class CredentialManager {
    private $credentials;      // HashTable for O(1) access
    private $searchTrie;       // Trie for O(m) prefix search
    private $undoStack;        // Stack for undo operations
    private $recentQueue;      // Queue for recent items tracking
    private $passwordGenerator; // Password generation and analysis
    private $operationLog;     // Track all operations

    /**
     * Allow dependency injection of data-structures so callers (like dashboard.php)
     * can pass pre-initialized instances (and so saving/loading works correctly).
     */
    public function __construct($credentials = null, $searchTrie = null, $undoStack = null, $recentQueue = null, $passwordGenerator = null) {
        $this->credentials = $credentials ?: new HashTable();
        $this->searchTrie = $searchTrie ?: new Trie();
        $this->undoStack = $undoStack ?: new Stack(50); // Max 50 undo operations
        $this->recentQueue = $recentQueue ?: new Queue(20); // Max 20 recent items
        $this->passwordGenerator = $passwordGenerator ?: new PasswordGenerator();
        $this->operationLog = [];
    }

    /**
     * Create/Add new credential - O(1) hash + O(m) trie
     */
    public function addCredential($service, $username, $password, $group = '', $notes = '', $url = '') {
        $service = trim($service);
        $username = trim((string)$username);
        $group = trim((string)$group);
        $notes = trim((string)$notes);
        $url = trim((string)$url);

        // Validate input
        if (empty($service) || empty($password)) {
            return ['success' => false, 'message' => 'Service name and password are required'];
        }

        // Check for duplicate service
        if ($this->credentials->contains($service)) {
            return ['success' => false, 'message' => 'Service already exists'];
        }

        $credential = [
            'service' => $service,
            'username' => $username,
            'password' => $password,
            'group' => $group,
            'notes' => $notes,
            'url' => $url,
            'dateAdded' => time(),
            'lastModified' => time(),
            'favorite' => false,
            'accessCount' => 0,
            'lastAccessed' => null,
            'tags' => []
        ];

        $this->credentials->insert($service, $credential);
        $this->searchTrie->insert($service, $credential);

        $this->logOperation('create', $service, $credential);

        return ['success' => true, 'message' => 'Credential added successfully'];
    }

    /**
     * Read/Get credential - O(1)
     */
    public function getCredential($service) {
        $credential = $this->credentials->get($service);
        if ($credential) {
            // Update access statistics
            $credential['accessCount']++;
            $credential['lastAccessed'] = time();
            $this->credentials->update($service, $credential);
            $this->recentQueue->enqueue($service);
        }
        return $credential;
    }

    /**
     * Update credential - O(1)
     */
    public function updateCredential($service, $updates) {
        $credential = $this->credentials->get($service);
        if (!$credential) {
            return ['success' => false, 'message' => 'Credential not found'];
        }

        // Store old data for undo
        $oldCredential = $credential;
        // If the service name is being changed (rename), handle key move and uniqueness
        if (isset($updates['service']) && $updates['service'] !== $service) {
            $newService = $updates['service'];

            // Prevent rename collision
            if ($this->credentials->contains($newService)) {
                return ['success' => false, 'message' => 'Service already exists'];
            }

            // Build new credential entry
            $newCredential = array_merge($credential, $updates);
            $newCredential['service'] = $newService;
            $newCredential['lastModified'] = time();

            // Remove old key and insert new key in hash table
            $this->credentials->remove($service);
            $this->credentials->insert($newService, $newCredential);

            // Update trie: remove old word and insert new one
            if (method_exists($this->searchTrie, 'delete')) {
                $this->searchTrie->delete($service);
            }
            if (method_exists($this->searchTrie, 'insert')) {
                $this->searchTrie->insert($newService, $newCredential);
            }

            $this->logOperation('rename', $service, $newCredential, $oldCredential);

            return ['success' => true, 'message' => 'Credential renamed and updated successfully'];
        }

        // Normal update (no service rename)
        $credential = array_merge($credential, $updates);
        $credential['lastModified'] = time();

        $this->credentials->update($service, $credential);

        // Update trie with new data if available
        if (method_exists($this->searchTrie, 'update')) {
            $this->searchTrie->update($service, $service, $credential);
        } else {
            // Fallback: delete and re-insert
            if (method_exists($this->searchTrie, 'delete')) {
                $this->searchTrie->delete($service);
            }
            if (method_exists($this->searchTrie, 'insert')) {
                $this->searchTrie->insert($service, $credential);
            }
        }

        $this->logOperation('update', $service, $credential, $oldCredential);

        return ['success' => true, 'message' => 'Credential updated successfully'];
    }

    /**
     * Delete credential - O(1) hash + O(m) trie
     */
    public function deleteCredential($service) {
        $credential = $this->credentials->get($service);
        if (!$credential) {
            return ['success' => false, 'message' => 'Credential not found'];
        }

        // Push to undo stack
        $this->undoStack->push([
            'action' => 'delete',
            'service' => $service,
            'data' => $credential,
            'timestamp' => time()
        ]);

        $this->credentials->remove($service);
        $this->searchTrie->delete($service);

        $this->logOperation('delete', $service, null, $credential);

        return ['success' => true, 'message' => 'Credential deleted successfully'];
    }

    /**
     * Undo last operation - O(1)
     */
    public function undo() {
        $action = $this->undoStack->pop();
        if (!$action) {
            return ['success' => false, 'message' => 'No operations to undo'];
        }

        if ($action['action'] === 'delete') {
            $this->credentials->insert($action['service'], $action['data']);
            $this->searchTrie->insert($action['service'], $action['data']);
            $this->logOperation('undo', $action['service'], $action['data']);
            return ['success' => true, 'message' => 'Delete operation undone'];
        }

        return ['success' => false, 'message' => 'Cannot undo this operation'];
    }

    /**
     * Search credentials using trie - O(m) where m is query length
     */
    public function searchCredentials($query, $limit = null) {
        // Backwards-compatible signature: if $limit is boolean, interpret as fuzzy flag
        $fuzzy = false;
        if (is_bool($limit)) {
            $fuzzy = $limit;
            $limit = null;
        }

        if (empty($query)) {
            $all = $this->getAllCredentials();
            return $limit ? array_slice($all, 0, $limit) : $all;
        }

        $results = $this->searchTrie->startsWith($query);
        $credentials = [];

        foreach ($results as $result) {
            // include the service name for frontend expectations
            $credentials[] = array_merge(['service' => $result['word']], (array)$result['data']);
        }

        // If fuzzy requested or no exact matches, try fuzzy search
        if ($fuzzy || empty($credentials)) {
            $fuzzyResults = $this->searchTrie->fuzzySearch($query, 1);
            foreach ($fuzzyResults as $result) {
                $credentials[] = array_merge(['service' => $result['word']], (array)$result['data']);
            }
        }

        if ($limit) {
            $credentials = array_slice($credentials, 0, $limit);
        }

        return $credentials;
    }

    /* ----- Helper methods used by dashboard.php save/load/export ----- */
    // Return search trie in a serializable form
    public function getSearchTrieData() {
        if (method_exists($this->searchTrie, 'serialize')) {
            return $this->searchTrie->serialize();
        }
        return null;
    }

    // Return recent queue data in serializable form
    public function getRecentQueueData() {
        if (method_exists($this->recentQueue, 'toArray')) {
            return $this->recentQueue->toArray();
        }
        return [];
    }

    // Import data saved by saveUserData/loadUserData in dashboard.php
    public function importData($data) {
        if (isset($data['credentials']) && is_array($data['credentials'])) {
            foreach ($data['credentials'] as $service => $credential) {
                // Insert into hash table and trie
                $this->credentials->insert($service, $credential);
                if (method_exists($this->searchTrie, 'insert')) {
                    $this->searchTrie->insert($service, $credential);
                }
            }
        }

        if (isset($data['searchTrie']) && method_exists($this->searchTrie, 'deserialize')) {
            $this->searchTrie->deserialize($data['searchTrie']);
        }

        if (isset($data['recentQueue']) && is_array($data['recentQueue'])) {
            if (method_exists($this->recentQueue, 'deserialize')) {
                $this->recentQueue->deserialize($data['recentQueue']);
            } else {
                // fallback: enqueue items
                foreach ($data['recentQueue'] as $item) {
                    $this->recentQueue->enqueue($item);
                }
            }
        }
    }

    public function getGroups() {
        $all = $this->credentials->toArray();
        $groups = [];
        foreach ($all as $service => $cred) {
            if (!empty($cred['group'])) {
                $groups[$cred['group']] = ($groups[$cred['group']] ?? 0) + 1;
            }
        }
        return array_keys($groups);
    }

    public function getFavorites() {
        return $this->getFavoriteCredentials();
    }

    /**
     * Get all credentials with sorting - O(n log n)
     */
    public function getAllCredentials($sortBy = 'service', $algorithm = 'quick') {
        $credentials = $this->credentials->toArray();
        return Sorting::sortCredentials($credentials, $sortBy, $algorithm);
    }

    /**
     * Get credentials by group - O(n)
     */
    public function getCredentialsByGroup($group) {
        return $this->credentials->getAllByGroup($group);
    }

    /**
     * Get favorite credentials - O(n)
     */
    public function getFavoriteCredentials() {
        return $this->credentials->getFavorites();
    }

    /**
     * Toggle favorite status - O(1)
     */
    public function toggleFavorite($service) {
        $credential = $this->credentials->get($service);
        if (!$credential) {
            return ['success' => false, 'message' => 'Credential not found'];
        }

        $credential['favorite'] = !$credential['favorite'];
        $credential['lastModified'] = time();

        $this->credentials->update($service, $credential);

        $this->logOperation('favorite', $service, ['favorite' => $credential['favorite']]);

        return ['success' => true, 'message' => 'Favorite status updated'];
    }

    /**
     * Get recent credentials - O(k) where k is limit
     */
    public function getRecentCredentials($limit = 10) {
        $recentServices = $this->recentQueue->getRecent($limit);
        $credentials = [];

        foreach ($recentServices as $service) {
            $credential = $this->credentials->get($service);
            if ($credential) {
                // include the service name to match frontend expectations
                $credentials[] = array_merge(['service' => $service], (array)$credential);
            }
        }

        return $credentials;
    }

    /**
     * Mark credential as recently accessed
     */
    public function markAsRecent($service) {
        if ($this->credentials->contains($service)) {
            $this->recentQueue->enqueue($service);
            return true;
        }
        return false;
    }

    /**
     * Generate secure password
     */
    public function generatePassword($length = 12, $options = []) {
        return $this->passwordGenerator->generate(
            $length,
            $options['uppercase'] ?? true,
            $options['numbers'] ?? true,
            $options['symbols'] ?? true,
            $options['excludeAmbiguous'] ?? false
        );
    }

    /**
     * Check password strength
     */
    public function checkPasswordStrength($password) {
        return $this->passwordGenerator->checkStrength($password);
    }

    /**
     * Add tag to credential
     */
    public function addTag($service, $tag) {
        $credential = $this->credentials->get($service);
        if (!$credential) {
            return ['success' => false, 'message' => 'Credential not found'];
        }

        if (!in_array($tag, $credential['tags'])) {
            $credential['tags'][] = $tag;
            $credential['lastModified'] = time();
            $this->credentials->update($service, $credential);
            return ['success' => true, 'message' => 'Tag added successfully'];
        }

        return ['success' => false, 'message' => 'Tag already exists'];
    }

    /**
     * Remove tag from credential
     */
    public function removeTag($service, $tag) {
        $credential = $this->credentials->get($service);
        if (!$credential) {
            return ['success' => false, 'message' => 'Credential not found'];
        }

        $index = array_search($tag, $credential['tags']);
        if ($index !== false) {
            unset($credential['tags'][$index]);
            $credential['tags'] = array_values($credential['tags']);
            $credential['lastModified'] = time();
            $this->credentials->update($service, $credential);
            return ['success' => true, 'message' => 'Tag removed successfully'];
        }

        return ['success' => false, 'message' => 'Tag not found'];
    }

    /**
     * Get credentials by tag
     */
    public function getCredentialsByTag($tag) {
        $allCredentials = $this->credentials->toArray();
        $taggedCredentials = [];

        foreach ($allCredentials as $service => $credential) {
            if (in_array($tag, $credential['tags'])) {
                $taggedCredentials[$service] = $credential;
            }
        }

        return $taggedCredentials;
    }

    /**
     * Get statistics about credentials
     */
    public function getStats() {
        $allCredentials = $this->credentials->toArray();
        $stats = [
            'total' => count($allCredentials),
            'favorites' => 0,
            'groups' => [],
            'recent' => $this->recentQueue->getSize(),
            'undo_available' => !$this->undoStack->isEmpty(),
            'search_trie_size' => $this->searchTrie->getSize(),
            'tags' => []
        ];

        foreach ($allCredentials as $credential) {
            if ($credential['favorite']) {
                $stats['favorites']++;
            }
            if (!empty($credential['group'])) {
                $stats['groups'][$credential['group']] = ($stats['groups'][$credential['group']] ?? 0) + 1;
            }
            if (!empty($credential['tags'])) {
                foreach ($credential['tags'] as $tag) {
                    $stats['tags'][$tag] = ($stats['tags'][$tag] ?? 0) + 1;
                }
            }
        }

        return $stats;
    }

    /**
     * Export credentials for backup
     */
    public function exportCredentials() {
        return [
            'credentials' => $this->credentials->toArray(),
            'searchTrie' => $this->searchTrie->serialize(),
            'recentQueue' => $this->recentQueue->serialize(),
            'exported_at' => time(),
            'version' => '1.0'
        ];
    }

    /**
     * Import credentials from backup
     */
    public function importCredentials($data) {
        if (!isset($data['credentials'])) {
            return ['success' => false, 'message' => 'Invalid import data'];
        }

        $imported = 0;
        $skipped = 0;

        foreach ($data['credentials'] as $service => $credential) {
            if (!$this->credentials->contains($service)) {
                $this->credentials->insert($service, $credential);
                $this->searchTrie->insert($service, $credential);
                $imported++;
            } else {
                $skipped++;
            }
        }

        // Restore recent queue if available
        if (isset($data['recentQueue'])) {
            $this->recentQueue->deserialize($data['recentQueue']);
        }

        return [
            'success' => true,
            'message' => "Import completed: $imported imported, $skipped skipped"
        ];
    }

    /**
     * Clear all data
     */
    public function clearAll() {
        $this->credentials->clear();
        $this->searchTrie->clear();
        $this->undoStack->clear();
        $this->recentQueue->clear();
        $this->operationLog = [];

        return ['success' => true, 'message' => 'All data cleared'];
    }

    /**
     * Get operation history
     */
    public function getOperationHistory($limit = 20) {
        return array_slice(array_reverse($this->operationLog), 0, $limit);
    }

    /**
     * Log operation for audit trail
     */
    private function logOperation($action, $service, $newData = null, $oldData = null) {
        $this->operationLog[] = [
            'action' => $action,
            'service' => $service,
            'timestamp' => time(),
            'new_data' => $newData,
            'old_data' => $oldData
        ];

        // Keep only last 100 operations
        if (count($this->operationLog) > 100) {
            array_shift($this->operationLog);
        }
    }

    /**
     * Get data structure performance metrics
     */
    public function getPerformanceMetrics() {
        return [
            'hash_table' => [
                'size' => $this->credentials->getCount(),
                'load_factor' => $this->credentials->getLoadFactor()
            ],
            'search_trie' => [
                'size' => $this->searchTrie->getSize()
            ],
            'undo_stack' => $this->undoStack->getStats(),
            'recent_queue' => $this->recentQueue->getStats()
        ];
    }

    // Legacy methods for backward compatibility
    public function getCredentialsHashTable() {
        return $this->credentials;
    }

    public function getSearchTrie() {
        return $this->searchTrie;
    }

    public function getRecentQueue() {
        return $this->recentQueue;
    }

    public function undoLastDelete() {
        return $this->undo()['success'] ?? false;
    }

    public function getSearchHistory($limit = 10) {
        // This would need a search history queue, but for now return empty
        return [];
    }
}
