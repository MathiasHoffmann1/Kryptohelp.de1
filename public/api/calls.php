<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

const CALL_PRESENCE_TTL_SECONDS = 90;
const CALL_RING_TIMEOUT_SECONDS = 90;
const CALL_RETENTION_SECONDS = 43200;

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'https://kryptohelp.de',
    'https://www.kryptohelp.de',
    'https://wallet.kryptohelp.de',
    'https://xn--zurck-mva.kryptohelp.de',
];
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $pdo = db();
    ensure_call_store_table($pdo);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Call service database unavailable'], 500);
}

if ($method === 'GET') {
    $participantId = call_text($_GET['participantId'] ?? '', 128);
    $response = with_call_store($pdo, function (array $store) use ($participantId): array {
        return [$store, call_snapshot($store, $participantId)];
    });
    call_response($response);
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) json_response(['ok' => false, 'error' => 'Invalid JSON body'], 400);

    $action = call_text($body['action'] ?? '', 40);
    $response = with_call_store($pdo, function (array $store) use ($action, $body): array {
        if ($action === 'heartbeat') {
            $participant = is_array($body['participant'] ?? null) ? $body['participant'] : [];
            $id = call_text($participant['id'] ?? '', 128);
            if ($id === '') return [$store, call_error('Missing participant id', 400)];

            if (array_key_exists('online', $participant) && !$participant['online']) {
                unset($store['presence'][$id]);
            } else {
                $store['presence'][$id] = [
                    'id' => $id,
                    'name' => call_text($participant['name'] ?? '', 160),
                    'role' => in_array(($participant['role'] ?? ''), ['admin', 'user'], true) ? $participant['role'] : 'user',
                    'lastSeen' => date(DATE_ATOM),
                ];
            }
            return [$store, call_snapshot($store, $id)];
        }

        if ($action === 'create') {
            $callerId = call_text($body['callerId'] ?? '', 128);
            $calleeId = call_text($body['calleeId'] ?? '', 128);
            if ($callerId === '' || $calleeId === '' || $callerId === $calleeId) {
                return [$store, call_error('Invalid call participants', 400)];
            }

            $activeStatuses = ['ringing', 'active'];
            foreach ($store['calls'] as $row) {
                if (!in_array($row['status'] ?? '', $activeStatuses, true)) continue;
                if (in_array($callerId, [$row['callerId'] ?? '', $row['calleeId'] ?? ''], true)
                    || in_array($calleeId, [$row['callerId'] ?? '', $row['calleeId'] ?? ''], true)) {
                    return [$store, call_error('One of the participants is already in a call', 409)];
                }
            }

            if (!isset($store['presence'][$calleeId])) {
                return [$store, call_error('The recipient is offline', 409)];
            }

            $now = date(DATE_ATOM);
            $call = [
                'id' => 'call_' . time() . '_' . bin2hex(random_bytes(5)),
                'callerId' => $callerId,
                'callerName' => call_text($body['callerName'] ?? '', 160),
                'callerRole' => ($body['callerRole'] ?? '') === 'admin' ? 'admin' : 'user',
                'calleeId' => $calleeId,
                'calleeName' => call_text($body['calleeName'] ?? '', 160),
                'calleeRole' => ($body['calleeRole'] ?? '') === 'admin' ? 'admin' : 'user',
                'status' => 'ringing',
                'offer' => null,
                'answer' => null,
                'candidates' => [],
                'createdAt' => $now,
                'updatedAt' => $now,
                'endedAt' => null,
            ];
            array_unshift($store['calls'], $call);
            return [$store, ['ok' => true, 'call' => $call]];
        }

        if ($action === 'update') {
            $callId = call_text($body['callId'] ?? '', 160);
            $actorId = call_text($body['actorId'] ?? '', 128);
            if ($callId === '' || $actorId === '') return [$store, call_error('Missing call update data', 400)];

            $idx = call_find_index($store['calls'], $callId);
            if ($idx === -1) return [$store, call_error('Call not found', 404)];
            $call = $store['calls'][$idx];
            if (!in_array($actorId, [$call['callerId'] ?? '', $call['calleeId'] ?? ''], true)) {
                return [$store, call_error('Not allowed to update this call', 403)];
            }

            if (array_key_exists('offer', $body) && is_array($body['offer'])) {
                $offer = call_session_description($body['offer']);
                if (!$offer) return [$store, call_error('The call offer is invalid', 400)];
                $call['offer'] = $offer;
            }
            if (array_key_exists('answer', $body) && is_array($body['answer'])) {
                $answer = call_session_description($body['answer']);
                if (!$answer) return [$store, call_error('The call answer is invalid', 400)];
                $call['answer'] = $answer;
            }
            if (array_key_exists('candidate', $body) && is_array($body['candidate'])) {
                $candidate = call_candidate($body['candidate']);
                if ($candidate) {
                    $candidate['id'] = 'ice_' . bin2hex(random_bytes(6));
                    $candidate['actorId'] = $actorId;
                    $candidate['createdAt'] = date(DATE_ATOM);
                    $call['candidates'][] = $candidate;
                    $call['candidates'] = array_slice($call['candidates'], -120);
                }
            }
            if (array_key_exists('status', $body)) {
                $status = call_text($body['status'], 32);
                $allowed = ['ringing', 'active', 'declined', 'ended', 'failed', 'missed'];
                if (!in_array($status, $allowed, true)) return [$store, call_error('Invalid call status', 400)];
                $call['status'] = $status;
                if (in_array($status, ['declined', 'ended', 'failed', 'missed'], true)) {
                    $call['endedAt'] = date(DATE_ATOM);
                }
            }
            $call['updatedAt'] = date(DATE_ATOM);
            $store['calls'][$idx] = $call;
            return [$store, ['ok' => true, 'call' => $call]];
        }

        return [$store, call_error('Unknown call action', 400)];
    });
    call_response($response);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);

