<?php
require_once 'includes/Database.php';
try {
    $db = new Database();
    $pdo = $db->getConnection();
    echo 'OK - DB connected. Server version: ' . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
} catch (Exception $e) {
    echo 'DB ERROR: ' . $e->getMessage();
}