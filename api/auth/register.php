<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') fail('Only POST method is allowed', 405);

$data = body();

$name = trim((string)($data["name"] ?? ""));
$email = strtolower(trim((string)($data["email"] ?? "")));
$password = (string)($data["password"] ?? "");

if ($name === "" || $email === "" || $password === "") {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Name, email and password are required"
    ]);

    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Invalid email"
    ]);

    exit;
}

if (strlen($password) < 12 || strlen($password) > 72) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Password must contain 12–72 characters"
    ]);

    exit;
}

if (mb_strlen($name)<2 || mb_strlen($name)>100 || strlen($email)>150) fail('Name or email is too long',422);

$stmt = $pdo->prepare(
    "SELECT id FROM users WHERE email = ?"
);

$stmt->execute([$email]);

if ($stmt->fetch()) {

    http_response_code(409);

    echo json_encode([
        "success" => false,
        "message" => "Email already exists"
    ]);

    exit;
}

$hashedPassword = password_hash(
    $password,
    PASSWORD_DEFAULT
);

$stmt = $pdo->prepare(
    "INSERT INTO users (name, email, password, role)
     VALUES (?, ?, ?, 'user')"
);

$stmt->execute([
    $name,
    $email,
    $hashedPassword
]);

$userId = $pdo->lastInsertId();

echo json_encode([
    "success" => true,
    "message" => "Registration successful",
    "data" => [
        "id" => (int)$userId,
        "name" => $name,
        "email" => $email,
        "role" => "user"
    ]
]);
