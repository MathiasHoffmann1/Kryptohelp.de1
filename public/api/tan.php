<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

const TAN_TTL_SECONDS = 3600;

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
    header('Access-Control-Allow-Credentials: true');
}
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$queueFile = tan_queue_file();

if ($method === 'GET') {
    $id = trim((string)($_GET['id'] ?? ''));
    $role = trim((string)($_GET['role'] ?? ''));
    $isAdmin = cryptovault_is_admin_session();
    $currentUserId = cryptovault_current_user_id();

    if ($role === 'admin') {
        cryptovault_require_admin();
        $isAdmin = true;
    }

    $response = with_tan_queue($queueFile, function (array $rows) use ($id, $role, $isAdmin, $currentUserId): array {
        if ($id !== '') {
            foreach ($rows as $row) {
                if (($row['id'] ?? '') === $id) {
                    if (!$isAdmin && ($currentUserId === '' || (string)($row['userId'] ?? '') !== $currentUserId)) {
                        return [$rows, ['ok' => false, 'error' => 'TAN request access denied', '_status' => 403]];
                    }
                    return [$rows, ['ok' => true, 'request' => $row]];
                }
            }
            return [$rows, ['ok' => false, 'error' => 'TAN request not found', '_status' => 404]];
        }

        if ($role === 'admin') {
            usort($rows, fn($a, $b) => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? '')));
            return [$rows, ['ok' => true, 'requests' => array_values($rows)]];
        }

        return [$rows, ['ok' => false, 'error' => 'Missing TAN request id', '_status' => 400]];
    });
    tan_response($response);
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) json_response(['ok' => false, 'error' => 'Invalid JSON body'], 400);

    $action = trim((string)($body['action'] ?? ''));
    $currentUserId = '';
    if ($action === 'create') {
        $currentUserId = cryptovault_require_user();
    } elseif (in_array($action, ['note', 'resolve'], true)) {
        cryptovault_require_admin();
    }

    $response = with_tan_queue($queueFile, function (array $rows) use ($action, $body, $currentUserId): array {
        if ($action === 'create') {
            $request = is_array($body['request'] ?? null) ? $body['request'] : [];
            $now = date(DATE_ATOM);
            $row = [
                'id' => 'tan_' . time() . '_' . bin2hex(random_bytes(4)),
                'type' => tan_text($request['type'] ?? 'request', 64),
                'userId' => tan_text($currentUserId, 128),
                'userName' => tan_text($request['userName'] ?? '', 160),
                'title' => tan_text($request['title'] ?? 'TAN Bestatigung', 160),
                'details' => tan_details($request['details'] ?? []),
                'status' => 'pending',
                'note' => '',
                'noteImageUrl' => '',
                'noteSentAt' => null,
                'createdAt' => $now,
                'resolvedAt' => null,
            ];
            array_unshift($rows, $row);
            return [$rows, ['ok' => true, 'request' => $row]];
        }

        $id = tan_text($body['id'] ?? '', 128);
        if ($id === '') return [$rows, ['ok' => false, 'error' => 'Missing TAN request id', '_status' => 400]];

        $idx = tan_find_index($rows, $id);
        if ($idx === -1) return [$rows, ['ok' => false, 'error' => 'TAN request not found', '_status' => 404]];

        if ($action === 'note') {
            $note = tan_text($body['note'] ?? '', 1200);
            $imageUrlRaw = tan_url_text($body['noteImageUrl'] ?? $body['imageUrl'] ?? '', 8192);
            $imageUrl = tan_image_url($imageUrlRaw);
            if ($imageUrlRaw !== '' && $imageUrl === '') {
                return [$rows, ['ok' => false, 'error' => 'Enter a valid public image link', '_status' => 400]];
            }
            if ($note === '' && $imageUrl === '') {
                return [$rows, ['ok' => false, 'error' => 'Note or image link is required', '_status' => 400]];
            }
            if (!in_array($rows[$idx]['status'] ?? '', ['pending', 'note_sent'], true)) {
                return [$rows, ['ok' => false, 'error' => 'TAN request is already resolved', '_status' => 409]];
            }
            $rows[$idx]['status'] = 'note_sent';
            $rows[$idx]['note'] = $note;
            $rows[$idx]['noteImageUrl'] = $imageUrl;
            $rows[$idx]['noteSentAt'] = date(DATE_ATOM);
            return [$rows, ['ok' => true, 'request' => $rows[$idx]]];
        }

        if ($action === 'resolve') {
            $status = tan_text($body['status'] ?? '', 32);
            if (!in_array($status, ['approved', 'declined'], true)) {
                return [$rows, ['ok' => false, 'error' => 'Invalid TAN status', '_status' => 400]];
            }
            if (($rows[$idx]['status'] ?? '') !== 'note_sent') {
                return [$rows, ['ok' => false, 'error' => 'Send a note before resolving TAN', '_status' => 409]];
            }
            $rows[$idx]['status'] = $status;
            $rows[$idx]['resolvedAt'] = date(DATE_ATOM);
            return [$rows, ['ok' => true, 'request' => $rows[$idx]]];
        }

        return [$rows, ['ok' => false, 'error' => 'Unknown TAN action', '_status' => 400]];
    });
    tan_response($response);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);

