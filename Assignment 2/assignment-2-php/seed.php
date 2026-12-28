<?php
declare(strict_types=1);
/**
 * Creates the database and fills it with the eight Assignment 1 sample records.
 * Usage: php seed.php   (safe to re-run; it resets the demo data)
 * DEMO ONLY: these passwords are for local testing, never for real use.
 */
require __DIR__ . '/src/bootstrap.php';

if (!is_dir(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data', 0775, true);
}
$pdo = db();
$pdo->exec('DROP TABLE IF EXISTS cases');
$pdo->exec('DROP TABLE IF EXISTS users');
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));

// The owner of each sample record is the user whose email matches its contact.
$users = [
    ['Help Desk', 'desk@example.com', 'deskpass123', 'staff'],
    ['Ali',   'ali@example.com',   'student123', 'student'],
    ['Sara',  'sara@example.com',  'student123', 'student'],
    ['Bilal', 'bilal@example.com', 'student123', 'student'],
    ['Hina',  'hina@example.com',  'student123', 'student'],
];
$ins = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
$ids = [];
foreach ($users as [$name, $email, $pass, $role]) {
    $ins->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
    $ids[$email] = (int)$pdo->lastInsertId();
}

$ago = fn(int $n): string => date('Y-m-d', strtotime("-$n days"));
// type, name, category, location, days ago, contact, description, resolved  (identical to Assignment 1)
$cases = [
    ['lost',  'Black laptop bag',  'Bag',         'Library',        2,  'ali@example.com',   'Black backpack with a red zip and a laptop inside', 0],
    ['found', 'Backpack',          'Bag',         'Library',        1,  'desk@example.com',  'Black backpack with red zip found under a table', 0],
    ['lost',  'Hostel room keys',  'Keys',        'Hostel block',   4,  'sara@example.com',  'Three keys on a green keychain', 0],
    ['found', 'Student card',      'ID or cards', 'Cafeteria',      3,  'desk@example.com',  'Student card, name starts with Z, found near the tills', 0],
    ['found', 'Wireless earbuds',  'Electronics', 'Sports ground',  40, 'desk@example.com',  'White earbuds in a small charging case', 0],
    ['lost',  'Grey hoodie',       'Clothing',    'Lecture hall A', 6,  'bilal@example.com', 'Grey hoodie with a university logo on the left chest', 0],
    ['found', 'Calculus textbook', 'Books',       'Lecture hall A', 5,  'desk@example.com',  'Thick calculus textbook with a yellow cover', 1],
    ['lost',  'Car key fob',       'Keys',        'Main gate',      8,  'hina@example.com',  'Black car key fob with a small silver ring', 0],
];
$c = $pdo->prepare(
    'INSERT INTO cases (user_id, type, name, category, location, date, contact, description, resolved)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ($cases as [$type, $name, $cat, $loc, $days, $contact, $desc, $resolved]) {
    $c->execute([$ids[$contact], $type, $name, $cat, $loc, $ago($days), $contact, $desc, $resolved]);
}
echo "Seeded " . count($users) . " users and " . count($cases) . " cases.\n";
