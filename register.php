<?php
// AegisVault Registration Backend & UI Dispatcher
session_start();

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($requestMethod !== 'POST') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/register.html');
    exit;
}

header('Content-Type: application/json');

require_once 'includes/Encryption.php';
require_once 'includes/Auth.php';

$encryption = new Encryption();
$auth = new Auth($encryption);

$response = ['success' => false, 'message' => ''];

try {
    // Get POST data
    $action = $_POST['action'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $email = trim($_POST['email'] ?? '');
    $confirmPassword = $_POST['confirm_password'] ?? '';

    switch ($action) {
        case 'register':
            if (empty($username) || empty($password)) {
                $response['message'] = 'Please fill in all required fields';
                break;
            }

            if ($password !== $confirmPassword) {
                $response['message'] = 'Passwords do not match';
                break;
            }

            // Delegate to Auth::register to centralize DB logic
            $result = $auth->register($username, $password, $email);
            if ($result['success']) {
                $response = [
                    'success' => true,
                    'message' => 'Registration successful! Please login.',
                    'redirect' => 'login.php'
                ];
            } else {
                $response['message'] = $result['message'] ?? 'Registration failed';
            }
            break;

        case 'check_username':
            if (empty($username)) {
                $response['message'] = 'Username is required';
                break;
            }

            if ($auth->checkUsernameExists($username)) {
                $response['message'] = 'Username already exists';
            } else {
                $response = [
                    'success' => true,
                    'message' => 'Username is available'
                ];
            }
            break;

        default:
            $response['message'] = 'Invalid action';
    }

} catch (Exception $e) {
    error_log('Registration error: ' . $e->getMessage());
    $response['message'] = 'An error occurred. Please try again.';
}

// Return JSON response
echo json_encode($response);
?>