<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
$user = authUser();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        preg_match('/^Bearer\s+(\S+)$/i', getAuthorizationHeader(), $matches);
        $current = hash('sha256', $matches[1] ?? '');
        $query = $pdo->prepare('SELECT token_hash,created_at,expires_at FROM api_sessions WHERE user_id=? AND expires_at>NOW() ORDER BY created_at DESC');
        $query->execute([(int)$user->id]);
        $items = [];
        foreach ($query->fetchAll() as $row) {
            $items[] = [
                'session_id' => $row['token_hash'],
                'current' => hash_equals($current, $row['token_hash']),
                'created_at' => $row['created_at'],
                'expires_at' => $row['expires_at']
            ];
        }
        ok(['items' => $items], 'Active sessions loaded');
    }
    if ($method === 'DELETE') {
        $input = body();
        $sessionId = (string)($input['session_id'] ?? '');
        wbAssert((bool)preg_match('/^[a-f0-9]{64}$/D', $sessionId), 'Invalid session', 422);
        // Ownership is part of the DELETE; IDs never grant access to other accounts.
        $query = $pdo->prepare('DELETE FROM api_sessions WHERE token_hash=? AND user_id=?');
        $query->execute([$sessionId, (int)$user->id]);
        ok(null, 'Session revoked');
    }
    fail('Method not allowed', 405);
} catch (Throwable $error) { dbError($error); }
