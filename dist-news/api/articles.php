<?php
declare(strict_types=1);

session_start();

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'https://kryptohelp.de',
    'https://www.kryptohelp.de',
    'https://news.kryptohelp.de',
    'http://localhost:5173',
    'http://127.0.0.1:5173',
];

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Credentials: true');
}

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

const NEWS_ARTICLES_FILE = __DIR__ . '/../data/articles.json';

// Set NEWS_ADMIN_PASSWORD_HASH on the server, or paste a generated hash here.
// Generate with: php -r "echo password_hash('your-new-news-password', PASSWORD_DEFAULT), PHP_EOL;"
const NEWS_ADMIN_PASSWORD_HASH = '';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    json_response(['ok' => true, 'articles' => load_articles()]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$body = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($body)) {
    json_response(['ok' => false, 'error' => 'Invalid JSON body'], 400);
}

$action = (string)($body['action'] ?? '');

if ($action === 'login') {
    if (!admin_password_ok((string)($body['password'] ?? ''))) {
        json_response(['ok' => false, 'error' => 'Incorrect password'], 401);
    }

    $_SESSION['news_admin'] = true;
    json_response(['ok' => true]);
}

if ($action === 'save') {
    $hasSession = !empty($_SESSION['news_admin']);
    $hasPassword = admin_password_ok((string)($body['password'] ?? ''));

    if (!$hasSession && !$hasPassword) {
        json_response(['ok' => false, 'error' => 'Unauthorized'], 401);
    }

    $articles = $body['articles'] ?? null;
    if (!is_array($articles)) {
        json_response(['ok' => false, 'error' => 'Missing articles'], 400);
    }

    $normalized = normalize_articles($articles);
    save_articles($normalized);
    json_response(['ok' => true, 'articles' => $normalized]);
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);

function admin_password_ok(string $password): bool
{
    $hash = trim((string)(getenv('NEWS_ADMIN_PASSWORD_HASH') ?: NEWS_ADMIN_PASSWORD_HASH));
    if ($hash === '') return false;
    return password_verify($password, $hash);
}

function load_articles(): array
{
    if (!is_file(NEWS_ARTICLES_FILE)) return [];
    $decoded = json_decode(file_get_contents(NEWS_ARTICLES_FILE) ?: '', true);
    if (isset($decoded['articles']) && is_array($decoded['articles'])) return normalize_articles($decoded['articles']);
    if (is_array($decoded)) return normalize_articles($decoded);
    return [];
}

function save_articles(array $articles): void
{
    $dir = dirname(NEWS_ARTICLES_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        json_response(['ok' => false, 'error' => 'Could not create data directory'], 500);
    }

    $payload = json_encode(['articles' => $articles], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($payload === false || file_put_contents(NEWS_ARTICLES_FILE, $payload, LOCK_EX) === false) {
        json_response(['ok' => false, 'error' => 'Could not write articles file'], 500);
    }
}

function normalize_articles(array $rows): array
{
    $articles = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $title = trim((string)($row['title'] ?? ''));
        $slug = slugify((string)($row['slug'] ?? $title));
        if ($title === '' || $slug === '') continue;

        $body = [];
        foreach (($row['body'] ?? []) as $block) {
            if (!is_array($block)) continue;
            $text = trim((string)($block['text'] ?? ''));
            if ($text === '') continue;
            $body[] = [
                'type' => (($block['type'] ?? '') === 'heading') ? 'heading' : 'paragraph',
                'text' => $text,
            ];
        }

        $articles[] = [
            'id' => trim((string)($row['id'] ?? ('article_' . uniqid()))),
            'slug' => $slug,
            'title' => $title,
            'excerpt' => trim((string)($row['excerpt'] ?? '')),
            'category' => trim((string)($row['category'] ?? 'News')),
            'author' => trim((string)($row['author'] ?? 'KryptoHelp Redaktion')),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($row['date'] ?? '')) ? (string)$row['date'] : date('Y-m-d'),
            'image' => trim((string)($row['image'] ?? '/news-assets/kryptohelp-ezb.png')),
            'imageAlt' => trim((string)($row['imageAlt'] ?? $title)),
            'body' => $body,
            'published' => ($row['published'] ?? true) !== false,
            'updatedAt' => trim((string)($row['updatedAt'] ?? date(DATE_ATOM))),
        ];
    }

    usort($articles, fn($left, $right) => strcmp((string)$right['date'], (string)$left['date']));
    return $articles;
}

function slugify(string $value): string
{
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) $value = $converted;
    }
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?: '';
    return trim($value, '-');
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