function tan_queue_file(): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cryptovault_tan';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir . DIRECTORY_SEPARATOR . 'queue.json';
}

function with_tan_queue(string $file, callable $callback): array
{
    $handle = fopen($file, 'c+');
    if (!$handle) json_response(['ok' => false, 'error' => 'TAN queue unavailable'], 500);

    flock($handle, LOCK_EX);
    rewind($handle);
    $raw = stream_get_contents($handle) ?: '';
    $rows = json_decode($raw, true);
    if (!is_array($rows)) $rows = [];
    $rows = tan_cleanup($rows);

    [$nextRows, $response] = $callback($rows);
    if (!is_array($nextRows)) $nextRows = $rows;

    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, json_encode(array_values($nextRows), JSON_UNESCAPED_SLASHES));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    return $response;
}

function tan_cleanup(array $rows): array
{
    $cutoff = time() - TAN_TTL_SECONDS;
    return array_values(array_filter($rows, function ($row) use ($cutoff) {
        $created = strtotime((string)($row['createdAt'] ?? '')) ?: 0;
        return $created >= $cutoff;
    }));
}

function tan_find_index(array $rows, string $id): int
{
    foreach ($rows as $idx => $row) {
        if (($row['id'] ?? '') === $id) return (int)$idx;
    }
    return -1;
}

function tan_text($value, int $max): string
{
    $text = trim(strip_tags((string)$value));
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}

function tan_image_url($value): string
{
    $url = tan_url_text($value, 8192);
    if ($url === '') return '';
    if (strpos($url, '//') === 0) $url = 'https:' . $url;
    if (!preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) && preg_match('/^[^\s\/]+\.[^\s]+/', $url)) {
        $url = 'https://' . $url;
    }
    $parts = parse_url($url);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = trim((string)($parts['host'] ?? ''));
    return in_array($scheme, ['http', 'https'], true) && $host !== '' ? $url : '';
}

function tan_url_text($value, int $max): string
{
    $text = trim(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $text = preg_replace('/[\x00-\x1F\x7F]/u', '', $text) ?? '';
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}

function tan_details($value): array
{
    if (!is_array($value)) return [];
    $details = [];
    foreach ($value as $item) {
        if (!is_array($item)) continue;
        $label = tan_text($item['label'] ?? '', 80);
        $text = tan_text($item['value'] ?? '', 240);
        if ($label === '' && $text === '') continue;
        $details[] = ['label' => $label, 'value' => $text];
        if (count($details) >= 12) break;
    }
    return $details;
}

function tan_response(array $payload): void
{
    $status = (int)($payload['_status'] ?? 200);
    unset($payload['_status']);
    json_response($payload, $status);
}
