<?php

declare(strict_types=1);

require_once dirname(__DIR__) . "/config/jwt.php";

function sendAuthError(int $statusCode, string $message): never
{
    http_response_code($statusCode);

    echo json_encode([
        "success" => false,
        "message" => $message
    ]);

    exit;
}

function getAuthorizationHeader(): string
{
    $header = "";

    if (isset($_SERVER["HTTP_AUTHORIZATION"])) {
        $header = trim((string)$_SERVER["HTTP_AUTHORIZATION"]);
    } elseif (isset($_SERVER["REDIRECT_HTTP_AUTHORIZATION"])) {
        $header = trim(
            (string)$_SERVER["REDIRECT_HTTP_AUTHORIZATION"]
        );
    } elseif (isset($_SERVER["AUTHORIZATION"])) {
        $header = trim((string)$_SERVER["AUTHORIZATION"]);
    } elseif (function_exists("getallheaders")) {
        $headers = getallheaders();

        foreach ($headers as $key => $value) {
            if (strtolower((string)$key) === "authorization") {
                $header = trim((string)$value);
                break;
            }
        }
    }

    return $header;
}

function authenticate(): object
{
    $authorization = getAuthorizationHeader();

    if ($authorization === "") {
        sendAuthError(
            401,
            "Authorization token is required"
        );
    }

    if (
        !preg_match(
            "/^Bearer\s+(\S+)$/i",
            $authorization,
            $matches
        )
    ) {
        sendAuthError(
            401,
            "Authorization format must be: Bearer token"
        );
    }

    $token = trim($matches[1] ?? "");

    if ($token === "") {
        sendAuthError(401, "Token is empty");
    }

    $decoded = verifyJWT($token);

    if ($decoded === null) {
        sendAuthError(
            401,
            "Invalid or expired JWT token"
        );
    }

    global $pdo;
    $session = $pdo->prepare('SELECT user_id FROM api_sessions WHERE token_hash=? AND expires_at>NOW()');
    $session->execute([hash('sha256', $token)]);
    $sessionUserId = $session->fetchColumn();
    if ($sessionUserId === false || (int)$sessionUserId !== (int)$decoded->user->id) sendAuthError(401, 'Session expired. Please sign in again.');
    $decoded->user = (object)wbActor($pdo, (int)$decoded->user->id);
    return $decoded;
}
