<?php
declare(strict_types=1);

/** Shared helpers: constants, database, session, JSON output, auth and CSRF. */

// Same lists as Assignment 1 (app.js). The first six locations were missing from the A1
// dropdown even though the A1 sample records used them, so they are added here.
const EXPIRY_DAYS = 30;   // Assignment 1 rule: found items older than this go to storage
const TYPES = ['lost', 'found'];
const CATEGORIES = [
    'Bag', 'Electronics', 'Keys', 'Clothing', 'ID or cards', 'Books',
    'Mobile phone', 'Wallet or purse', 'Documents', 'Jewelry', 'Accessories', 'Other',
];
const LOCATIONS = [
    'Library', 'Cafeteria', 'Hostel block', 'Sports ground', 'Lecture hall A', 'Main gate',
    'Islamabad Capital Territory', 'Lahore, Punjab', 'Faisalabad, Punjab', 'Rawalpindi, Punjab',
    'Multan, Punjab', 'Karachi, Sindh', 'Hyderabad, Sindh', 'Sukkur, Sindh',
    'Peshawar, Khyber Pakhtunkhwa', 'Abbottabad, Khyber Pakhtunkhwa', 'Quetta, Balochistan',
    'Gwadar, Balochistan', 'Gilgit, Gilgit-Baltistan', 'Muzaffarabad, Azad Jammu and Kashmir',
    'Other (specify in description)',
];

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $path = getenv('CASEBOARD_DB') ?: __DIR__ . '/../data/caseboard.sqlite';
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

/** Encode user-controlled text before putting it into HTML. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_out(400, ['error' => 'Request body must be valid JSON.']);
    }
    return $data;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
    $stmt->execute([':id' => $_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        json_out(401, ['error' => 'Please log in first.']);
    }
    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Every state-changing request must send the session's token in the X-CSRF-Token header. */
function require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        json_out(403, ['error' => 'Invalid or missing CSRF token.']);
    }
}

set_exception_handler(function (Throwable $e): void {
    error_log($e->getMessage());
    if (!headers_sent()) {
        json_out(500, ['error' => 'Something went wrong on the server.']);
    }
});

/* ---------- Assignment 1 logic ported to PHP ---------- */

function days_since(string $isoDate): int
{
    $then = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate);
    return (int)$then->diff(new DateTimeImmutable('today'))->format('%r%a');
}

/** Same words as A1 keywords(): lower-case letters only, longer than 3 characters, unique. */
function keywords(string $text): array
{
    $words = preg_split('/[^a-z]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    return array_unique(array_filter($words, fn($w) => strlen($w) > 3));
}

/** Same weights as A1 scoreMatch(): category +3, location +2, each shared keyword +1, within 7 days +1. */
function score_match(array $lost, array $found): int
{
    $score = 0;
    if ($lost['category'] === $found['category']) $score += 3;
    if ($lost['location'] === $found['location']) $score += 2;
    $lostWords = keywords($lost['name'] . ' ' . $lost['description']);
    foreach (keywords($found['name'] . ' ' . $found['description']) as $w) {
        if (in_array($w, $lostWords, true)) $score += 1;
    }
    $a = DateTimeImmutable::createFromFormat('!Y-m-d', $lost['date']);
    $b = DateTimeImmutable::createFromFormat('!Y-m-d', $found['date']);
    if (abs((int)$a->diff($b)->format('%r%a')) <= 7) $score += 1;
    return $score;
}
