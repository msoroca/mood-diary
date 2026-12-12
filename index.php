<?php

function field(array $source, string $name): string
{
    $value = $source[$name] ?? '';
    return is_string($value) ? $value : '';
}

function html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function go(string $url = './'): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

header('Cache-Control: no-store');
session_name('MoodDiarySession');
session_start([
    'use_strict_mode' => 1,
    'cookie_httponly' => 1,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf'];
$action = field($_POST, 'action');
$error = '';

if ($action !== '' && !hash_equals($csrfToken, field($_POST, 'csrf'))) {
    $action = '';
    $error = 'Обновите страницу и попробуйте ещё раз.';
}

$accountId = $_SESSION['user_id'] ?? null;
if ($accountId && $action === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    go();
}

$projectFolder = __DIR__;
$configFile = $projectFolder . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    require $projectFolder . '/header.php';
    echo '<p>Настройте подключение к MySQL в файле config.php.</p></main></body></html>';
    exit;
}

$settings = require $configFile;
date_default_timezone_set($settings['timezone'] ?? 'Europe/Moscow');

$setupError = '';
if (!extension_loaded('pdo_mysql')) {
    $setupError = 'Включите расширение pdo_mysql в настройках PHP.';
} else {
    try {
        $address = "mysql:host={$settings['host']};port={$settings['port']}";
        $address .= ";dbname={$settings['database']};charset=utf8mb4";
        $database = new PDO($address, $settings['user'], $settings['password']);
        $database->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

        if ($accountId) {
            require $projectFolder . '/diary.php';
        } else {
            require $projectFolder . '/login.php';
        }
        exit;
    } catch (PDOException $exception) {
        $code = (int) ($exception->errorInfo[1] ?? $exception->getCode());
        $setupError = 'Проверьте модуль MySQL и файл «config.php».';
        if ($code === 1049 || $code === 1146) {
            $setupError = 'Импортируйте database.sql и обновите страницу.';
        }
    }
}

http_response_code(500);
require $projectFolder . '/header.php';
?>
  <section>
    <p class="error-message" role="alert"><?= html($setupError) ?></p>
  </section>
</main>
</body>
</html>

