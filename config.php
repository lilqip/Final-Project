<?php
declare(strict_types=1);

/**
 * Application configuration with environment variable overrides.
 * Preserves existing local Windows Auth defaults for lilqip01\SQLEXPRESS.
 */
function loadEnvFile(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }
}

loadEnvFile(__DIR__ . '/.env');

define('PB_DB_SERVER', getenv('PB_DB_SERVER') !== false ? getenv('PB_DB_SERVER') : 'lilqip01\\SQLEXPRESS');
define('PB_DB_NAME', getenv('PB_DB_NAME') !== false ? getenv('PB_DB_NAME') : 'pickleballs');
define('PB_DB_UID', getenv('PB_DB_UID') !== false ? getenv('PB_DB_UID') : '');
define('PB_DB_PWD', getenv('PB_DB_PWD') !== false ? getenv('PB_DB_PWD') : '');
define('PB_DB_TRUST_CERT', filter_var(getenv('PB_DB_TRUST_CERT') !== false ? getenv('PB_DB_TRUST_CERT') : 'true', FILTER_VALIDATE_BOOLEAN));
