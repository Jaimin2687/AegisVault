<?php

/**
 * Stack - Pure Data Structure for LIFO Operations
 * Implements a stack using array for undo functionality
 * Used for credential deletion undo operations
 */
class Stack {
    private $stack = [];
    private $top = -1;
    private $maxSize;

    public function __construct($maxSize = 100) {
        $this->maxSize = $maxSize;
    }

    /**
     * Push/Create operation - O(1)
     */
    public function push($item) {
        if ($this->size() >= $this->maxSize) {
            // Remove oldest item to make space
            array_shift($this->stack);
            $this->top--;
        }

        $this->top++;
        $this->stack[$this->top] = $item;
    }

    /**
     * Pop/Delete operation - O(1)
     */
    public function pop() {
        if ($this->isEmpty()) {
            return null;
        }
        $item = $this->stack[$this->top];
        unset($this->stack[$this->top]);
        $this->top--;
        return $item;
    }

    /**
     * Peek/Read operation - O(1)
     */
    public function peek() {
        if ($this->isEmpty()) {
            return null;
        }
        return $this->stack[$this->top];
    }

    /**
     * Check if stack is empty - O(1)
     */
    public function isEmpty() {
        return $this->top === -1;
    }

    /**
     * Get stack size - O(1)
     */
    public function size() {
        return $this->top + 1;
    }

    /**
     * Check if stack is full
     */
    public function isFull() {
        return $this->size() >= $this->maxSize;
    }

    /**
     * Get all elements as array - O(n)
     */
    public function toArray() {
        return array_slice($this->stack, 0, $this->top + 1);
    }

    /**
     * Get elements in reverse order (LIFO)
     */
    public function toArrayReverse() {
        return array_reverse($this->toArray());
    }

    /**
     * Clear all elements - O(1)
     */
    public function clear() {
        $this->stack = [];
        $this->top = -1;
    }

    /**
     * Search for item in stack - O(n)
     */
    public function contains($item) {
        return in_array($item, $this->stack);
    }

    /**
     * Get item at specific position from top - O(1)
     */
    public function get($index) {
        if ($index < 0 || $index > $this->top) {
            return null;
        }
        return $this->stack[$this->top - $index];
    }

    /**
     * Remove specific item from stack - O(n)
     */
    public function remove($item) {
        $index = array_search($item, $this->stack);
        if ($index !== false && $index <= $this->top) {
            unset($this->stack[$index]);
            $this->stack = array_values($this->stack);
            $this->top--;
            return true;
        }
        return false;
    }

    /**
     * Get stack statistics
     */
    public function getStats() {
        return [
            'size' => $this->size(),
            'maxSize' => $this->maxSize,
            'isEmpty' => $this->isEmpty(),
            'isFull' => $this->isFull(),
            'utilization' => $this->maxSize > 0 ? ($this->size() / $this->maxSize) * 100 : 0
        ];
    }

    /**
     * Clone stack
     */
    public function clone() {
        $newStack = new Stack($this->maxSize);
        $newStack->stack = $this->stack;
        $newStack->top = $this->top;
        return $newStack;
    }

    /**
     * Merge another stack into this one
     */
    public function merge(Stack $otherStack) {
        $otherItems = $otherStack->toArray();
        foreach ($otherItems as $item) {
            $this->push($item);
        }
    }

    /**
     * Serialize stack for storage
     */
    public function serialize() {
        return [
            'stack' => $this->toArray(),
            'maxSize' => $this->maxSize
        ];
    }

    /**
     * Deserialize stack from storage
     */
    public function deserialize($data) {
        $this->stack = $data['stack'] ?? [];
        $this->maxSize = $data['maxSize'] ?? 100;
        $this->top = count($this->stack) - 1;
    }
}
