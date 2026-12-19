<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DEVELOPMENT MODE
|--------------------------------------------------------------------------
| ដាក់ false ពេល Production
*/
const API_DEBUG = false;

ini_set('display_errors', API_DEBUG ? '1' : '0');
ini_set('display_startup_errors', API_DEBUG ? '1' : '0');
error_reporting(E_ALL);

/*
|--------------------------------------------------------------------------
| RESPONSE HEADERS
|--------------------------------------------------------------------------
*/
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header(
    'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS'
);
header(
    'Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With'
);

/*
|--------------------------------------------------------------------------
| PREFLIGHT REQUEST
|--------------------------------------------------------------------------
*/
$requestMethod =
    strtoupper(
        (string)($_SERVER['REQUEST_METHOD'] ?? 'GET')
    );

if ($requestMethod === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/*
|--------------------------------------------------------------------------
| REQUIRED FILES
|--------------------------------------------------------------------------
*/
$databaseFile =
    __DIR__ . '/database.php';

$authFile =
    dirname(__DIR__) . '/middleware/auth.php';

if (!is_file($databaseFile)) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'database.php was not found',
        'debug' => API_DEBUG
            ? ['path' => $databaseFile]
            : null
    ]);

    exit;
}

if (!is_file($authFile)) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'auth.php was not found',
        'debug' => API_DEBUG
            ? ['path' => $authFile]
            : null
    ]);

    exit;
}

require_once $databaseFile;
require_once $authFile;
require_once dirname(__DIR__,2) . '/lib/media.php';

/*
|--------------------------------------------------------------------------
| DATABASE VALIDATION
|--------------------------------------------------------------------------
*/
if (
    !isset($pdo)
    || !$pdo instanceof PDO
) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database connection is not available',
        'debug' => API_DEBUG
            ? [
                'expected_variable' => '$pdo',
                'database_file' => $databaseFile
            ]
            : null
    ]);

    exit;
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$pdo->setAttribute(
    PDO::ATTR_DEFAULT_FETCH_MODE,
    PDO::FETCH_ASSOC
);

$pdo->setAttribute(
    PDO::ATTR_EMULATE_PREPARES,
    false
);

/*
|--------------------------------------------------------------------------
| RESPONSE FUNCTIONS
|--------------------------------------------------------------------------
*/
function respond(
    array $payload,
    int $status = 200
): never {
    http_response_code($status);

    $json =
        json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE
        );

    if ($json === false) {
        http_response_code(500);

        echo '{"success":false,"message":"Unable to encode JSON response"}';
        exit;
    }

    echo $json;
    exit;
}

function ok(
    mixed $data = null,
    string $message = 'Success',
    int $status = 200
): never {
    respond([
        'success' => true,
        'message' => $message,
        'data' => $data
    ], $status);
}

function fail(
    string $message,
    int $status = 400,
    array $errors = []
): never {
    $payload = [
        'success' => false,
        'message' => $message
    ];

    if ($errors !== []) {
        $payload['errors'] = $errors;
    }

    respond($payload, $status);
}

/*
|--------------------------------------------------------------------------
| REQUEST BODY
|--------------------------------------------------------------------------
*/
function body(): array
{
    $rawBody =
        file_get_contents('php://input');

    if ($rawBody === false) {
        fail(
            'Unable to read request body',
            400
        );
    }

    $rawBody = trim($rawBody);

    if ($rawBody === '') {
        return [];
    }

    try {
        $data =
            json_decode(
                $rawBody,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
    } catch (JsonException $exception) {
        fail(
            'Invalid JSON body',
            400,
            API_DEBUG
                ? [
                    'json_error' =>
                        $exception->getMessage()
                ]
                : []
        );
    }

    if (!is_array($data)) {
        fail(
            'JSON body must be an object',
            400
        );
    }

    return $data;
}

/*
|--------------------------------------------------------------------------
| AUTHORIZATION HEADER
|--------------------------------------------------------------------------
*/
function authorizationHeader(): string
{
    $header = '';

    if (
        isset($_SERVER['HTTP_AUTHORIZATION'])
        && is_string($_SERVER['HTTP_AUTHORIZATION'])
    ) {
        $header =
            $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (
        isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])
        && is_string(
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        )
    ) {
        $header =
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (
        function_exists('getallheaders')
    ) {
        $headers = getallheaders();

        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (
                    strtolower((string)$name)
                    === 'authorization'
                ) {
                    $header = (string)$value;
                    break;
                }
            }
        }
    }

    return trim($header);
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/
function authUser(
    bool $required = true
): ?object {
    $authorization =
        authorizationHeader();

    if (
        !$required
        && $authorization === ''
    ) {
        return null;
    }

    if ($authorization === '') {
        fail(
            'Authorization token is required',
            401
        );
    }

    if (!function_exists('authenticate')) {
        fail(
            'Authentication service is not available',
            500
        );
    }

    try {
        $decoded = authenticate();
    } catch (Throwable $exception) {
        error_log(
            'Authentication error: '
            . $exception->getMessage()
        );

        fail(
            'Invalid or expired token',
            401
        );
    }

    if (
        !is_object($decoded)
        || !isset($decoded->user)
        || !is_object($decoded->user)
    ) {
        fail(
            'Invalid authentication data',
            401
        );
    }

    return $decoded->user;
}

