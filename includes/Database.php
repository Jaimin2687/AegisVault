<?php

class Database {
    private $pdo;
    private $host = 'localhost';
    private $db = 'AegisVault';
    private $user = 'root';
    private $pass = '';
    private $charset = 'utf8mb4';

    public function __construct() {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $this->connectWithDatabase($options);
        } catch (PDOException $e) {
            if ((int)$e->getCode() === 1049) { // Unknown database
                $this->bootstrapDatabase($options);
            } else {
                throw $e;
            }
        }

        $this->initializeSchema();
    }

    private function connectWithDatabase(array $options): void {
        $dsn = "mysql:host={$this->host};dbname={$this->db};charset={$this->charset}";
        $this->pdo = new PDO($dsn, $this->user, $this->pass, $options);
    }

    private function bootstrapDatabase(array $options): void {
        $baseDsn = "mysql:host={$this->host};charset={$this->charset}";
        $pdo = new PDO($baseDsn, $this->user, $this->pass, $options);
        $databaseName = preg_replace('/[^a-zA-Z0-9_]/', '', $this->db);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET {$this->charset} COLLATE {$this->charset}_general_ci");
        $pdo->exec("USE `{$databaseName}`");
        $this->pdo = $pdo;
    }

    private function initializeSchema(): void {
        $this->pdo->exec(<<<SQL
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(191) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                email VARCHAR(255) DEFAULT NULL,
                encryption_key VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                last_login DATETIME DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function getConnection() {
        return $this->pdo;
    }
}
