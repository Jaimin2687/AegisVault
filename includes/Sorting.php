<?php

/**
 * Sorting - Pure Data Structure for Various Sorting Algorithms
 * Implements multiple sorting algorithms for credential organization
 * Used for sorting credentials by different criteria
 */
class Sorting {

    /**
     * QuickSort implementation - O(n log n) average case
     * Efficient for large datasets, in-place sorting
     */
    public static function quickSort(&$arr, $low = null, $high = null, $comparator = null) {
        if ($low === null) $low = 0;
        if ($high === null) $high = count($arr) - 1;
        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        if ($low < $high) {
            $pi = self::partition($arr, $low, $high, $comparator);
            self::quickSort($arr, $low, $pi - 1, $comparator);
            self::quickSort($arr, $pi + 1, $high, $comparator);
        }
    }

    private static function partition(&$arr, $low, $high, $comparator) {
        $pivot = $arr[$high];
        $i = $low - 1;

        for ($j = $low; $j < $high; $j++) {
            if (call_user_func($comparator, $arr[$j], $pivot) <= 0) {
                $i++;
                self::swap($arr, $i, $j);
            }
        }
        self::swap($arr, $i + 1, $high);
        return $i + 1;
    }

    /**
     * MergeSort implementation - O(n log n) worst case
     * Stable sorting algorithm, good for linked data
     */
    public static function mergeSort(&$arr, $comparator = null) {
        if (count($arr) <= 1) {
            return;
        }

        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        $mid = floor(count($arr) / 2);
        $left = array_slice($arr, 0, $mid);
        $right = array_slice($arr, $mid);

        self::mergeSort($left, $comparator);
        self::mergeSort($right, $comparator);

        self::merge($arr, $left, $right, $comparator);
    }

    private static function merge(&$arr, $left, $right, $comparator) {
        $i = $j = $k = 0;

        while ($i < count($left) && $j < count($right)) {
            if (call_user_func($comparator, $left[$i], $right[$j]) <= 0) {
                $arr[$k++] = $left[$i++];
            } else {
                $arr[$k++] = $right[$j++];
            }
        }

        while ($i < count($left)) {
            $arr[$k++] = $left[$i++];
        }

        while ($j < count($right)) {
            $arr[$k++] = $right[$j++];
        }
    }

