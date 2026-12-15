<?php
/**
 * IMFlow AI API: POST /api/ai.php?action=<name>
 * Accepts form data or JSON. Requires a signed-in user and the X-CSRF-Token header.
 * AI provider credentials are used only on the server.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
if (str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($body)) {
        $_POST = array_merge($_POST, $body);
    }
}
verify_csrf();
(new AIController($user))->handle((string) ($_GET['action'] ?? $_POST['action'] ?? ''));
