<?php

/**
 * ActivityLog - Activity Tracking System
 * Tracks all user actions on credentials using Queue FIFO structure
 * Activities include: create, edit, delete, favorite, copy, access
 */
class ActivityLog {
    private $activityQueue;
    private $maxActivities = 50;

    public function __construct($maxActivities = 50) {
        $this->maxActivities = $maxActivities;
        $this->activityQueue = new Queue($maxActivities);
    }

    /**
     * Log a credential action
     * $action: 'create', 'edit', 'delete', 'favorite', 'unfavorite', 'copy', 'access', 'restore'
     * $service: credential service name
     * $metadata: additional data about the action
     */
    public function logActivity($action, $service, $metadata = []) {
        $activity = [
            'action' => $action,
            'service' => $service,
            'timestamp' => time(),
            'datetime' => date('Y-m-d H:i:s'),
            'metadata' => $metadata
        ];

        $this->activityQueue->enqueue($activity);
        return $activity;
    }

    /**
     * Get recent activities (most recent first)
     */
    public function getRecentActivities($limit = 15) {
        if ($this->activityQueue->isEmpty()) {
            return [];
        }

        $items = $this->activityQueue->toArray();
        return array_slice(array_reverse($items), 0, $limit);
    }

    /**
     * Get activities for a specific service
     */
    public function getServiceActivities($service, $limit = 10) {
        if ($this->activityQueue->isEmpty()) {
            return [];
        }

        $items = $this->activityQueue->toArray();
        $serviceActivities = array_filter($items, function($activity) use ($service) {
            return isset($activity['service']) && $activity['service'] === $service;
        });

        return array_slice(array_reverse($serviceActivities), 0, $limit);
    }

    /**
     * Get activities by action type
     */
    public function getActivitiesByAction($actionType, $limit = 10) {
        if ($this->activityQueue->isEmpty()) {
            return [];
        }

        $items = $this->activityQueue->toArray();
        $filtered = array_filter($items, function($activity) use ($actionType) {
            return isset($activity['action']) && $activity['action'] === $actionType;
        });

        return array_slice(array_reverse($filtered), 0, $limit);
    }

    /**
     * Get all activities
     */
    public function getAllActivities() {
        return $this->getRecentActivities($this->maxActivities);
    }

    /**
     * Clear activity log
     */
    public function clear() {
        $this->activityQueue->clear();
    }

    /**
     * Get activity statistics
     */
    public function getStats() {
        $activities = $this->activityQueue->toArray();
        $stats = [
            'total' => count($activities),
            'actions' => [],
            'services' => []
        ];

        foreach ($activities as $activity) {
            $action = $activity['action'] ?? 'unknown';
            $service = $activity['service'] ?? 'unknown';

            $stats['actions'][$action] = ($stats['actions'][$action] ?? 0) + 1;
            $stats['services'][$service] = ($stats['services'][$service] ?? 0) + 1;
        }

        return $stats;
    }

    /**
     * Serialize activity log for storage
     */
    public function serialize() {
        return [
            'activities' => $this->activityQueue->toArray(),
            'maxActivities' => $this->maxActivities
        ];
    }

    /**
     * Deserialize activity log from storage
     */
    public function deserialize($data) {
        $this->maxActivities = $data['maxActivities'] ?? 50;
        $this->activityQueue = new Queue($this->maxActivities);

        if (isset($data['activities']) && is_array($data['activities'])) {
            foreach ($data['activities'] as $activity) {
                $this->activityQueue->enqueue($activity);
            }
        }
    }

    /**
     * Get queue object for direct manipulation if needed
     */
    public function getQueue() {
        return $this->activityQueue;
    }

    /**
     * Get total activity count
     */
    public function getActivityCount() {
        return $this->activityQueue->getSize();
    }
}

?>
