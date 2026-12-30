<?php
/**
 * Cloudflare D1 Database Connection & Query Helper
 */

if (defined('D1_CONNECTION_LOADED')) {
    return;
}
define('D1_CONNECTION_LOADED', true);

// Load local .env file if present (for local development)
$envPaths = [
    __DIR__ . '/../../.env',
    __DIR__ . '/../.env',
];
foreach ($envPaths as $envPath) {
    if (file_exists($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $val = trim($parts[1], " \t\n\r\0\x0B\"'");
                if (getenv($key) === false) {
                    putenv("$key=$val");
                    $_ENV[$key] = $val;
                }
            }
        }
        break;
    }
}

class D1Result
{
    private $rows;
    private $index = 0;

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function fetchArray()
    {
        if ($this->index < count($this->rows)) {
            return $this->rows[$this->index++];
        }
        return null;
    }
}

class D1Connection
{
    public $accountId;
    public $databaseId;
    public $apiToken;
    public $lastError = '';

    public function __construct($accountId, $databaseId, $apiToken)
    {
        $this->accountId = $accountId;
        $this->databaseId = $databaseId;
        $this->apiToken = $apiToken;
    }

    public function isConfigured()
    {
        return !empty($this->accountId) && !empty($this->databaseId) && !empty($this->apiToken);
    }
}

function d1_query($con, $sql, array $params = [])
{
    if (!$con instanceof D1Connection || !$con->isConfigured()) {
        if ($con instanceof D1Connection) {
            $con->lastError = 'Cloudflare D1 credentials are not configured.';
        }
        return false;
    }

    $url = "https://api.cloudflare.com/client/v4/accounts/{$con->accountId}/d1/database/{$con->databaseId}/query";
    $payload = ['sql' => $sql];
    if (!empty($params)) {
        $payload['params'] = array_values($params);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $con->apiToken,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        $con->lastError = 'cURL error: ' . $curlErr;
        return false;
    }

    $data = json_decode($response, true);
    if ($httpCode >= 400 || empty($data['success'])) {
        $errMsg = isset($data['errors'][0]['message']) ? $data['errors'][0]['message'] : "HTTP $httpCode";
        $con->lastError = 'D1 API error: ' . $errMsg;
        return false;
    }

    $firstResult = isset($data['result'][0]) ? $data['result'][0] : [];
    if (preg_match('/^\s*(SELECT|PRAGMA|WITH)\b/i', $sql)) {
        $rows = isset($firstResult['results']) && is_array($firstResult['results']) ? $firstResult['results'] : [];
        return new D1Result($rows);
    }

    return true;
}

function d1_fetch_array($result)
{
    if ($result instanceof D1Result) {
        return $result->fetchArray();
    }
    return null;
}

$cfAccountId = getenv('CF_ACCOUNT_ID') ?: '';
$cfDatabaseId = getenv('CF_DATABASE_ID') ?: '';
$cfApiToken = getenv('CF_API_TOKEN') ?: '';

$con = new D1Connection($cfAccountId, $cfDatabaseId, $cfApiToken);
if (!$con->isConfigured()) {
    echo "Connection Fail: Cloudflare D1 environment variables (CF_ACCOUNT_ID, CF_DATABASE_ID, CF_API_TOKEN) are missing.";
}
?>
