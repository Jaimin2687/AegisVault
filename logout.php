<?php
session_start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
$isAjaxHeader = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'xmlhttprequest') === 0;
$transportFlag = isset($_REQUEST['transport']) && $_REQUEST['transport'] === 'fetch';
$expectsJson = $isAjaxHeader || $transportFlag || stripos($acceptHeader, 'application/json') !== false;

require_once 'includes/Encryption.php';
require_once 'includes/Auth.php';

$encryption = new Encryption();
$auth = new Auth($encryption);

$result = $auth->logout();

if ($expectsJson || $method === 'POST') {
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode([
		'success' => $result['success'] ?? true,
		'message' => $result['message'] ?? 'Logged out successfully',
		'redirect' => 'login.html'
	]);
	exit;
}

$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : 'login.php';
header('Location: ' . $redirect);
exit;
