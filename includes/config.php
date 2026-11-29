<?php
$deploymentConfig = [];
$deploymentConfigPath = dirname(__DIR__) . '/config/deployment.php';
if (is_file($deploymentConfigPath)) {
    $loadedDeploymentConfig = require $deploymentConfigPath;
    if (is_array($loadedDeploymentConfig)) $deploymentConfig = $loadedDeploymentConfig;
}

if (!defined('MAIL_DEV_MODE')) {
    if (array_key_exists('mail_dev_mode', $deploymentConfig)) {
        define('MAIL_DEV_MODE', (bool)$deploymentConfig['mail_dev_mode']);
    } else {
        $mailDevMode = getenv('EQUIPTRACK_MAIL_DEV_MODE');
        define('MAIL_DEV_MODE', $mailDevMode === false || $mailDevMode === '' || $mailDevMode === '1');
    }
}

if (!defined('APP_BASE_URL')) {
    $baseUrl = $deploymentConfig['base_url'] ?? (getenv('EQUIPTRACK_BASE_URL') ?: 'http://localhost/school_equipment');
    define('APP_BASE_URL', rtrim($baseUrl, '/'));
}
if (!defined('BASE_URL')) {
    $basePath = parse_url(APP_BASE_URL, PHP_URL_PATH);
    define('BASE_URL', is_string($basePath) ? rtrim($basePath, '/') : '');
}
if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__));
if (!defined('PASSWORD_MIN_LENGTH')) define('PASSWORD_MIN_LENGTH', 6);
if (!defined('INITIAL_BORROWER_PASSWORD_MIN_LENGTH')) define('INITIAL_BORROWER_PASSWORD_MIN_LENGTH', 8);
if (!defined('ADMIN_PASSWORD_MIN_LENGTH')) define('ADMIN_PASSWORD_MIN_LENGTH', 12);
if (!defined('APP_DEBUG')) {
    $debugSetting = getenv('EQUIPTRACK_DEBUG');
    $appHost = parse_url(APP_BASE_URL, PHP_URL_HOST);
    $localDevelopment = in_array(strtolower((string)$appHost), ['localhost', '127.0.0.1', '::1'], true);
    define('APP_DEBUG', $debugSetting === false || $debugSetting === ''
        ? $localDevelopment
        : $debugSetting === '1');
}
if (!defined('MAIL_SMTP_HOST')) define('MAIL_SMTP_HOST', $deploymentConfig['smtp_host'] ?? (getenv('EQUIPTRACK_SMTP_HOST') ?: ''));
if (!defined('MAIL_SMTP_PORT')) define('MAIL_SMTP_PORT', (int)($deploymentConfig['smtp_port'] ?? (getenv('EQUIPTRACK_SMTP_PORT') ?: 587)));
if (!defined('MAIL_SMTP_USERNAME')) define('MAIL_SMTP_USERNAME', $deploymentConfig['smtp_username'] ?? (getenv('EQUIPTRACK_SMTP_USERNAME') ?: ''));
if (!defined('MAIL_SMTP_PASSWORD')) define('MAIL_SMTP_PASSWORD', $deploymentConfig['smtp_password'] ?? (getenv('EQUIPTRACK_SMTP_PASSWORD') ?: ''));
if (!defined('MAIL_SMTP_ENCRYPTION')) define('MAIL_SMTP_ENCRYPTION', strtolower($deploymentConfig['smtp_encryption'] ?? (getenv('EQUIPTRACK_SMTP_ENCRYPTION') ?: 'tls')));
if (!defined('MAIL_FROM_ADDRESS')) define('MAIL_FROM_ADDRESS', $deploymentConfig['mail_from'] ?? (getenv('EQUIPTRACK_MAIL_FROM') ?: 'no-reply@localhost'));
if (!defined('MAIL_FROM_NAME')) define('MAIL_FROM_NAME', $deploymentConfig['mail_from_name'] ?? (getenv('EQUIPTRACK_MAIL_FROM_NAME') ?: 'EquipTrack'));
if (!defined('TOTP_ENCRYPTION_KEY')) define('TOTP_ENCRYPTION_KEY', $deploymentConfig['totp_encryption_key'] ?? (getenv('EQUIPTRACK_TOTP_ENCRYPTION_KEY') ?: ''));
