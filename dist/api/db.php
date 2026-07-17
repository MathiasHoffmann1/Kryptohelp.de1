<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

const DEFAULT_TRANSFER_LIMIT_EUR = 1000;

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

try {
    $pdo = db();
    ensure_auxiliary_tables($pdo);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => 'Database connection failed'], 500);
}

if ($method === 'GET') {
    $action = api_text($_GET['action'] ?? 'public', 40);
    try {
        if ($action === 'admin') {
            cryptovault_require_admin();
            json_response(['ok' => true, 'db' => load_wallet_db($pdo), 'scope' => 'admin']);
        }

        if ($action === 'user') {
            $userId = cryptovault_require_user();
            json_response(['ok' => true, 'db' => load_user_wallet_db($pdo, $userId), 'scope' => 'user']);
        }

        if ($action === 'session') {
            if (cryptovault_is_admin_session()) {
                json_response(['ok' => true, 'db' => load_wallet_db($pdo), 'scope' => 'admin']);
            }
            $userId = cryptovault_current_user_id();
            if ($userId !== '') {
                json_response(['ok' => true, 'db' => load_user_wallet_db($pdo, $userId), 'scope' => 'user']);
            }
            json_response(['ok' => true, 'db' => load_public_wallet_db($pdo), 'scope' => 'public']);
        }

        json_response(['ok' => true, 'db' => load_public_wallet_db($pdo), 'scope' => 'public']);
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => 'Database load failed'], 500);
    }
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) json_response(['ok' => false, 'error' => 'Invalid JSON body'], 400);

    $action = api_text($body['action'] ?? '', 40);

    try {
        if ($action === 'admin-login') {
            $password = (string)($body['password'] ?? '');
            if (!cryptovault_admin_password_ok($password)) {
                json_response(['ok' => false, 'error' => 'Incorrect admin password'], 403);
            }
            cryptovault_set_admin_session();
            json_response(['ok' => true, 'db' => load_wallet_db($pdo), 'scope' => 'admin']);
        }

        if ($action === 'admin-logout') {
            cryptovault_clear_session();
            json_response(['ok' => true]);
        }

        if ($action === 'login') {
            login_wallet_user($pdo, $body);
        }

        if ($action === 'register') {
            register_wallet_user($pdo, $body);
        }

        if ($action === 'logout') {
            cryptovault_clear_session();
            json_response(['ok' => true, 'db' => load_public_wallet_db($pdo), 'scope' => 'public']);
        }

        $walletDb = $body['db'] ?? $body;
        if (!is_array($walletDb)) json_response(['ok' => false, 'error' => 'Missing db payload'], 400);

        if ($action === 'save-admin' || ($action === '' && cryptovault_is_admin_session())) {
            cryptovault_require_admin();
            $options = [
                'replace' => !empty($body['_replace']),
                'deletedUserIds' => normalize_string_list($body['_deletedUserIds'] ?? []),
            ];
            save_wallet_db($pdo, normalize_wallet_db($walletDb), $options);
            json_response(['ok' => true, 'db' => load_wallet_db($pdo), 'scope' => 'admin']);
        }

        if ($action === 'save-user' || $action === '') {
            $userId = cryptovault_require_user();
            save_user_wallet_db($pdo, normalize_wallet_db($walletDb), $userId);
            json_response(['ok' => true, 'db' => load_user_wallet_db($pdo, $userId), 'scope' => 'user']);
        }

        json_response(['ok' => false, 'error' => 'Unknown action'], 400);
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => 'Database request failed'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);

function api_text($value, int $max): string
{
    $text = trim(strip_tags((string)$value));
    return strlen($text) > $max ? substr($text, 0, $max) : $text;
}

function load_app_settings(PDO $pdo): array
{
    $settings = [];
    foreach ($pdo->query('SELECT setting_key, value_json FROM app_settings') as $row) {
        $settings[$row['setting_key']] = json_read($row['value_json']);
    }
    return array_merge(['appName' => 'CryptoVault', 'currency' => 'EUR', 'usdToEur' => 1], $settings);
}

function load_crypto_prices(PDO $pdo): array
{
    $prices = [];
    foreach ($pdo->query('SELECT * FROM crypto_prices ORDER BY symbol') as $row) {
        $prices[$row['symbol']] = [
            'name' => $row['name'],
            'price' => (float)$row['price'],
            'change24h' => (float)$row['change_24h'],
        ];
    }
    return $prices;
}

