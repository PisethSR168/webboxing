<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    fail('Only GET and POST methods are allowed', 405);
}

$actor = authUser();
$userId = (int)$actor->id;
if ($userId <= 0) {
    fail('Invalid user token', 401);
}

/** @return array<string, mixed> */
function profileUser(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT id, name, email, phone, role, hotel_id, avatar_url, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $statement->execute([$userId]);
    $user = $statement->fetch();

    if (!$user) {
        fail('User not found', 404);
    }

    $user['id'] = (int)$user['id'];
    $user['role'] = strtolower((string)$user['role']);
    return $user;
}

try {
    if ($method === 'GET') {
        ok(profileUser($pdo, $userId), 'Profile loaded successfully');
    }

    $data = body();
    $name = trim((string)($data['name'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));

    if ($name === '' || $email === '') {
        fail('Name and email are required');
    }
    $nameLength = function_exists('mb_strlen')
        ? mb_strlen($name)
        : strlen($name);
    if ($nameLength < 2 || $nameLength > 100) {
        fail('Name must contain 2 to 100 characters');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('Please enter a valid email address');
    }

    $duplicate = $pdo->prepare(
        'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1'
    );
    $duplicate->execute([$email, $userId]);
    if ($duplicate->fetch()) {
        fail('This email address is already in use', 409);
    }

    $phone = trim((string)($data['phone'] ?? ''));
    if (strlen($phone)>30 || ($phone!=='' && !preg_match('/^[+0-9 ()-]{6,30}$/D',$phone))) fail('Invalid phone number',422);
    $update = $pdo->prepare(
        'UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?'
    );
    $update->execute([$name, $email, $phone, $userId]);

    ok(profileUser($pdo, $userId), 'Profile updated successfully');
} catch (Throwable $exception) {
    error_log('Profile API error: ' . $exception->getMessage());
    fail('Internal server error', 500);
}
