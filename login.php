<?php
// AegisVault Login Backend & UI Dispatcher
session_start();

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function is_async_request(): bool {
    $acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
    $isAjaxHeader = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'xmlhttprequest') === 0;
    $transportFlag = isset($_POST['transport']) && $_POST['transport'] === 'fetch';

    return $isAjaxHeader || $transportFlag || stripos($acceptHeader, 'application/json') !== false;
}

function inject_login_view(string $html, string $errorMessage = ''): string {
    if ($errorMessage === '') {
        return $html;
    }

    $injection = "<script>window.__LOGIN_ERROR__ = " . json_encode($errorMessage, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ";</script>\n";
    return str_replace('</body>', $injection . '</body>', $html);
}

function respond_json(array $payload, int $statusCode = 200): void {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

if ($requestMethod !== 'POST') {
    header('Content-Type: text/html; charset=utf-8');
    $html = file_get_contents(__DIR__ . '/login.html');
    $errorMessage = $_SESSION['login_error'] ?? '';
    unset($_SESSION['login_error']);

    echo inject_login_view($html, $errorMessage);
    exit;
}

$expectsJson = is_async_request();

require_once 'includes/Encryption.php';
require_once 'includes/Auth.php';

$encryption = new Encryption();
$auth = new Auth($encryption);

function aegis_log($event, array $context = []): void {
    $payload = $context;
    $payload['event'] = $event;
    $payload['session_id'] = session_id();
    $payload['remote_addr'] = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $payload['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    error_log('[AegisVault] ' . json_encode($payload));
}

try {
    $action = $_POST['action'] ?? 'login';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    aegis_log('login_request_received', [
        'action' => $action,
        'username' => $username !== '' ? $username : null,
    ]);

    switch ($action) {
        case 'login':
            if ($username === '' || $password === '') {
                $message = 'Please fill in all fields';
                aegis_log('login_missing_fields');

                if ($expectsJson) {
                    respond_json(['success' => false, 'message' => $message], 422);
                }

                $_SESSION['login_error'] = $message;
                header('Location: login.php');
                exit;
            }

            $result = $auth->login($username, $password);
            if (!empty($result['success'])) {
                aegis_log('login_success', [
                    'username' => $username,
                    'session_vars' => array_keys($_SESSION),
                ]);

                unset($_SESSION['login_error']);

                if ($expectsJson) {
                    respond_json([
                        'success' => true,
                        'message' => 'Login successful! Redirecting...',
                        'redirect' => 'dashboard.html'
                    ]);
                }

                header('Location: dashboard.html');
                exit;
            }

            $failureMessage = $result['message'] ?? 'Invalid credentials';
            aegis_log('login_failed', [
                'username' => $username,
                'reason' => $failureMessage,
            ]);

            if ($expectsJson) {
                respond_json([
                    'success' => false,
                    'message' => $failureMessage
                ], 401);
            }

            $_SESSION['login_error'] = $failureMessage;
            header('Location: login.php');
            exit;

        case 'check_session':
            respond_json([
                'success' => $auth->isLoggedIn(),
                'user' => $auth->getCurrentUser()
            ]);

        case 'logout':
            $auth->logout();
            aegis_log('logout', ['username' => $username !== '' ? $username : ($_SESSION['user'] ?? null)]);

            if ($expectsJson) {
                respond_json([
                    'success' => true,
                    'message' => 'Logged out successfully'
                ]);
            }

            header('Location: login.php?status=logged_out');
            exit;

        default:
            $message = 'Invalid action';
            aegis_log('login_invalid_action', ['action' => $action]);

            if ($expectsJson) {
                respond_json(['success' => false, 'message' => $message], 400);
            }

            $_SESSION['login_error'] = $message;
            header('Location: login.php');
            exit;
    }
} catch (Exception $e) {
    error_log('Login error: ' . $e->getMessage());
    aegis_log('login_exception', ['message' => $e->getMessage()]);

    if (is_async_request()) {
        respond_json(['success' => false, 'message' => 'An error occurred. Please try again.'], 500);
    }

    $_SESSION['login_error'] = 'An error occurred. Please try again.';
    header('Location: login.php');
    exit;
}

?>