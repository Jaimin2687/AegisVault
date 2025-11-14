<?php

require_once 'Database.php';

class Auth {
    private $encryption;
    private $db;
    private $key;

    public function __construct($encryption) {
        $this->encryption = $encryption;
        $this->key = $encryption->getKey(); // Store the encryption key for consistent use
        $this->db = new Database();
        $this->ensureDataDirectory();
    }

    private function ensureDataDirectory() {
        $dataDir = __DIR__ . '/../data';
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }
    }

    public function register($username, $password, $email = '') {
        // Validate password length
        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters long'];
        }

        try {
            // Check if user already exists
            $stmt = $this->db->getConnection()->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'Username already exists'];
            }

            // Hash the password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // Generate unique encryption key for this user
            $userEncryptionKey = $this->encryption->getKey(); // Get base64 encoded key

            // Insert user into database
            $stmt = $this->db->getConnection()->prepare("INSERT INTO users (username, password, email, encryption_key, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$username, $hashedPassword, $email, $userEncryptionKey]);

            // Create user-specific data directory
            $this->createUserDataDirectory($username);
            return ['success' => true, 'message' => 'Registration successful'];
        } catch (PDOException $e) {
            error_log('Registration error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to register user'];
        }
    }

    public function login($username, $password) {
        try {
            // Get user from database (including id)
            $stmt = $this->db->getConnection()->prepare("SELECT id, password, encryption_key FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if (!$user) {
                return ['success' => false, 'message' => 'User not found'];
            }

            if (password_verify($password, $user['password'])) {
                // Update last login
                $stmt = $this->db->getConnection()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $stmt->execute([$user['id']]);

                // Regenerate session id to prevent fixation
                if (function_exists('session_regenerate_id')) {
                    session_regenerate_id(true);
                }

                // Set session values
                $_SESSION['user'] = $username;
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['logged_in'] = true;
                $_SESSION['login_time'] = time();
                $_SESSION['encryption_key'] = $user['encryption_key']; // Store user's specific encryption key in session

                return ['success' => true, 'message' => 'Login successful'];
            }

            return ['success' => false, 'message' => 'Invalid password'];
        } catch (PDOException $e) {
            error_log('Login error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Login failed'];
        }
    }

    public function logout() {
        // Clear encryption key from session
        unset($_SESSION['encryption_key']);
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }

            session_destroy();
        }

        return ['success' => true, 'message' => 'Logged out successfully'];
    }

    public function isLoggedIn() {
        return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
    }

    public function getCurrentUser() {
        return $_SESSION['user'] ?? null;
    }

    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: login.php');
            exit;
        }
    }

    public function loadUsers() {
        // This method is kept for backward compatibility, but now returns empty array since users are in DB
        return [];
    }

    public function checkUsernameExists($username) {
        try {
            $stmt = $this->db->getConnection()->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            return $stmt->fetch() !== false;
        } catch (PDOException $e) {
            error_log('Check username error: ' . $e->getMessage());
            return false;
        }
    }

    private function createUserDataDirectory($username) {
        $userDir = __DIR__ . '/../data/' . md5($username);
        if (!is_dir($userDir)) {
            mkdir($userDir, 0755, true);
        }
    }

    public function getUserDataFile($username) {
        // Ensure user's data directory exists before returning file path
        if (!$username) {
            $fallbackDir = __DIR__ . '/../data';
            if (!is_dir($fallbackDir)) {
                mkdir($fallbackDir, 0755, true);
            }
            return $fallbackDir . '/vault.enc'; // fallback for testing
        }

        $userDir = __DIR__ . '/../data/' . md5($username);
        if (!is_dir($userDir)) {
            mkdir($userDir, 0755, true);
        }

        return $userDir . '/vault.enc';
    }
}
