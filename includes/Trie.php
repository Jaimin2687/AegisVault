<?php
/**
 * SimpleTrie - Lightweight fallback for prefix and fuzzy search
 *
 * Replacement for the original Trie-based implementation. This class preserves
 * the public API used by the rest of the codebase (insert, delete, update,
 * startsWith, fuzzySearch, serialize, deserialize, getSize, clear). It stores
 * words in a lower-cased associative array and performs linear scans for
 * prefix/fuzzy matching. This simplifies the project while keeping
 * compatibility.
 */

class Trie {
    /** @var array Map of lowercase word => list of entries */
    private $map;

    public function __construct() {
        $this->map = [];
    }

    public function insert($word, $data) {
        if ($word === null) return;
        $key = mb_strtolower((string)$word);
        if (!isset($this->map[$key])) $this->map[$key] = [];
        // store the data as-is; allow duplicates
        $this->map[$key][] = $data;
    }

    public function delete($word) {
        $key = mb_strtolower((string)$word);
        if (isset($this->map[$key])) unset($this->map[$key]);
    }

    public function update($oldWord, $newWord, $data) {
        // best-effort: remove old and insert new
        $this->delete($oldWord);
        $this->insert($newWord, $data);
    }

    public function startsWith($prefix) {
        $p = mb_strtolower((string)$prefix);
        if ($p === '') return [];
        $results = [];
        foreach ($this->map as $k => $list) {
            if (mb_substr($k, 0, mb_strlen($p)) === $p) {
                foreach ($list as $entry) $results[] = $entry;
            }
        }
        return $results;
    }

    public function fuzzySearch($query, $maxEdits = 1) {
        $q = mb_strtolower((string)$query);
        $results = [];
        if ($q === '') return $results;
        foreach ($this->map as $k => $list) {
            // use PHP levenshtein for a simple fuzzy match; for multibyte
            // strings this is byte-based but acceptable for most ASCII service
            // names used in this project. We check both prefix and levenshtein.
            if (mb_substr($k, 0, mb_strlen($q)) === $q) {
                foreach ($list as $entry) $results[] = $entry;
                continue;
            }
            // levenshtein expects strings; convert to ASCII fallback
            $dist = levenshtein($q, $k);
            if ($dist <= (int)$maxEdits) {
                foreach ($list as $entry) $results[] = $entry;
            }
        }
        return $results;
    }

    public function serialize() {
        return $this->map;
    }

    public function deserialize($data) {
        if (is_array($data)) $this->map = $data; else $this->map = [];
    }

    public function getSize() {
        return count($this->map);
    }

    public function clear() {
        $this->map = [];
    }

    // helper
    public function getAllWords() {
        return array_keys($this->map);
    }

    public function isEmpty() {
        return empty($this->map);
    }
}

