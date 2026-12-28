<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

/**
 * GET matches.php?id=N   top 3 unresolved found items for lost report N.
 * This is the Assignment 1 "find matches" feature, now computed on the server (score_match in bootstrap.php).
 */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(405, ['error' => 'Method not allowed.']);
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    json_out(400, ['error' => 'A valid id is required.']);
}
$stmt = db()->prepare("SELECT * FROM cases WHERE id = :id AND type = 'lost'");
$stmt->execute([':id' => $id]);
$lost = $stmt->fetch();
if (!$lost) {
    json_out(404, ['error' => 'Lost report not found.']);
}

$found = db()->query("SELECT * FROM cases WHERE type = 'found' AND resolved = 0 ORDER BY id")->fetchAll();
$results = [];
foreach ($found as $f) {
    $score = score_match($lost, $f);
    if ($score > 0) {
        $results[] = ['id' => (int)$f['id'], 'name' => $f['name'], 'location' => $f['location'], 'date' => $f['date'], 'score' => $score];
    }
}
usort($results, fn($a, $b) => $b['score'] <=> $a['score']);   // stable sort, like A1
json_out(200, ['data' => array_slice($results, 0, 3), 'lost' => ['id' => (int)$lost['id'], 'name' => $lost['name']]]);