function load_public_wallet_db(PDO $pdo): array
{
    return [
        'appSettings' => load_app_settings($pdo),
        'cryptoPrices' => load_crypto_prices($pdo),
        'pendingTransactions' => [],
        'pendingBankRequests' => [],
        'pendingBankTransfers' => [],
        'investmentSubmissions' => [],
        'users' => [],
    ];
}

function load_user_wallet_db(PDO $pdo, string $userId): array
{
    $db = load_wallet_db($pdo);
    $user = find_user_by_id($db['users'] ?? [], $userId);
    if (!$user) {
        cryptovault_clear_session();
        json_response(['ok' => false, 'error' => 'User session is no longer valid'], 401);
    }

    return [
        'appSettings' => $db['appSettings'] ?? [],
        'cryptoPrices' => $db['cryptoPrices'] ?? [],
        'pendingTransactions' => filter_user_rows($db['pendingTransactions'] ?? [], $userId),
        'pendingBankRequests' => array_map('sanitize_bank_request', filter_user_rows($db['pendingBankRequests'] ?? [], $userId)),
        'pendingBankTransfers' => filter_user_rows($db['pendingBankTransfers'] ?? [], $userId),
        'investmentSubmissions' => filter_user_rows($db['investmentSubmissions'] ?? [], $userId),
        'users' => [sanitize_user_for_client($user)],
    ];
}

function find_user_by_id(array $users, string $userId): ?array
{
    foreach ($users as $user) {
        if (is_array($user) && (string)($user['id'] ?? '') === $userId) return $user;
    }
    return null;
}

function filter_user_rows(array $rows, string $userId): array
{
    return array_values(array_filter($rows, fn($row) => is_array($row) && (string)($row['userId'] ?? '') === $userId));
}

function sanitize_user_for_client(array $user): array
{
    unset($user['pin']);
    if (isset($user['bankAccount']) && is_array($user['bankAccount'])) {
        unset($user['bankAccount']['bankPassword']);
    }
    return $user;
}

function sanitize_bank_request(array $row): array
{
    unset($row['bankPassword']);
    return $row;
}

function sanitize_bank_account($value): ?array
{
    if (!is_array($value)) return null;
    unset($value['bankPassword']);
    return $value;
}