function ensure_call_store_table(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS call_service_state (
        state_key VARCHAR(40) PRIMARY KEY,
        state_json LONGTEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $stmt = $pdo->prepare('INSERT IGNORE INTO call_service_state (state_key, state_json) VALUES (?, ?)');
    $stmt->execute(['global', json_encode(['presence' => [], 'calls' => []], JSON_UNESCAPED_SLASHES)]);
}

function with_call_store(PDO $pdo, callable $callback): array
{
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT state_json FROM call_service_state WHERE state_key = ? FOR UPDATE');
        $stmt->execute(['global']);
        $raw = (string)($stmt->fetchColumn() ?: '');
        $store = json_decode($raw, true);
        if (!is_array($store)) $store = [];
        $store = call_cleanup($store);

        [$nextStore, $response] = $callback($store);
        if (!is_array($nextStore)) $nextStore = $store;

        $stmt = $pdo->prepare('UPDATE call_service_state SET state_json = ? WHERE state_key = ?');
        $stmt->execute([json_encode($nextStore, JSON_UNESCAPED_SLASHES), 'global']);
        $pdo->commit();
        return $response;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Call service unavailable'], 500);
    }
}

function call_cleanup(array $store): array
{
    $presence = is_array($store['presence'] ?? null) ? $store['presence'] : [];
    $calls = is_array($store['calls'] ?? null) ? $store['calls'] : [];
    $presenceCutoff = time() - CALL_PRESENCE_TTL_SECONDS;
    foreach ($presence as $id => $row) {
        $lastSeen = strtotime((string)($row['lastSeen'] ?? '')) ?: 0;
        if ($lastSeen < $presenceCutoff) unset($presence[$id]);
    }

    $retentionCutoff = time() - CALL_RETENTION_SECONDS;
    foreach ($calls as &$call) {
        $created = strtotime((string)($call['createdAt'] ?? '')) ?: 0;
        if (($call['status'] ?? '') === 'ringing' && $created < time() - CALL_RING_TIMEOUT_SECONDS) {
            $call['status'] = 'missed';
            $call['endedAt'] = date(DATE_ATOM);
            $call['updatedAt'] = date(DATE_ATOM);
        }
    }
    unset($call);
    $calls = array_values(array_filter($calls, function ($call) use ($retentionCutoff) {
        $updated = strtotime((string)($call['updatedAt'] ?? $call['createdAt'] ?? '')) ?: 0;
        return $updated >= $retentionCutoff;
    }));

    return ['presence' => $presence, 'calls' => $calls];
}

function call_snapshot(array $store, string $participantId): array
{
    $calls = $store['calls'] ?? [];
    if ($participantId !== '') {
        $calls = array_values(array_filter($calls, fn($row) =>
            ($row['callerId'] ?? '') === $participantId || ($row['calleeId'] ?? '') === $participantId
        ));
    }
    usort($calls, fn($a, $b) => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? '')));
    return [
        'ok' => true,
        'online' => array_values($store['presence'] ?? []),
        'calls' => $calls,
        'serverTime' => date(DATE_ATOM),
    ];
}

function call_find_index(array $calls, string $id): int
{
    foreach ($calls as $idx => $call) {
        if (($call['id'] ?? '') === $id) return (int)$idx;
    }
    return -1;
}

function call_session_description(array $value): ?array
{
    $type = call_text($value['type'] ?? '', 16);
    $sdp = trim((string)($value['sdp'] ?? ''));
    if (!in_array($type, ['offer', 'answer'], true) || $sdp === '' || strlen($sdp) > 200000) return null;
    if (strpos($sdp, "\n") === false && strpos($sdp, '\\n') !== false) {
        $sdp = str_replace(['\\r\\n', '\\n', '\\r'], "\n", $sdp);
    }
    $lines = preg_split('/\r\n|\r|\n/', $sdp) ?: [];
    $lines = array_values(array_filter(array_map('trim', $lines), fn($line) => $line !== ''));
    if (!$lines || $lines[0] !== 'v=0') return null;
    foreach ($lines as $line) {
        if (!preg_match('/^[a-z]=/i', $line)) return null;
    }
    return ['type' => $type, 'sdp' => implode("\r\n", $lines) . "\r\n"];
}

function call_candidate(array $value): ?array
{
    $candidate = trim((string)($value['candidate'] ?? ''));
    if ($candidate === '' || strlen($candidate) > 8192) return null;
    return [
        'candidate' => $candidate,
        'sdpMid' => isset($value['sdpMid']) ? call_text($value['sdpMid'], 80) : null,
        'sdpMLineIndex' => isset($value['sdpMLineIndex']) ? (int)$value['sdpMLineIndex'] : null,
        'usernameFragment' => isset($value['usernameFragment']) ? call_text($value['usernameFragment'], 160) : null,
    ];
}

function call_text($value, int $max): string
{
    $text = trim(strip_tags((string)$value));
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}

function call_error(string $message, int $status): array
{
    return ['ok' => false, 'error' => $message, '_status' => $status];
}

function call_response(array $payload): void
{
    $status = (int)($payload['_status'] ?? 200);
    unset($payload['_status']);
    json_response($payload, $status);
}
