<?php
declare(strict_types=1);
/** End-to-end tests for the JSON API. Run with: bash tests/run.sh */
$base = $argv[1] ?? 'http://127.0.0.1:8081';
$pass = 0; $fail = 0;

/** Tiny HTTP client with its own cookie jar, so every "browser" has its own session. */
final class Client {
    public string $jar; public ?string $csrf = null;
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cb'); }
    public function call(string $method, string $path, ?array $body = null, bool $sendCsrf = true): array {
        $ch = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        if ($sendCsrf && $this->csrf && $method !== 'GET') $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_POSTFIELDS => $body !== null ? json_encode($body) : null,
        ]);
        $raw = curl_exec($ch);
        return [curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode((string)$raw, true) ?? []];
    }
    public function start(): void { [, $d] = $this->call('GET', '/api/auth.php'); $this->csrf = $d['csrf']; }
    public function login(string $email, string $pass): int {
        $this->start();
        [$s, $d] = $this->call('POST', '/api/auth.php?action=login', ['email' => $email, 'password' => $pass]);
        if ($s === 200) $this->csrf = $d['csrf'];
        return $s;
    }
}
function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  PASS  $name\n"; } else { $fail++; echo "  FAIL  $name $detail\n"; }
}

$valid = ['type' => 'lost', 'name' => 'Green umbrella', 'category' => 'Other', 'location' => 'Main gate',
    'date' => date('Y-m-d'), 'contact' => 'ali@example.com', 'description' => 'Green umbrella with a wooden handle.'];

$ali   = new Client($base); $ali->login('ali@example.com', 'student123');
$sara  = new Client($base); $sara->login('sara@example.com', 'student123');
$desk  = new Client($base); $desk->login('desk@example.com', 'deskpass123');
$anon  = new Client($base); $anon->start();

echo "Assignment 2 API tests\n";

[$s, $d] = $anon->call('GET', '/api/cases.php');
check('1. Anonymous user can list the 8 A1 sample cases with stats', $s === 200 && $d['total'] === 8 && $d['stats']['resolved'] === 1 && $d['stats']['lost_open'] === 4, "status=$s");

[$s, $d] = $anon->call('GET', '/api/cases.php?status=found&category=Bag');
check('2. Filters (A1 rules): found+Bag returns only the open found bag', $s === 200 && $d['count'] === 1 && $d['data'][0]['name'] === 'Backpack');

[$s, $d] = $anon->call('GET', '/api/cases.php?status=found');
$storage = array_values(array_filter($d['data'], fn($c) => $c['needs_storage']));
check('3. A1 expiry rule: only the 40-day-old earbuds need storage', count($storage) === 1 && $storage[0]['name'] === 'Wireless earbuds');

[$s, $d] = $anon->call('GET', '/api/matches.php?id=1');
check('4. Matching (A1 scoring): lost laptop bag matches the found Backpack first', $s === 200 && ($d['data'][0]['name'] ?? '') === 'Backpack' && $d['data'][0]['score'] >= 7, json_encode($d));

[$s, $d] = $ali->call('POST', '/api/cases.php', ['name' => 'x', 'type' => 'stolen', 'contact' => 'not-an-email', 'description' => 'short'] + $valid);
check('5. Invalid input returns 422 with field errors', $s === 422 && isset($d['fields']['name'], $d['fields']['type'], $d['fields']['contact'], $d['fields']['description']), "status=$s");

[$s, $d] = $ali->call('POST', '/api/cases.php', []);
check('6. Missing input returns 422', $s === 422 && count($d['fields'] ?? []) >= 6);

[$s, $d] = $ali->call('POST', '/api/cases.php', ['date' => date('Y-m-d', strtotime('+3 days'))] + $valid);
check('7. Future date is rejected by the server', $s === 422 && isset($d['fields']['date']));

[$s] = $anon->call('POST', '/api/cases.php', $valid);
check('8. Creating without login returns 401', $s === 401, "status=$s");

[$s] = $ali->call('POST', '/api/cases.php', $valid, false);
check('9. Creating without the CSRF token returns 403', $s === 403, "status=$s");

[$s, $d] = $ali->call('POST', '/api/cases.php', $valid);
$id = $d['data']['id'] ?? 0;
check('10. Valid create returns 201 with can_edit true', $s === 201 && $id > 0 && $d['data']['can_edit'] === true && $d['data']['resolved'] === false, "status=$s");

[$s, $d] = $ali->call('PUT', "/api/cases.php?id=$id", ['name' => 'Green umbrella (updated)'] + $valid);
check('11. Owner can update (successful update)', $s === 200 && $d['data']['name'] === 'Green umbrella (updated)');

[$s] = $sara->call('PUT', "/api/cases.php?id=$id", ['name' => 'Hijacked'] + $valid);
[$s2] = $sara->call('PATCH', "/api/cases.php?id=$id", ['resolved' => true]);
[$s3] = $sara->call('DELETE', "/api/cases.php?id=$id");
check("12. Another student cannot update, resolve or delete it (403 x3)", $s === 403 && $s2 === 403 && $s3 === 403, "status=$s/$s2/$s3");

[$s, $d] = $ali->call('PATCH', "/api/cases.php?id=$id", ['resolved' => 'yes']);
[$s2, $d2] = $ali->call('PATCH', "/api/cases.php?id=$id", ['resolved' => true]);
check('13. Resolve: non-boolean is 422, true works (200)', $s === 422 && $s2 === 200 && $d2['data']['resolved'] === true);

[$s] = $desk->call('PATCH', '/api/cases.php?id=3', ['resolved' => true]);
check('14. Help-desk staff can resolve anyone\'s case', $s === 200);

[$s, $d] = $anon->call('GET', '/api/cases.php?q=' . urlencode("' OR 1=1; DROP TABLE cases;--"));
[, $d2] = $anon->call('GET', '/api/cases.php');
check('15. SQL injection text is harmless (0 matches, table intact)', $s === 200 && $d['count'] === 0 && $d2['total'] >= 9);

[$s] = $desk->call('DELETE', "/api/cases.php?id=$id");
[$s404] = $desk->call('DELETE', '/api/cases.php?id=999999');
check('16. Staff can delete (200); unknown id returns 404', $s === 200 && $s404 === 404, "status=$s/$s404");

$c = new Client($base);
$bad = $c->login('ali@example.com', 'wrongpassword');
$c->start();
[$dup] = $c->call('POST', '/api/auth.php?action=register', ['name' => 'Copy', 'email' => 'ali@example.com', 'password' => 'longenough1']);
check('17. Wrong password returns 401; duplicate email returns 409', $bad === 401 && $dup === 409, "status=$bad/$dup");

[$s, $d] = $ali->call('POST', '/api/cases.php', ['name' => '<script>alert(1)</script>'] + $valid);
$xss = $d['data']['id'] ?? 0;
check('18. A script tag in a name is stored as plain text', $s === 201 && $d['data']['name'] === '<script>alert(1)</script>');
$ali->call('DELETE', "/api/cases.php?id=$xss");

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
