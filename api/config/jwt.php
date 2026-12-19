<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| JWT CONFIGURATION
|--------------------------------------------------------------------------
| Production គួររក្សាទុក secret ក្នុង Environment Variable។
*/

$jwtConfig = require dirname(__DIR__, 2) . '/config/app.php';
if (strlen((string)$jwtConfig['jwt_secret']) < 32) {
    throw new RuntimeException('Configure WE_BOOKING_JWT_SECRET or config/jwt-secret.key (at least 32 characters).');
}
define('JWT_SECRET', $jwtConfig['jwt_secret']);
const JWT_EXPIRE_SECONDS = 86400; // 24 hours

function base64UrlEncode(string $data): string
{
    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );
}

function base64UrlDecode(string $data): string|false
{
    $remainder = strlen($data) % 4;

    if ($remainder > 0) {
        $data .= str_repeat("=", 4 - $remainder);
    }

    return base64_decode(
        strtr($data, "-_", "+/"),
        true
    );
}

function generateJWT(array $user): string
{
    $issuedAt = time();

    $header = [
        "alg" => "HS256",
        "typ" => "JWT"
    ];

    $payload = [
        "jti" => bin2hex(random_bytes(16)),
        "iat" => $issuedAt,
        "exp" => $issuedAt + JWT_EXPIRE_SECONDS,
        "user" => [
            "id" => (int)$user["id"],
            "name" => (string)$user["name"],
            "email" => (string)$user["email"],
            "role" => strtolower((string)$user["role"])
        ]
    ];

    $headerEncoded = base64UrlEncode(
        json_encode($header, JSON_UNESCAPED_SLASHES)
    );

    $payloadEncoded = base64UrlEncode(
        json_encode($payload, JSON_UNESCAPED_SLASHES)
    );

    $signature = hash_hmac(
        "sha256",
        $headerEncoded . "." . $payloadEncoded,
        JWT_SECRET,
        true
    );

    return $headerEncoded
        . "."
        . $payloadEncoded
        . "."
        . base64UrlEncode($signature);
}

function verifyJWT(string $token): ?object
{
    $parts = explode(".", $token);

    if (count($parts) !== 3) {
        return null;
    }

    [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;

    $expectedSignature = base64UrlEncode(
        hash_hmac(
            "sha256",
            $headerEncoded . "." . $payloadEncoded,
            JWT_SECRET,
            true
        )
    );

    if (!hash_equals($expectedSignature, $signatureEncoded)) {
        return null;
    }

    $header = json_decode(base64UrlDecode($headerEncoded) ?: '');
    if (!is_object($header) || ($header->alg ?? '') !== 'HS256') return null;
    $payloadJson = base64UrlDecode($payloadEncoded);

    if ($payloadJson === false) {
        return null;
    }

    $payload = json_decode($payloadJson);

    if (!is_object($payload)) {
        return null;
    }

    if (!isset($payload->exp) || time() >= (int)$payload->exp) {
        return null;
    }

    if (
        !isset($payload->user) ||
        !is_object($payload->user) ||
        !isset($payload->user->id) ||
        !is_int($payload->user->id) || $payload->user->id <= 0
    ) {
        return null;
    }

    return $payload;
}
