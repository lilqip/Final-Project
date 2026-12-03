<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Returns an open SQL Server connection or null if the driver or connection is unavailable.
 */
function getDbConnection()
{
    if (!function_exists('sqlsrv_connect')) {
        error_log('The PHP SQLSRV extension is not loaded.');
        return null;
    }

    $options = [
        'Database' => 'pickleballs',
        'CharacterSet' => 'UTF-8',
        'TrustServerCertificate' =>true,
    ];

    if (PB_DB_UID !== '') {
        $options['Uid'] = '';
        $options['PWD'] = '';
    }

    $conn = sqlsrv_connect('lilqip01\SQLEXPRESS', $options);
    if ($conn === false) {
        error_log('SQL Server connection failed: ' . print_r(sqlsrv_errors(), true));
        return null;
    }

    return $conn;
}

function dbFetchAll($conn, string $sql, array $params = []): array
{
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        error_log('SQL query failed: ' . print_r(sqlsrv_errors(), true));
        throw new RuntimeException('Database query error.');
    }
    $rows = [];
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $rows[] = normalizeSqlRow($row);
    }
    sqlsrv_free_stmt($stmt);
    return $rows;
}

function dbFetchOne($conn, string $sql, array $params = []): ?array
{
    $rows = dbFetchAll($conn, $sql, $params);
    return $rows[0] ?? null;
}

function dbExecute($conn, string $sql, array $params = []): int
{
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        error_log('SQL execute failed: ' . print_r(sqlsrv_errors(), true));
        throw new RuntimeException('Database execution error.');
    }
    $affected = sqlsrv_rows_affected($stmt);
    sqlsrv_free_stmt($stmt);
    return $affected === false ? 0 : (int) $affected;
}

function normalizeSqlRow(array $row): array
{
    foreach ($row as $key => $val) {
        if ($val instanceof DateTimeInterface) {
            if (str_contains((string) $key, 'time')) {
                $row[$key] = $val->format('H:i');
            } elseif (str_contains((string) $key, 'created_at') || str_contains((string) $key, 'uploaded_date')) {
                $row[$key] = $val->format('Y-m-d H:i:s');
            } else {
                $row[$key] = $val->format('Y-m-d');
            }
        }
    }
    return $row;
}

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    return $decoded;
}
