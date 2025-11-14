<?php
declare(strict_types=1);

/**
 * Queue - Pure Data Structure for FIFO Operations
 * Implements a circular queue for recent items tracking
 * Used for tracking recently accessed credentials
 */
class Queue {
    private array $queue = [];
    private int $front = 0;
    private int $rear = -1;
    private int $size = 0;
    private int $maxSize;
    private int $capacity;

    public function __construct(int $maxSize = 100) {
        $this->maxSize = $maxSize;
        $this->capacity = $maxSize;
        $this->queue = array_fill(0, $this->capacity, null);
    }

    /**
     * Enqueue/Create operation - O(1)
     */
    public function enqueue(mixed $item): void {
        if ($this->isFull()) {
            // Remove oldest item to make space
            $this->dequeue();
        }

        $this->rear = ($this->rear + 1) % $this->capacity;
        $this->queue[$this->rear] = $item;
        $this->size++;
    }

    /**
     * Dequeue/Delete operation - O(1)
     */
    public function dequeue(): mixed {
        if ($this->isEmpty()) {
            return null;
        }

        $item = $this->queue[$this->front];
        $this->queue[$this->front] = null;
        $this->front = ($this->front + 1) % $this->capacity;
        $this->size--;

        return $item;
    }

    /**
     * Peek/Read operation - O(1)
     */
    public function peek(): mixed {
        if ($this->isEmpty()) {
            return null;
        }
        return $this->queue[$this->front];
    }

    /**
     * Check if queue is empty - O(1)
     */
    public function isEmpty(): bool {
        return $this->size === 0;
    }

    /**
     * Check if queue is full - O(1)
     */
    public function isFull(): bool {
        return $this->size === $this->capacity;
    }

    /**
     * Get queue size - O(1)
     */
    public function getSize(): int {
        return $this->size;
    }

    /**
     * Get all elements as array - O(n)
     */
    public function toArray(): array {
        $result = [];
        for ($i = 0; $i < $this->size; $i++) {
            $index = ($this->front + $i) % $this->capacity;
            $result[] = $this->queue[$index];
        }
        return $result;
    }

    /**
     * Get recent items (most recent first) - O(k) where k is limit
     */
    public function getRecent(int $limit = 10): array {
        $items = $this->toArray();
        return array_slice(array_reverse($items), 0, $limit);
    }

    /**
     * Get recent items with full details (most recent first)
     */
    public function getRecentWithDetails(int $limit = 10): array {
        $items = $this->toArray();
        $recent = array_slice(array_reverse($items), 0, $limit);
        return array_values($recent); // Re-index array
    }

    /**
     * Clear all elements - O(1)
     */
    public function clear(): void {
        $this->queue = array_fill(0, $this->capacity, null);
        $this->front = 0;
        $this->rear = -1;
        $this->size = 0;
    }

    /**
     * Search for item in queue - O(n)
     */
    public function contains(mixed $item): bool {
        return in_array($item, $this->toArray());
    }

    /**
     * Get item at specific position - O(1)
     */
    public function get(int $index): mixed {
        if ($index < 0 || $index >= $this->size) {
            return null;
        }
        $actualIndex = ($this->front + $index) % $this->capacity;
        return $this->queue[$actualIndex];
    }

    /**
     * Remove specific item from queue - O(n)
     */
    public function remove(mixed $item): bool {
        $items = $this->toArray();
        $index = array_search($item, $items);

        if ($index !== false) {
            // Rebuild queue without the item
            $this->clear();
            foreach ($items as $i => $queueItem) {
                if ($i !== $index) {
                    $this->enqueue($queueItem);
                }
            }
            return true;
        }
        return false;
    }

    /**
     * Get queue statistics
     */
    public function getStats(): array {
        return [
            'size' => $this->size,
            'maxSize' => $this->maxSize,
            'capacity' => $this->capacity,
            'isEmpty' => $this->isEmpty(),
            'isFull' => $this->isFull(),
            'utilization' => $this->capacity > 0 ? ($this->size / $this->capacity) * 100 : 0
        ];
    }

    /**
     * Resize queue capacity
     */
    public function resize(int $newCapacity): void {
        if ($newCapacity < $this->size) {
            // Remove oldest items to fit new capacity
            $itemsToRemove = $this->size - $newCapacity;
            for ($i = 0; $i < $itemsToRemove; $i++) {
                $this->dequeue();
            }
        }

        $oldItems = $this->toArray();
        $this->queue = array_fill(0, $newCapacity, null);
        $this->capacity = $newCapacity;
        $this->front = 0;
        $this->rear = -1;
        $this->size = 0;

        // Re-enqueue items
        foreach ($oldItems as $item) {
            $this->enqueue($item);
        }
    }

    /**
     * Clone queue
     */
    public function clone(): Queue {
        $newQueue = new Queue($this->maxSize);
        $newQueue->queue = $this->queue;
        $newQueue->front = $this->front;
        $newQueue->rear = $this->rear;
        $newQueue->size = $this->size;
        $newQueue->capacity = $this->capacity;
        return $newQueue;
    }

    /**
     * Merge another queue into this one
     */
    public function merge(Queue $otherQueue): void {
        $otherItems = $otherQueue->toArray();
        foreach ($otherItems as $item) {
            $this->enqueue($item);
        }
    }

    /**
     * Get frequency of items in queue
     */
    public function getFrequencyMap(): array {
        $items = $this->toArray();
        $frequency = array_count_values($items);
        return is_array($frequency) ? $frequency : [];
    }

    /**
     * Get most frequent items
     * @param int $limit
     * @return array
     */
    public function getMostFrequent(int $limit = 5): array {
        $frequencyMap = $this->getFrequencyMap();
        if (empty($frequencyMap)) {
            return [];
        }
        arsort($frequencyMap);
        /** @var int $limit */
        return array_slice($frequencyMap, 0, $limit, true);
    }

    /**
     * Serialize queue for storage
     */
    public function serialize(): array {
        return [
            'queue' => $this->toArray(),
            'maxSize' => $this->maxSize,
            'capacity' => $this->capacity
        ];
    }

    /**
     * Deserialize queue from storage
     */
    public function deserialize(array $data): void {
        $this->maxSize = $data['maxSize'] ?? 100;
        $this->capacity = $data['capacity'] ?? $this->maxSize;
        $this->queue = array_fill(0, $this->capacity, null);
        $this->front = 0;
        $this->rear = -1;
        $this->size = 0;

        if (isset($data['queue'])) {
            foreach ($data['queue'] as $item) {
                $this->enqueue($item);
            }
        }
    }
}
