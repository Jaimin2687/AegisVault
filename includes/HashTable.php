<?php



class HashTable {
    private $table;
    private $size;
    private $count;

    public function __construct($size = 1000) {
        $this->table = array_fill(0, $size, null);
        $this->size = $size;
        $this->count = 0;
    }

    /**
     * Hash function using polynomial rolling hash
     */
    private function hash($key) {
        $hash = 0;
        $key = (string)$key;
        $prime = 31; // Small prime for better distribution

        for ($i = 0; $i < strlen($key); $i++) {
            $hash = ($hash * $prime + ord($key[$i])) % $this->size;
        }
        return $hash;
    }

    /**
     * Create/Insert operation - O(1) average case
     */
    public function insert($key, $value) {
        $index = $this->hash($key);

        if ($this->table[$index] === null) {
            $this->table[$index] = [];
        }

        $isNew = !isset($this->table[$index][$key]);
        $this->table[$index][$key] = $value;

        if ($isNew) {
            $this->count++;
        }

        return true;
    }

    /**
     * Read operation - O(1) average case
     */
    public function get($key) {
        $index = $this->hash($key);

        if ($this->table[$index] !== null && isset($this->table[$index][$key])) {
            return $this->table[$index][$key];
        }
        return null;
    }

    /**
     * Delete operation - O(1) average case
     */
    public function remove($key) {
        $index = $this->hash($key);

        if ($this->table[$index] !== null && isset($this->table[$index][$key])) {
            $value = $this->table[$index][$key];
            unset($this->table[$index][$key]);
            $this->count--;

            if (empty($this->table[$index])) {
                $this->table[$index] = null;
            }
            return $value;
        }
        return null;
    }

    /**
     * Check if key exists - O(1) average case
     */
    public function contains($key) {
        return $this->get($key) !== null;
    }

    /**
     * Update operation - O(1) average case
     */
    public function update($key, $value) {
        if ($this->contains($key)) {
            $this->insert($key, $value);
            return true;
        }
        return false;
    }

    /**
     * Get all keys - O(n) where n is number of elements
     */
    public function keys() {
        $keys = [];
        for ($i = 0; $i < $this->size; $i++) {
            if ($this->table[$i] !== null) {
                $keys = array_merge($keys, array_keys($this->table[$i]));
            }
        }
        return $keys;
    }

    /**
     * Get all values as array - O(n)
     */
    public function toArray() {
        $result = [];
        $keys = $this->keys();
        foreach ($keys as $key) {
            $result[$key] = $this->get($key);
        }
        return $result;
    }

    /**
     * Get all elements by group - O(n)
     */
    public function getAllByGroup($group) {
        $result = [];
        $keys = $this->keys();
        foreach ($keys as $key) {
            $credential = $this->get($key);
            if (isset($credential['group']) && $credential['group'] === $group) {
                $result[$key] = $credential;
            }
        }
        return $result;
    }

    /**
     * Get favorite credentials - O(n)
     */
    public function getFavorites() {
        $result = [];
        $keys = $this->keys();
        foreach ($keys as $key) {
            $credential = $this->get($key);
            if (isset($credential['favorite']) && $credential['favorite']) {
                $result[$key] = $credential;
            }
        }
        return $result;
    }

    /**
     * Get total count of elements
     */
    public function getCount() {
        return $this->count;
    }

    /**
     * Check if hash table is empty
     */
    public function isEmpty() {
        return $this->count === 0;
    }

    /**
     * Clear all elements
     */
    public function clear() {
        $this->table = array_fill(0, $this->size, null);
        $this->count = 0;
    }

    /**
     * Get load factor for performance monitoring
     */
    public function getLoadFactor() {
        return $this->count / $this->size;
    }

    /**
     * Resize hash table when load factor is high (for future enhancement)
     */
    public function resize($newSize) {
        $oldTable = $this->toArray();
        $this->table = array_fill(0, $newSize, null);
        $this->size = $newSize;
        $this->count = 0;

        foreach ($oldTable as $key => $value) {
            $this->insert($key, $value);
        }
    }
}
