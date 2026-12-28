<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/validation.php';

/**
 * JSON endpoint for cases.
 *   GET    cases.php?q=&status=all|lost|found|resolved&category=   list + stats (public)
 *   POST   cases.php                create          (login + CSRF)
 *   PUT    cases.php?id=N           full update     (owner or staff + CSRF)
 *   PATCH  cases.php?id=N           {"resolved":true|false}  (owner or staff + CSRF)
 *   DELETE cases.php?id=N           delete          (owner or staff + CSRF)
 */
$method = $_SERVER['REQUEST_METHOD'];
$viewer = current_user();

function can_modify(?array $viewer, array $row): bool
{
    return $viewer !== null && ((int)$row['user_id'] === (int)$viewer['id'] || $viewer['role'] === 'staff');
}

/** Turn a database row into the JSON the browser receives (same shape as the A1 objects, plus extras). */
function present(array $row, ?array $viewer): array
{
    $resolved = (bool)$row['resolved'];
    return [
        'id' => (int)$row['id'], 'type' => $row['type'], 'name' => $row['name'], 'category' => $row['category'],
        'location' => $row['location'], 'date' => $row['date'], 'contact' => $row['contact'],
        'description' => $row['description'], 'resolved' => $resolved,
        'reporter' => $row['reporter'] ?? '',
        // A1 rule, now decided on the server: unresolved found items older than 30 days go to storage.
        'needs_storage' => $row['type'] === 'found' && !$resolved && days_since($row['date']) > EXPIRY_DAYS,
        'can_edit' => can_modify($viewer, $row),
    ];
}

function find_case(int $id): ?array
{
    $stmt = db()->prepare('SELECT c.*, u.name AS reporter FROM cases c JOIN users u ON u.id = c.user_id WHERE c.id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function owned_case_or_fail(array $user): array
{
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        json_out(400, ['error' => 'A valid id is required.']);
    }
    $case = find_case($id);
    if ($case === null) {
        json_out(404, ['error' => 'Case not found.']);
    }
    if (!can_modify($user, $case)) {
        json_out(403, ['error' => 'You can only change your own cases.']);
    }
    return $case;
}

function stats(): array
{
    $row = db()->query(
        "SELECT SUM(type = 'lost'  AND resolved = 0) AS lost_open,
                SUM(type = 'found' AND resolved = 0) AS found_open,
                SUM(resolved = 1) AS resolved, COUNT(*) AS total FROM cases"
    )->fetch();
    return array_map('intval', $row);
}

switch ($method) {
    case 'GET':
        $where = [];
        $params = [];
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            // Escape LIKE wildcards so "%" in a search is an ordinary character.
            $params[':q'] = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = "(c.name LIKE :q ESCAPE '\\' OR c.description LIKE :q ESCAPE '\\' OR c.location LIKE :q ESCAPE '\\')";
        }
        $status = (string)($_GET['status'] ?? 'all');
        if ($status === 'resolved') {
            $where[] = 'c.resolved = 1';
        } elseif (in_array($status, TYPES, true)) {
            $where[] = 'c.resolved = 0 AND c.type = :type';
            $params[':type'] = $status;
        }
        $category = (string)($_GET['category'] ?? 'all');
        if (in_array($category, CATEGORIES, true)) {
            $where[] = 'c.category = :category';
            $params[':category'] = $category;
        }
        $sql = 'SELECT c.*, u.name AS reporter FROM cases c JOIN users u ON u.id = c.user_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY c.date DESC, c.id DESC LIMIT 500';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = array_map(fn($r) => present($r, $viewer), $stmt->fetchAll());
        $stats = stats();
        json_out(200, ['data' => $rows, 'count' => count($rows), 'total' => $stats['total'], 'stats' => $stats]);

    case 'POST':
        require_csrf();
        $user = require_login();
        [$errors, $data] = validate_case(read_json());
        if ($errors) {
            json_out(422, ['error' => 'Please fix the highlighted fields.', 'fields' => $errors]);
        }
        $stmt = db()->prepare(
            'INSERT INTO cases (user_id, type, name, category, location, date, contact, description, resolved)
             VALUES (:user_id, :type, :name, :category, :location, :date, :contact, :description, 0)'
        );
        $stmt->execute([
            ':user_id' => $user['id'], ':type' => $data['type'], ':name' => $data['name'],
            ':category' => $data['category'], ':location' => $data['location'], ':date' => $data['date'],
            ':contact' => $data['contact'], ':description' => $data['description'],
        ]);
        json_out(201, ['data' => present(find_case((int)db()->lastInsertId()), $user)]);

    case 'PUT':
        require_csrf();
        $user = require_login();
        $existing = owned_case_or_fail($user);
        [$errors, $data] = validate_case(read_json());
        if ($errors) {
            json_out(422, ['error' => 'Please fix the highlighted fields.', 'fields' => $errors]);
        }
        $stmt = db()->prepare(
            'UPDATE cases SET type = :type, name = :name, category = :category, location = :location, date = :date,
                    contact = :contact, description = :description, resolved = :resolved, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $existing['id'], ':type' => $data['type'], ':name' => $data['name'],
            ':category' => $data['category'], ':location' => $data['location'], ':date' => $data['date'],
            ':contact' => $data['contact'], ':description' => $data['description'],
            ':resolved' => ($data['resolved'] ?? (bool)$existing['resolved']) ? 1 : 0,
        ]);
        json_out(200, ['data' => present(find_case((int)$existing['id']), $user)]);

    case 'PATCH':
        require_csrf();
        $user = require_login();
        $existing = owned_case_or_fail($user);
        $body = read_json();
        if (!isset($body['resolved']) || !is_bool($body['resolved'])) {
            json_out(422, ['error' => 'Send {"resolved": true} or {"resolved": false}.', 'fields' => ['resolved' => 'Must be true or false.']]);
        }
        $stmt = db()->prepare('UPDATE cases SET resolved = :r, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([':r' => $body['resolved'] ? 1 : 0, ':id' => $existing['id']]);
        json_out(200, ['data' => present(find_case((int)$existing['id']), $user)]);

    case 'DELETE':
        require_csrf();
        $user = require_login();
        $existing = owned_case_or_fail($user);
        $stmt = db()->prepare('DELETE FROM cases WHERE id = :id');
        $stmt->execute([':id' => $existing['id']]);
        json_out(200, ['deleted' => (int)$existing['id']]);

    default:
        json_out(405, ['error' => 'Method not allowed.']);
}