function requireRole(
    array $roles
): object {
    $user = authUser(true);

    $allowedRoles =
        array_map(
            static fn(mixed $role): string =>
                strtolower(
                    trim((string)$role)
                ),
            $roles
        );

    $userRole =
        strtolower(
            trim(
                (string)($user->role ?? '')
            )
        );

    if (
        $userRole === ''
        || !in_array(
            $userRole,
            $allowedRoles,
            true
        )
    ) {
        fail(
            'Forbidden',
            403
        );
    }

    return $user;
}

/*
|--------------------------------------------------------------------------
| PARAMETERS
|--------------------------------------------------------------------------
*/
function idParam(
    string $name = 'id'
): int {
    return max(
        0,
        (int)($_GET[$name] ?? 0)
    );
}

function pagination(): array
{
    $page =
        max(
            1,
            (int)($_GET['page'] ?? 1)
        );

    $limit =
        min(
            100,
            max(
                1,
                (int)($_GET['limit'] ?? 20)
            )
        );

    $offset =
        ($page - 1) * $limit;

    return [
        $page,
        $limit,
        $offset
    ];
}

function stringOrNull(mixed $value, int $maxLength = 500): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim((string)$value);

    if ($value === '') {
        return null;
    }

    if (mb_strlen($value) > $maxLength) {
        fail('A supplied value is too long', 422);
    }

    return $value;
}

function requireAllowedValue(string $value, array $allowed, string $field): string
{
    if (!in_array($value, $allowed, true)) {
        fail("Invalid {$field}", 422);
    }

    return $value;
}

function requireHotelAccess(PDO $pdo, object $user, int $hotelId): void
{
    $role = strtolower((string)($user->role ?? ''));

    if ($role === 'admin') {
        return;
    }

    $hotel = $pdo->prepare('SELECT id FROM hotels WHERE id = ? LIMIT 1');
    $hotel->execute([$hotelId]);
    if (!$hotel->fetchColumn()) {
        fail('Hotel not found', 404);
    }

    $assignment = $pdo->prepare('SELECT hotel_id FROM users WHERE id = ? LIMIT 1');
    $assignment->execute([(int)$user->id]);
    $assignedHotelId = (int)$assignment->fetchColumn();
    if (!in_array($role, ['manager', 'staff'], true) || $assignedHotelId !== $hotelId) {
        fail('Forbidden', 403);
    }
}

/*
|--------------------------------------------------------------------------
| DATABASE / SERVER ERROR
|--------------------------------------------------------------------------
*/
function dbError(
    Throwable $exception
): never {
    if ($exception instanceof WbDomainError) fail($exception->getMessage(), $exception->http);
    error_log(
        sprintf(
            'API error: %s in %s:%d',
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine()
        )
    );

    $payload = [
        'success' => false,
        'message' => 'Internal server error'
    ];

    if (API_DEBUG) {
        $payload['debug'] = [
            'type' =>
                get_class($exception),

            'error' =>
                $exception->getMessage(),

            'file' =>
                $exception->getFile(),

            'line' =>
                $exception->getLine()
        ];
    }

    respond(
        $payload,
        500
    );
}

/*
|--------------------------------------------------------------------------
| GLOBAL UNCAUGHT ERROR HANDLER
|--------------------------------------------------------------------------
*/
set_exception_handler(
    static function (
        Throwable $exception
    ): never {
        dbError($exception);
    }
);