function login_wallet_user(PDO $pdo, array $body): void
{
    $email = normalize_email($body['email'] ?? $body['user']['email'] ?? '');
    $birthday = api_text($body['birthday'] ?? $body['user']['birthday'] ?? '', 20);
    if ($email === '' || $birthday === '') {
        json_response(['ok' => false, 'error' => 'Email and birthday are required'], 400);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? AND birthday = ? LIMIT 1');
    $stmt->execute([$email, $birthday]);
    $userId = (string)($stmt->fetchColumn() ?: '');
    if ($userId === '') {
        json_response(['ok' => false, 'error' => 'Invalid credentials'], 401);
    }

    cryptovault_set_user_session($userId);
    $db = load_user_wallet_db($pdo, $userId);
    json_response(['ok' => true, 'db' => $db, 'user' => $db['users'][0] ?? null, 'scope' => 'user']);
}

function register_wallet_user(PDO $pdo, array $body): void
{
    $input = is_array($body['user'] ?? null) ? $body['user'] : $body;
    $name = api_text($input['name'] ?? '', 160);
    $email = normalize_email($input['email'] ?? '');
    $phone = api_text($input['phone'] ?? '', 80);
    $birthday = api_text($input['birthday'] ?? '', 20);

    if ($name === '' || $email === '' || $phone === '' || $birthday === '') {
        json_response(['ok' => false, 'error' => 'Name, email, phone, and birthday are required'], 400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_response(['ok' => false, 'error' => 'Enter a valid email address'], 400);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?');
    $stmt->execute([$email]);
    if ((int)$stmt->fetchColumn() > 0) {
        json_response(['ok' => false, 'error' => 'Email is already registered'], 409);
    }

    $userId = 'usr_' . substr((string)time(), -5) . bin2hex(random_bytes(2));
    $createdOrder = (int)$pdo->query('SELECT COALESCE(MAX(created_order), -1) + 1 FROM users')->fetchColumn();
    $hasExtra = column_exists($pdo, 'users', 'extra_json');
    $extra = [
        'transferLimit' => DEFAULT_TRANSFER_LIMIT_EUR,
        'profileVerifications' => ['email' => false, 'phone' => false],
    ];

    $pdo->beginTransaction();
    try {
        if ($hasExtra) {
            $stmt = $pdo->prepare('INSERT INTO users (id, name, email, phone, birthday, pin, bank_account_json, extra_json, created_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $name, $email, $phone, $birthday, '', null, json_value($extra), $createdOrder]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO users (id, name, email, phone, birthday, pin, bank_account_json, created_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $name, $email, $phone, $birthday, '', null, $createdOrder]);
        }
        $walletStmt = $pdo->prepare('INSERT INTO wallets (user_id, symbol, address, balance) VALUES (?, ?, ?, ?)');
        $walletStmt->execute([$userId, 'BTC', '', 0]);
        $walletStmt->execute([$userId, 'ETH', '', 0]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Could not create account'], 500);
    }

    cryptovault_set_user_session($userId);
    $db = load_user_wallet_db($pdo, $userId);
    json_response(['ok' => true, 'db' => $db, 'user' => $db['users'][0] ?? null, 'scope' => 'user']);
}

function save_user_wallet_db(PDO $pdo, array $incomingDb, string $userId): void
{
    $existing = load_wallet_db($pdo);
    $existingUser = find_user_by_id($existing['users'] ?? [], $userId);
    if (!$existingUser) {
        cryptovault_clear_session();
        json_response(['ok' => false, 'error' => 'User session is no longer valid'], 401);
    }

    $incomingUser = find_user_by_id($incomingDb['users'] ?? [], $userId);
    if ($incomingUser) {
        $incomingUser['id'] = $userId;
        $incomingUser['pin'] = $existingUser['pin'] ?? '';
        if (isset($incomingUser['bankAccount']) && is_array($incomingUser['bankAccount'])) {
            unset($incomingUser['bankAccount']['bankPassword']);
        }
        foreach ($existing['users'] as $idx => $user) {
            if (is_array($user) && (string)($user['id'] ?? '') === $userId) {
                $existing['users'][$idx] = merge_user_row($user, $incomingUser);
                break;
            }
        }
    }

    foreach (['pendingTransactions', 'pendingBankRequests', 'pendingBankTransfers', 'investmentSubmissions'] as $collection) {
        if (array_key_exists($collection, $incomingDb)) {
            $existing[$collection] = merge_user_owned_collection(
                $existing[$collection] ?? [],
                is_array($incomingDb[$collection]) ? $incomingDb[$collection] : [],
                $userId
            );
        }
    }

    save_wallet_db($pdo, $existing);
}

function merge_user_owned_collection(array $existingRows, array $incomingRows, string $userId): array
{
    $merged = [];
    foreach ($existingRows as $row) {
        if (!is_array($row) || empty($row['id'])) continue;
        $merged[(string)$row['id']] = $row;
    }

    foreach ($incomingRows as $row) {
        if (!is_array($row)) continue;
        if ((string)($row['userId'] ?? '') !== $userId) continue;
        $id = (string)($row['id'] ?? uniqid('request_', true));
        $row['id'] = $id;
        $row['userId'] = $userId;
        if (array_key_exists('bankPassword', $row)) unset($row['bankPassword']);

        $current = $merged[$id] ?? null;
        if ($current && (string)($current['userId'] ?? '') !== $userId) continue;
        $merged[$id] = merge_request_row(is_array($current) ? $current : null, $row);
    }

    return array_values($merged);
}

function ensure_auxiliary_tables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS deleted_users (
        id VARCHAR(64) PRIMARY KEY,
        deleted_at VARCHAR(40) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if (!column_exists($pdo, 'users', 'extra_json')) {
        try {
            $pdo->exec('ALTER TABLE users ADD COLUMN extra_json LONGTEXT NULL AFTER bank_account_json');
        } catch (Throwable $e) {
            // A concurrent request may have added it first.
        }
    }

}

function normalize_string_list($value): array
{
    if (!is_array($value)) return [];
    return array_values(array_filter(array_map(fn($item) => trim((string)$item), $value), fn($item) => $item !== ''));
}

function normalize_wallet_db(array $data): array
{
    return [
        'appSettings' => array_merge(['appName' => 'CryptoVault', 'currency' => 'EUR', 'usdToEur' => 1], $data['appSettings'] ?? []),
        'cryptoPrices' => $data['cryptoPrices'] ?? [],
        'pendingTransactions' => $data['pendingTransactions'] ?? [],
        'pendingBankRequests' => $data['pendingBankRequests'] ?? [],
        'pendingBankTransfers' => $data['pendingBankTransfers'] ?? [],
        'investmentSubmissions' => $data['investmentSubmissions'] ?? [],
        'users' => array_map(fn($user) => is_array($user) ? ensure_user_defaults($user) : $user, $data['users'] ?? []),
    ];
}

function load_wallet_db(PDO $pdo): array
{
    $settings = load_app_settings($pdo);
    $prices = load_crypto_prices($pdo);

    $users = [];
    $hasUserExtra = column_exists($pdo, 'users', 'extra_json');
    foreach ($pdo->query('SELECT * FROM users ORDER BY created_order, id') as $row) {
        $baseUser = [
            'id' => $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'birthday' => $row['birthday'],
            'pin' => $row['pin'],
            'wallets' => [],
            'transactions' => [],
        ];
        $extra = $hasUserExtra ? json_read($row['extra_json'] ?? null, []) : [];
        $users[$row['id']] = is_array($extra) ? array_merge($extra, $baseUser) : $baseUser;

        $bankAccount = json_read($row['bank_account_json'], null);
        if (is_array($bankAccount)) unset($bankAccount['bankPassword']);
        if ($bankAccount) $users[$row['id']]['bankAccount'] = $bankAccount;
    }

    foreach ($pdo->query('SELECT * FROM wallets ORDER BY user_id, symbol') as $row) {
        if (!isset($users[$row['user_id']])) continue;
        $users[$row['user_id']]['wallets'][$row['symbol']] = [
            'address' => $row['address'],
            'balance' => (float)$row['balance'],
        ];
    }

    foreach ($pdo->query('SELECT * FROM user_transactions ORDER BY sort_order, id') as $row) {
        if (!isset($users[$row['user_id']])) continue;
        $tx = array_filter([
            'id' => $row['id'],
            'type' => $row['type'],
            'crypto' => $row['crypto'],
            'amount' => (float)$row['amount'],
            'date' => $row['tx_date'],
            'status' => $row['status'],
            'note' => $row['note'],
            'toAddress' => $row['to_address'],
            'toIban' => $row['to_iban'],
            'recipientName' => $row['recipient_name'],
            'reference' => $row['reference_text'],
        ], fn($v) => $v !== null && $v !== '');
        $extra = json_read($row['extra_json'], []);
        $users[$row['user_id']]['transactions'][] = array_merge($tx, is_array($extra) ? $extra : []);
    }

    return [
        'appSettings' => $settings,
        'cryptoPrices' => $prices,
        'pendingTransactions' => load_pending_transactions($pdo),
        'pendingBankRequests' => load_bank_requests($pdo),
        'pendingBankTransfers' => load_bank_transfers($pdo),
        'investmentSubmissions' => load_investments($pdo),
        'users' => array_map(fn($user) => ensure_user_defaults($user), array_values($users)),
    ];
}

function save_wallet_db(PDO $pdo, array $data, array $options = []): void
{
    $replace = !empty($options['replace']);
    if (!$replace) {
        $data = merge_wallet_db($pdo, $data, $options);
    }

    $pdo->beginTransaction();
    try {
        if ($replace) {
            $pdo->exec('DELETE FROM deleted_users');
        } else {
            record_deleted_users($pdo, $options['deletedUserIds'] ?? []);
        }

        foreach ([
            'user_transactions',
            'wallets',
            'pending_transactions',
            'pending_bank_requests',
            'pending_bank_transfers',
            'investment_submissions',
            'crypto_prices',
            'app_settings',
            'users',
        ] as $table) {
            $pdo->exec("DELETE FROM {$table}");
        }

        $stmt = $pdo->prepare('INSERT INTO app_settings (setting_key, value_json) VALUES (?, ?)');
        foreach (($data['appSettings'] ?? []) as $key => $value) {
            $stmt->execute([$key, json_value($value)]);
        }

        $stmt = $pdo->prepare('INSERT INTO crypto_prices (symbol, name, price, change_24h) VALUES (?, ?, ?, ?)');
        foreach (($data['cryptoPrices'] ?? []) as $symbol => $price) {
            $stmt->execute([$symbol, $price['name'] ?? $symbol, (float)($price['price'] ?? 0), (float)($price['change24h'] ?? 0)]);
        }

        save_users($pdo, $data['users'] ?? []);
        save_pending_transactions($pdo, $data['pendingTransactions'] ?? []);
        save_bank_requests($pdo, $data['pendingBankRequests'] ?? []);
        save_bank_transfers($pdo, $data['pendingBankTransfers'] ?? []);
        save_investments($pdo, $data['investmentSubmissions'] ?? []);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Database save failed'], 500);
    }
}

function merge_wallet_db(PDO $pdo, array $data, array $options): array
{
    record_deleted_users($pdo, $options['deletedUserIds'] ?? []);
    $existing = load_wallet_db($pdo);
    $data['users'] = merge_users($pdo, $existing['users'] ?? [], $data['users'] ?? [], $options['deletedUserIds'] ?? []);
    foreach ([
        'pendingTransactions',
        'pendingBankRequests',
        'pendingBankTransfers',
        'investmentSubmissions',
    ] as $collection) {
        $data[$collection] = merge_request_collection($existing[$collection] ?? [], $data[$collection] ?? []);
    }
    return $data;
}

function record_deleted_users(PDO $pdo, array $ids): void
{
    $ids = normalize_string_list($ids);
    if (!$ids) return;
    $stmt = $pdo->prepare('INSERT INTO deleted_users (id, deleted_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE deleted_at = VALUES(deleted_at)');
    $now = date(DATE_ATOM);
    foreach ($ids as $id) {
        $stmt->execute([$id, $now]);
    }
}

function load_deleted_user_ids(PDO $pdo): array
{
    try {
        return array_map(fn($row) => $row['id'], $pdo->query('SELECT id FROM deleted_users')->fetchAll());
    } catch (Throwable $e) {
        return [];
    }
}

function merge_users(PDO $pdo, array $existingUsers, array $incomingUsers, array $deletedIds): array
{
    $blocked = array_fill_keys(array_merge(load_deleted_user_ids($pdo), normalize_string_list($deletedIds)), true);
    $merged = [];
    $emailToId = [];

    foreach ($existingUsers as $user) {
        $id = (string)($user['id'] ?? '');
        if ($id === '' || isset($blocked[$id])) continue;
        $merged[$id] = ensure_user_defaults($user);
        $email = normalize_email($user['email'] ?? '');
        if ($email !== '') $emailToId[$email] = $id;
    }

    foreach ($incomingUsers as $user) {
        if (!is_array($user)) continue;
        $id = (string)($user['id'] ?? ('usr_' . uniqid()));
        if ($id === '' || isset($blocked[$id])) continue;

        $email = normalize_email($user['email'] ?? '');
        if ($email !== '' && isset($emailToId[$email]) && $emailToId[$email] !== $id) {
            $id = $emailToId[$email];
        }

        $user['id'] = $id;
        $merged[$id] = merge_user_row($merged[$id] ?? null, $user);
        if ($email !== '') $emailToId[$email] = $id;
    }

    return array_values($merged);
}

function merge_user_row(?array $existing, array $incoming): array
{
    if (!$existing) {
        if (array_key_exists('bankAccount', $incoming)) {
            $incoming['bankAccount'] = sanitize_bank_account($incoming['bankAccount']);
        }
        return ensure_user_defaults($incoming);
    }

    $known = ['id','name','email','phone','birthday','pin','wallets','transactions','bankAccount'];
    $merged = $existing;
    foreach (['id','name','email','phone','birthday','pin'] as $field) {
        if (array_key_exists($field, $incoming)) $merged[$field] = $incoming[$field];
    }

    if (array_key_exists('bankAccount', $incoming)) {
        $incomingBankAccount = sanitize_bank_account($incoming['bankAccount']);
        if (!$incomingBankAccount) {
            unset($merged['bankAccount']);
        } else {
            $existingStatus = $existing['bankAccount']['status'] ?? '';
            $incomingStatus = $incomingBankAccount['status'] ?? '';
            if ($existingStatus !== 'approved' || $incomingStatus === 'approved') {
                $merged['bankAccount'] = $incomingBankAccount;
            }
        }
    }

    $existingTxs = $existing['transactions'] ?? [];
    $incomingTxs = $incoming['transactions'] ?? [];
    $incomingHasTxs = array_key_exists('transactions', $incoming);
    $incomingNewTxs = $incomingHasTxs ? transaction_diff($incomingTxs, $existingTxs) : [];
    $existingMissingTxs = $incomingHasTxs ? transaction_diff($existingTxs, $incomingTxs) : [];
    $merged['transactions'] = $incomingHasTxs ? merge_transactions($existingTxs, $incomingTxs) : ($existing['transactions'] ?? []);

    if (array_key_exists('wallets', $incoming)) {
        if ($incomingNewTxs && $existingMissingTxs) {
            $merged['wallets'] = apply_transaction_deltas_to_wallets($existing['wallets'] ?? [], $incomingNewTxs);
        } elseif ($incomingNewTxs) {
            $merged['wallets'] = apply_transaction_deltas_to_wallets($existing['wallets'] ?? [], $incomingNewTxs);
        } elseif ($existingMissingTxs) {
            $merged['wallets'] = $existing['wallets'] ?? [];
        } else {
            $merged['wallets'] = $incoming['wallets'];
        }
    }

    $knownMap = array_flip($known);
    foreach ($incoming as $key => $value) {
        if (!isset($knownMap[$key])) $merged[$key] = $value;
    }

    return ensure_user_defaults($merged);
}

function ensure_user_defaults(array $user): array
{
    $user['wallets'] = $user['wallets'] ?? [];
    $user['transactions'] = $user['transactions'] ?? [];
    $limit = (float)($user['transferLimit'] ?? 0);
    $user['transferLimit'] = $limit > 0 ? $limit : DEFAULT_TRANSFER_LIMIT_EUR;
    return $user;
}

function normalize_email($value): string
{
    return strtolower(trim((string)$value));
}

function tx_id_set(array $transactions): array
{
    $set = [];
    foreach ($transactions as $tx) {
        if (is_array($tx) && !empty($tx['id'])) $set[(string)$tx['id']] = true;
    }
    return $set;
}

function transaction_diff(array $left, array $right): array
{
    $rightIds = tx_id_set($right);
    return array_values(array_filter($left, fn($tx) => is_array($tx) && !empty($tx['id']) && !isset($rightIds[(string)$tx['id']])));
}

function merge_transactions(array $existing, array $incoming): array
{
    $merged = [];
    $seen = [];
    foreach (array_merge($incoming, $existing) as $tx) {
        if (!is_array($tx)) continue;
        $id = (string)($tx['id'] ?? ('tx_' . uniqid()));
        if (isset($seen[$id])) continue;
        $tx['id'] = $id;
        $merged[] = $tx;
        $seen[$id] = true;
    }
    return $merged;
}

function apply_transaction_deltas_to_wallets(array $wallets, array $transactions): array
{
    $next = $wallets;
    foreach ($transactions as $tx) {
        if (!transaction_affects_balance($tx)) continue;
        $symbol = (string)($tx['crypto'] ?? '');
        if ($symbol === '') continue;
        $amount = (float)($tx['amount'] ?? 0);
        if ($amount <= 0) continue;
        $type = strtolower((string)($tx['type'] ?? ''));
        $delta = $type === 'sent' ? -$amount : ($type === 'received' ? $amount : 0);
        if ($delta === 0) continue;
        $next[$symbol] = $next[$symbol] ?? ['address' => '', 'balance' => 0];
        $next[$symbol]['balance'] = max(0, round(((float)($next[$symbol]['balance'] ?? 0)) + $delta, 12));
    }
    return $next;
}

function transaction_affects_balance(array $tx): bool
{
    $status = strtolower((string)($tx['status'] ?? ''));
    if ($status !== 'completed') return false;
    if (!empty($tx['approvalRequestId']) || !empty($tx['bankTransferRequestId'])) return true;
    $source = strtolower((string)($tx['source'] ?? ''));
    return strpos($source, 'webtrader') !== false;
}

function merge_request_collection(array $existingRows, array $incomingRows): array
{
    $merged = [];
    foreach ($existingRows as $row) {
        if (!empty($row['id'])) $merged[$row['id']] = $row;
    }
    foreach ($incomingRows as $row) {
        if (!is_array($row)) continue;
        if (!empty($row['id'])) {
            $merged[$row['id']] = merge_request_row($merged[$row['id']] ?? null, $row);
        } else {
            $merged[uniqid('request_', true)] = $row;
        }
    }
    return array_values($merged);
}

function merge_request_row(?array $existing, array $incoming): array
{
    if (!$existing) return $incoming;

    $existingStatus = $existing['status'] ?? 'pending';
    $incomingStatus = $incoming['status'] ?? 'pending';
    if ($existingStatus !== 'pending' && $incomingStatus === 'pending') {
        return $existing;
    }

    $existingResolvedAt = strtotime((string)($existing['resolvedAt'] ?? '')) ?: 0;
    $incomingResolvedAt = strtotime((string)($incoming['resolvedAt'] ?? '')) ?: 0;
    if ($existingResolvedAt > $incomingResolvedAt) {
        return $existing;
    }

    return $incoming;
}

function save_users(PDO $pdo, array $users): void
{
    $hasExtra = column_exists($pdo, 'users', 'extra_json');
    $userSql = $hasExtra
        ? 'INSERT INTO users (id, name, email, phone, birthday, pin, bank_account_json, extra_json, created_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        : 'INSERT INTO users (id, name, email, phone, birthday, pin, bank_account_json, created_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $userStmt = $pdo->prepare($userSql);
    $walletStmt = $pdo->prepare('INSERT INTO wallets (user_id, symbol, address, balance) VALUES (?, ?, ?, ?)');
    $txStmt = $pdo->prepare('INSERT INTO user_transactions (id, user_id, type, crypto, amount, tx_date, status, note, to_address, to_iban, recipient_name, reference_text, extra_json, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $knownUser = ['id','name','email','phone','birthday','pin','bankAccount','wallets','transactions'];

    foreach ($users as $order => $user) {
        if (!is_array($user)) continue;
        $userId = $user['id'] ?? ('usr_' . uniqid());
        $values = [
            $userId,
            $user['name'] ?? '',
            normalize_email($user['email'] ?? ''),
            $user['phone'] ?? '',
            $user['birthday'] ?? '',
            $user['pin'] ?? '',
            isset($user['bankAccount']) ? json_value(sanitize_bank_account($user['bankAccount'])) : null,
        ];
        if ($hasExtra) {
            $extra = array_diff_key($user, array_flip($knownUser));
            $values[] = json_value($extra);
        }
        $values[] = $order;
        $userStmt->execute($values);

        foreach (($user['wallets'] ?? []) as $symbol => $wallet) {
            $walletStmt->execute([$userId, $symbol, $wallet['address'] ?? '', (float)($wallet['balance'] ?? 0)]);
        }
        foreach (($user['transactions'] ?? []) as $txOrder => $tx) {
            if (!is_array($tx)) continue;
            $known = ['id','type','crypto','amount','date','status','note','toAddress','toIban','recipientName','reference'];
            $extra = array_diff_key($tx, array_flip($known));
            $txStmt->execute([
                $tx['id'] ?? ('tx_' . uniqid()),
                $userId,
                $tx['type'] ?? '',
                $tx['crypto'] ?? '',
                (float)($tx['amount'] ?? 0),
                $tx['date'] ?? null,
                $tx['status'] ?? '',
                $tx['note'] ?? null,
                $tx['toAddress'] ?? null,
                $tx['toIban'] ?? null,
                $tx['recipientName'] ?? null,
                $tx['reference'] ?? null,
                json_value($extra),
                $txOrder,
            ]);
        }
    }
}

function save_pending_transactions(PDO $pdo, array $items): void
{
    $stmt = $pdo->prepare('INSERT INTO pending_transactions (id, user_id, user_name, type, crypto, amount, to_address, tx_date, status, admin_note, created_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $stmt->execute([$item['id'] ?? ('ptx_' . uniqid()), $item['userId'] ?? '', $item['userName'] ?? '', $item['type'] ?? '', $item['crypto'] ?? '', (float)($item['amount'] ?? 0), $item['toAddress'] ?? '', $item['date'] ?? null, $item['status'] ?? 'pending', $item['adminNote'] ?? '', $item['createdAt'] ?? null, $item['resolvedAt'] ?? null]);
    }
}

function save_bank_requests(PDO $pdo, array $items): void
{
    $stmt = $pdo->prepare('INSERT INTO pending_bank_requests (id, user_id, user_name, iban, bank_name, bic, bank_username, bank_password, status, admin_note, created_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $stmt->execute([$item['id'] ?? ('br_' . uniqid()), $item['userId'] ?? '', $item['userName'] ?? '', $item['iban'] ?? '', $item['bankName'] ?? '', $item['bic'] ?? '', $item['bankUsername'] ?? '', '', $item['status'] ?? 'pending', $item['adminNote'] ?? '', $item['createdAt'] ?? null, $item['resolvedAt'] ?? null]);
    }
}

function save_bank_transfers(PDO $pdo, array $items): void
{
    $hasDocumentsColumn = column_exists($pdo, 'pending_bank_transfers', 'admin_documents_json');
    $sql = $hasDocumentsColumn
        ? 'INSERT INTO pending_bank_transfers (id, user_id, user_name, recipient_name, iban, amount, currency, source_crypto, crypto_amount, crypto_price_eur, reference_text, status, admin_note, admin_documents_json, created_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        : 'INSERT INTO pending_bank_transfers (id, user_id, user_name, recipient_name, iban, amount, currency, source_crypto, crypto_amount, crypto_price_eur, reference_text, status, admin_note, created_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = $pdo->prepare($sql);
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $values = [$item['id'] ?? ('bt_' . uniqid()), $item['userId'] ?? '', $item['userName'] ?? '', $item['recipientName'] ?? '', $item['iban'] ?? '', (float)($item['amount'] ?? 0), $item['currency'] ?? 'EUR', $item['sourceCrypto'] ?? '', (float)($item['cryptoAmount'] ?? 0), (float)($item['cryptoPriceEur'] ?? 0), $item['reference'] ?? '', $item['status'] ?? 'pending', $item['adminNote'] ?? ''];
        if ($hasDocumentsColumn) $values[] = json_value($item['adminDocuments'] ?? []);
        $values[] = $item['createdAt'] ?? null;
        $values[] = $item['resolvedAt'] ?? null;
        $stmt->execute($values);
    }
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function save_investments(PDO $pdo, array $items): void
{
    $stmt = $pdo->prepare('INSERT INTO investment_submissions (id, user_id, user_name, first_name, last_name, birthdate, amount, email, phone, status, admin_note, created_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $stmt->execute([$item['id'] ?? ('inv_' . uniqid()), $item['userId'] ?? '', $item['userName'] ?? '', $item['firstName'] ?? '', $item['lastName'] ?? '', $item['birthdate'] ?? '', (float)($item['amount'] ?? 0), $item['email'] ?? '', $item['phone'] ?? '', $item['status'] ?? 'pending', $item['adminNote'] ?? '', $item['createdAt'] ?? null, $item['resolvedAt'] ?? null]);
    }
}

function load_pending_transactions(PDO $pdo): array
{
    return array_map(fn($r) => ['id'=>$r['id'],'userId'=>$r['user_id'],'userName'=>$r['user_name'],'type'=>$r['type'],'crypto'=>$r['crypto'],'amount'=>(float)$r['amount'],'toAddress'=>$r['to_address'],'date'=>$r['tx_date'],'status'=>$r['status'],'adminNote'=>$r['admin_note'],'createdAt'=>$r['created_at'],'resolvedAt'=>$r['resolved_at']], $pdo->query('SELECT * FROM pending_transactions ORDER BY created_at, id')->fetchAll());
}

function load_bank_requests(PDO $pdo): array
{
    return array_map(fn($r) => ['id'=>$r['id'],'userId'=>$r['user_id'],'userName'=>$r['user_name'],'iban'=>$r['iban'],'bankName'=>$r['bank_name'],'bic'=>$r['bic'],'bankUsername'=>$r['bank_username'],'status'=>$r['status'],'adminNote'=>$r['admin_note'],'createdAt'=>$r['created_at'],'resolvedAt'=>$r['resolved_at']], $pdo->query('SELECT * FROM pending_bank_requests ORDER BY created_at, id')->fetchAll());
}

function load_bank_transfers(PDO $pdo): array
{
    return array_map(fn($r) => ['id'=>$r['id'],'userId'=>$r['user_id'],'userName'=>$r['user_name'],'recipientName'=>$r['recipient_name'],'iban'=>$r['iban'],'amount'=>(float)$r['amount'],'currency'=>$r['currency'],'sourceCrypto'=>$r['source_crypto'],'cryptoAmount'=>(float)$r['crypto_amount'],'cryptoPriceEur'=>(float)$r['crypto_price_eur'],'reference'=>$r['reference_text'],'status'=>$r['status'],'adminNote'=>$r['admin_note'],'adminDocuments'=>json_read($r['admin_documents_json'] ?? null, []),'createdAt'=>$r['created_at'],'resolvedAt'=>$r['resolved_at']], $pdo->query('SELECT * FROM pending_bank_transfers ORDER BY created_at, id')->fetchAll());
}

function load_investments(PDO $pdo): array
{
    return array_map(fn($r) => ['id'=>$r['id'],'userId'=>$r['user_id'],'userName'=>$r['user_name'],'firstName'=>$r['first_name'],'lastName'=>$r['last_name'],'birthdate'=>$r['birthdate'],'amount'=>(float)$r['amount'],'email'=>$r['email'],'phone'=>$r['phone'],'status'=>$r['status'],'adminNote'=>$r['admin_note'],'createdAt'=>$r['created_at'],'resolvedAt'=>$r['resolved_at']], $pdo->query('SELECT * FROM investment_submissions ORDER BY created_at, id')->fetchAll());
}
