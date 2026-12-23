
<?php

// ========================================
// SECURE SESSION CONFIGURATION
// ========================================

if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    $isHttps = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


// ========================================
// DATABASE CONNECTION
// ========================================

require_once __DIR__ . '/db.php';

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$pdo->setAttribute(
    PDO::ATTR_DEFAULT_FETCH_MODE,
    PDO::FETCH_ASSOC
);


// ========================================
// ESCAPE HTML OUTPUT
// ========================================

function e($value): string {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// ========================================
// CURRENT LANGUAGE
// ========================================

function lang(): string {

    return ($_SESSION['lang'] ?? 'en') === 'kn'
        ? 'kn'
        : 'en';
}


// ========================================
// LOAD TRANSLATION FILE
// ========================================

function dict(): array {

    static $translations = [];

    $language = lang();

    if (isset($translations[$language])) {
        return $translations[$language];
    }

    $file = __DIR__ . '/../lang/' . $language . '.json';

    if (!is_file($file)) {

        error_log('Translation file not found: ' . $file);

        return [];
    }

    $data = json_decode(
        file_get_contents($file),
        true
    );

    if (!is_array($data)) {

        error_log('Invalid translation JSON: ' . $file);

        return [];
    }

    $translations[$language] = $data;

    return $translations[$language];
}


// ========================================
// TRANSLATION HELPER
// ========================================

function t(string $key): string {

    return dict()[$key] ?? $key;
}


// ========================================
// GENERATE CSRF TOKEN
// ========================================

function csrf(): string {

    if (empty($_SESSION['csrf'])) {

        $_SESSION['csrf'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf'];
}


// ========================================
// JSON RESPONSE HELPER
// ========================================

function out(array $data, int $code = 200): void {

    http_response_code($code);

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// ========================================
// CHECK API REQUEST
// ========================================

function is_api_request(): bool {

    $script = str_replace(
        '\\',
        '/',
        $_SERVER['SCRIPT_NAME'] ?? ''
    );

    return strpos($script, '/api/') !== false;
}


// ========================================
// CHECK USER ROLE
// ========================================

function need_role(array $roles): void {

    // Check login
    if (
        empty($_SESSION['user_id']) ||
        empty($_SESSION['role'])
    ) {

        // API request: return JSON
        if (is_api_request()) {

            out([
                'error' => t('login_required')
            ], 401);
        }

        // Normal page: redirect to login
        header('Location: login.php');
        exit;
    }


    // Check user permissions
    if (!in_array($_SESSION['role'], $roles, true)) {

        // API request: return JSON
        if (is_api_request()) {

            out([
                'error' => t('forbidden')
            ], 403);
        }

        // Normal page: show access denied
        http_response_code(403);

        exit(
            'Access denied. You do not have permission to access this page.'
        );
    }
}


// ========================================
// VERIFY POST AND CSRF TOKEN
// ========================================

function need_csrf(): void {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

        out([
            'error' => 'POST method required'
        ], 405);
    }

    $submittedToken = $_POST['csrf'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals(csrf(), $submittedToken)
    ) {

        out([
            'error' => 'Invalid security token. Please reload the page.'
        ], 419);
    }
}

?>
