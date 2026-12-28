<?php
declare(strict_types=1);

/**
 * Server-side validation (the browser checks in index.php are only a convenience).
 * Rules match the Assignment 1 form: name 3-40, description 10-200, email contact, date not in the future.
 * Returns [errors, cleanData] where errors is field => message.
 */
function validate_case(array $in): array
{
    $errors = [];
    $text = fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
    $clean = [
        'type'        => $text('type'),
        'name'        => $text('name'),
        'category'    => $text('category'),
        'location'    => $text('location'),
        'date'        => $text('date'),
        'contact'     => $text('contact'),
        'description' => $text('description'),
    ];

    if (!in_array($clean['type'], TYPES, true)) {
        $errors['type'] = 'Choose lost or found.';
    }
    $len = mb_strlen($clean['name']);
    if ($len < 3 || $len > 40) {
        $errors['name'] = 'Item name must be 3 to 40 characters.';
    }
    if (!in_array($clean['category'], CATEGORIES, true)) {
        $errors['category'] = 'Choose a category from the list.';
    }
    if (!in_array($clean['location'], LOCATIONS, true)) {
        $errors['location'] = 'Choose a location from the list.';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $clean['date']);
    if (!$date || $date->format('Y-m-d') !== $clean['date']) {
        $errors['date'] = 'Date must look like YYYY-MM-DD.';
    } elseif ($date > new DateTimeImmutable('today')) {
        $errors['date'] = 'The date cannot be in the future.';
    }
    if (!filter_var($clean['contact'], FILTER_VALIDATE_EMAIL) || mb_strlen($clean['contact']) > 80) {
        $errors['contact'] = 'Enter a valid contact email.';
    }
    $len = mb_strlen($clean['description']);
    if ($len < 10 || $len > 200) {
        $errors['description'] = 'Description must be 10 to 200 characters.';
    }

    // "resolved" is optional on update; it must be a real boolean when present.
    if (array_key_exists('resolved', $in)) {
        if (!is_bool($in['resolved'])) {
            $errors['resolved'] = 'Resolved must be true or false.';
        }
        $clean['resolved'] = (bool)($in['resolved'] ?? false);
    }
    return [$errors, $clean];
}

function validate_registration(array $in): array
{
    $errors = [];
    $name  = is_string($in['name'] ?? null) ? trim($in['name']) : '';
    $email = is_string($in['email'] ?? null) ? strtolower(trim($in['email'])) : '';
    $pass  = is_string($in['password'] ?? null) ? $in['password'] : '';

    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        $errors['name'] = 'Name must be 2 to 60 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (strlen($pass) < 8 || strlen($pass) > 72) {
        $errors['password'] = 'Password must be 8 to 72 characters.';
    }
    return [$errors, ['name' => $name, 'email' => $email, 'password' => $pass]];
}
