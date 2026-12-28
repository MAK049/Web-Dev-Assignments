<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/validation.php';

/**
 * GET  auth.php                           current user (or null) + CSRF token
 * POST auth.php?action=register|login|logout
 */
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_out(200, ['user' => current_user(), 'csrf' => csrf_token()]);
}
if ($method !== 'POST') {
    json_out(405, ['error' => 'Method not allowed.']);
}

require_csrf();
$action = $_GET['action'] ?? '';
$body   = read_json();

switch ($action) {
    case 'register':
        [$errors, $data] = validate_registration($body);
        if ($errors) {
            json_out(422, ['error' => 'Please fix the highlighted fields.', 'fields' => $errors]);
        }
        $exists = db()->prepare('SELECT 1 FROM users WHERE email = :email');
        $exists->execute([':email' => $data['email']]);
        if ($exists->fetch()) {
            json_out(409, ['error' => 'That email is already registered.', 'fields' => ['email' => 'Already registered.']]);
        }
        $insert = db()->prepare('INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)');
        $insert->execute([
            ':name'  => $data['name'],
            ':email' => $data['email'],
            ':hash'  => password_hash($data['password'], PASSWORD_DEFAULT),
        ]);
        $_SESSION['user_id'] = (int)db()->lastInsertId();
        break;

    case 'login':
        $email = is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
        $stmt  = db()->prepare('SELECT id, password_hash FROM users WHERE email = :email');
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        // One message for "no such user" and "wrong password" so emails are not revealed.
        if (!$row || !is_string($body['password'] ?? null) || !password_verify($body['password'], $row['password_hash'])) {
            json_out(401, ['error' => 'Wrong email or password.']);
        }
        $_SESSION['user_id'] = (int)$row['id'];
        break;

    case 'logout':
        $_SESSION = [];
        session_regenerate_id(true);
        json_out(200, ['user' => null, 'csrf' => csrf_token()]);

    default:
        json_out(400, ['error' => 'Unknown action.']);
}

// New session id after login/register (prevents session fixation) and a fresh CSRF token.
session_regenerate_id(true);
unset($_SESSION['csrf']);
json_out(200, ['user' => current_user(), 'csrf' => csrf_token()]);
