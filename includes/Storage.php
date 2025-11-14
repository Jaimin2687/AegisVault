<?php

require_once 'Encryption.php';

class Storage {
    private $encryption;
    private $dataFile;

    public function __construct($encryption, $dataFile = null) {
        $this->encryption = $encryption;
        $this->dataFile = $dataFile ?: __DIR__ . '/../data/vault.enc';

        $dataDir = dirname($this->dataFile);
        if (!file_exists($dataDir)) {
            mkdir($dataDir, 0755, true);
        }
    }

    public function saveData($credentials, $searchTrie, $recentQueue) {
        $data = [
            'credentials' => $credentials->toArray(),
            'searchTrie' => $searchTrie->serialize(),
            'recentQueue' => $recentQueue->toArray(),
            'timestamp' => time()
        ];

        $jsonData = json_encode($data);
        if ($jsonData === false) {
            error_log("Failed to encode data to JSON");
            return false;
        }

        $encryptedData = $this->encryption->encrypt($jsonData);
        if (!$encryptedData) {
            error_log("Failed to encrypt data");
            return false;
        }

        $result = file_put_contents($this->dataFile, $encryptedData);
        if ($result === false) {
            error_log("Failed to write data to file: " . $this->dataFile);
            return false;
        }

        return true;
    }

    public function loadData(&$credentials, &$searchTrie, &$recentQueue) {
        if (!file_exists($this->dataFile)) {
            return;
        }

        $encryptedData = file_get_contents($this->dataFile);
        if (!$encryptedData) {
            return;
        }

        $jsonData = $this->encryption->decrypt($encryptedData);
        if (!$jsonData) {
            // Handle decryption failure - could be wrong key or corrupted data
            error_log("Failed to decrypt data file: " . $this->dataFile);
            return;
        }

        $data = json_decode($jsonData, true);
        if (!$data) {
            error_log("Failed to decode JSON data from: " . $this->dataFile);
            return;
        }

        // Load credentials into HashTable
        foreach ($data['credentials'] ?? [] as $key => $value) {
            $credentials->insert($key, $value);
        }

        // Load search trie
        if (isset($data['searchTrie'])) {
            $searchTrie->deserialize($data['searchTrie']);
        }

        // Load recent queue
        foreach ($data['recentQueue'] ?? [] as $item) {
            $recentQueue->enqueue($item);
        }
    }

    public function exportData() {
        if (!file_exists($this->dataFile)) {
            return null;
        }

        return file_get_contents($this->dataFile);
    }

    public function importData($encryptedData) {
        file_put_contents($this->dataFile, $encryptedData);
    }
}