    /**
     * Bubble Sort - O(n^2) worst case
     * Simple implementation, good for small datasets
     */
    public static function bubbleSort(&$arr, $comparator = null) {
        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        $n = count($arr);
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = 0; $j < $n - $i - 1; $j++) {
                if (call_user_func($comparator, $arr[$j], $arr[$j + 1]) > 0) {
                    self::swap($arr, $j, $j + 1);
                }
            }
        }
    }

    /**
     * Insertion Sort - O(n^2) worst case
     * Efficient for small or nearly sorted datasets
     */
    public static function insertionSort(&$arr, $comparator = null) {
        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        $n = count($arr);
        for ($i = 1; $i < $n; $i++) {
            $key = $arr[$i];
            $j = $i - 1;

            while ($j >= 0 && call_user_func($comparator, $arr[$j], $key) > 0) {
                $arr[$j + 1] = $arr[$j];
                $j--;
            }
            $arr[$j + 1] = $key;
        }
    }

    /**
     * Selection Sort - O(n^2) worst case
     * Simple but inefficient for large datasets
     */
    public static function selectionSort(&$arr, $comparator = null) {
        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        $n = count($arr);
        for ($i = 0; $i < $n - 1; $i++) {
            $minIndex = $i;
            for ($j = $i + 1; $j < $n; $j++) {
                if (call_user_func($comparator, $arr[$j], $arr[$minIndex]) < 0) {
                    $minIndex = $j;
                }
            }
            if ($minIndex != $i) {
                self::swap($arr, $i, $minIndex);
            }
        }
    }

    /**
     * Heap Sort - O(n log n) worst case
     * Efficient and in-place sorting
     */
    public static function heapSort(&$arr, $comparator = null) {
        if ($comparator === null) $comparator = [self::class, 'defaultCompare'];

        $n = count($arr);

        // Build heap
        for ($i = floor($n / 2) - 1; $i >= 0; $i--) {
            self::heapify($arr, $n, $i, $comparator);
        }

        // Extract elements from heap
        for ($i = $n - 1; $i > 0; $i--) {
            self::swap($arr, 0, $i);
            self::heapify($arr, $i, 0, $comparator);
        }
    }

    private static function heapify(&$arr, $n, $i, $comparator) {
        $largest = $i;
        $left = 2 * $i + 1;
        $right = 2 * $i + 2;

        if ($left < $n && call_user_func($comparator, $arr[$left], $arr[$largest]) > 0) {
            $largest = $left;
        }

        if ($right < $n && call_user_func($comparator, $arr[$right], $arr[$largest]) > 0) {
            $largest = $right;
        }

        if ($largest != $i) {
            self::swap($arr, $i, $largest);
            self::heapify($arr, $n, $largest, $comparator);
        }
    }

    /**
     * Default comparison function for credentials
     */
    private static function defaultCompare($a, $b) {
        if (is_array($a) && isset($a['service'])) {
            $a = $a['service'];
        }
        if (is_array($b) && isset($b['service'])) {
            $b = $b['service'];
        }

        return strcmp(strtolower($a), strtolower($b));
    }

    /**
     * Swap two elements in array
     */
    private static function swap(&$arr, $i, $j) {
        $temp = $arr[$i];
        $arr[$i] = $arr[$j];
        $arr[$j] = $temp;
    }

    /**
     * Sort credentials by different criteria with algorithm selection
     */
    public static function sortCredentials($credentials, $sortBy = 'service', $algorithm = 'quick') {
        $arr = array_values($credentials);

        $comparator = self::getComparator($sortBy);

        switch ($algorithm) {
            case 'quick':
                self::quickSort($arr, null, null, $comparator);
                break;
            case 'merge':
                self::mergeSort($arr, $comparator);
                break;
            case 'bubble':
                self::bubbleSort($arr, $comparator);
                break;
            case 'insertion':
                self::insertionSort($arr, $comparator);
                break;
            case 'selection':
                self::selectionSort($arr, $comparator);
                break;
            case 'heap':
                self::heapSort($arr, $comparator);
                break;
            default:
                self::quickSort($arr, null, null, $comparator);
        }

        return $arr;
    }

    /**
     * Get comparator function based on sort criteria
     */
    private static function getComparator($sortBy) {
        switch ($sortBy) {
            case 'service':
                return function($a, $b) {
                    $aVal = is_array($a) && isset($a['service']) ? $a['service'] : $a;
                    $bVal = is_array($b) && isset($b['service']) ? $b['service'] : $b;
                    return strcmp(strtolower($aVal), strtolower($bVal));
                };
            case 'date':
                return function($a, $b) {
                    $aTime = is_array($a) && isset($a['dateAdded']) ? $a['dateAdded'] : 0;
                    $bTime = is_array($b) && isset($b['dateAdded']) ? $b['dateAdded'] : 0;
                    return $bTime - $aTime; // Newest first
                };
            case 'group':
                return function($a, $b) {
                    $aGroup = is_array($a) && isset($a['group']) ? $a['group'] : '';
                    $bGroup = is_array($b) && isset($b['group']) ? $b['group'] : '';
                    return strcmp($aGroup, $bGroup);
                };
            case 'username':
                return function($a, $b) {
                    $aVal = is_array($a) && isset($a['username']) ? $a['username'] : '';
                    $bVal = is_array($b) && isset($b['username']) ? $b['username'] : '';
                    return strcmp(strtolower($aVal), strtolower($bVal));
                };
            default:
                return [self::class, 'defaultCompare'];
        }
    }

    /**
     * Get sorting algorithm performance characteristics
     */
    public static function getAlgorithmInfo($algorithm) {
        $algorithms = [
            'quick' => [
                'name' => 'Quick Sort',
                'best' => 'O(n log n)',
                'average' => 'O(n log n)',
                'worst' => 'O(n²)',
                'stable' => false,
                'inPlace' => true
            ],
            'merge' => [
                'name' => 'Merge Sort',
                'best' => 'O(n log n)',
                'average' => 'O(n log n)',
                'worst' => 'O(n log n)',
                'stable' => true,
                'inPlace' => false
            ],
            'bubble' => [
                'name' => 'Bubble Sort',
                'best' => 'O(n)',
                'average' => 'O(n²)',
                'worst' => 'O(n²)',
                'stable' => true,
                'inPlace' => true
            ],
            'insertion' => [
                'name' => 'Insertion Sort',
                'best' => 'O(n)',
                'average' => 'O(n²)',
                'worst' => 'O(n²)',
                'stable' => true,
                'inPlace' => true
            ],
            'selection' => [
                'name' => 'Selection Sort',
                'best' => 'O(n²)',
                'average' => 'O(n²)',
                'worst' => 'O(n²)',
                'stable' => false,
                'inPlace' => true
            ],
            'heap' => [
                'name' => 'Heap Sort',
                'best' => 'O(n log n)',
                'average' => 'O(n log n)',
                'worst' => 'O(n log n)',
                'stable' => false,
                'inPlace' => true
            ]
        ];

        return $algorithms[$algorithm] ?? $algorithms['quick'];
    }

    /**
     * Benchmark sorting algorithms
     */
    public static function benchmark($data, $algorithms = ['quick', 'merge', 'bubble']) {
        $results = [];

        foreach ($algorithms as $algorithm) {
            $testData = $data; // Copy data
            $startTime = microtime(true);

            self::sortCredentials($testData, 'service', $algorithm);

            $endTime = microtime(true);
            $results[$algorithm] = [
                'time' => $endTime - $startTime,
                'info' => self::getAlgorithmInfo($algorithm)
            ];
        }

        return $results;
    }
}
