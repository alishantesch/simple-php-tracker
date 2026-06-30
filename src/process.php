<?php

if ($argc < 6) {
    exit(1);
}

$ip = $argv[1];
$userAgentRaw = base64_decode($argv[2]);
$timestamp = (int)$argv[3];
$targetUrl = base64_decode($argv[4]);
$visitId = $argv[5]; // Unique ID to link GPS later

// Get GeoIP data
$geoData = [
    'city' => null,
    'region' => null,
    'country' => null,
    'isp' => null,
];

// Validate if it is a public IP before querying the API
if (!in_array($ip, ['127.0.0.1', '::1']) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    $ch = curl_init("http://ip-api.com/json/{$ip}?fields=status,country,regionName,city,isp");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5); // Fast timeout
    $response = curl_exec($ch);

    if ($response) {
        $json = json_decode($response, true);
        if (isset($json['status']) && $json['status'] === 'success') {
            $geoData['city'] = $json['city'] ?? null;
            $geoData['region'] = $json['regionName'] ?? null;
            $geoData['country'] = $json['country'] ?? null;
            $geoData['isp'] = $json['isp'] ?? null;
        }
    }
}

// Parse User-Agent manually (Fallback due to Composer Github API limitation)
$device = 'Desktop';
if (preg_match('/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i', $userAgentRaw)) {
    $device = 'Tablet';
} elseif (preg_match('/Mobile|iP(hone|od)|Android|BlackBerry|IEMobile|Kindle|Silk-Accelerated|(hpw|web)OS|Opera M(obi|ini)/', $userAgentRaw)) {
    $device = 'Phone';
}

$os = 'Unknown OS';
if (preg_match('/windows|win32|win16|win95/i', $userAgentRaw)) $os = 'Windows';
elseif (preg_match('/macintosh|mac os x/i', $userAgentRaw)) $os = 'Mac OS';
elseif (preg_match('/iphone/i', $userAgentRaw)) $os = 'iOS';
elseif (preg_match('/android/i', $userAgentRaw)) $os = 'Android';
elseif (preg_match('/linux/i', $userAgentRaw)) $os = 'Linux';

$browser = 'Unknown Browser';
if (preg_match('/MSIE/i', $userAgentRaw) || preg_match('/Trident/i', $userAgentRaw)) $browser = 'Internet Explorer';
elseif (preg_match('/Edg/i', $userAgentRaw)) $browser = 'Edge';
elseif (preg_match('/Firefox/i', $userAgentRaw)) $browser = 'Firefox';
elseif (preg_match('/OPR/i', $userAgentRaw) || preg_match('/Opera/i', $userAgentRaw)) $browser = 'Opera';
elseif (preg_match('/Chrome/i', $userAgentRaw)) $browser = 'Chrome';
elseif (preg_match('/Safari/i', $userAgentRaw)) $browser = 'Safari';

// Save to SQLite
$dbDir = __DIR__ . '/../data';
if (!is_dir($dbDir)) {
    mkdir($dbDir, 0777, true);
}

$dbPath = $dbDir . '/tracker.sqlite';
$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Add new columns if they do not exist (alter table)
try {
    $pdo->exec("ALTER TABLE visits ADD COLUMN visit_id TEXT UNIQUE");
    $pdo->exec("ALTER TABLE visits ADD COLUMN latitude TEXT");
    $pdo->exec("ALTER TABLE visits ADD COLUMN longitude TEXT");
    $pdo->exec("ALTER TABLE visits ADD COLUMN street_address TEXT");
} catch (PDOException $e) {
    // Ignore the error if columns already exist
}

// Create table if it does not exist (for new executions)
$pdo->exec("
    CREATE TABLE IF NOT EXISTS visits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        visit_id TEXT UNIQUE,
        ip TEXT,
        device TEXT,
        os TEXT,
        browser TEXT,
        city TEXT,
        region TEXT,
        country TEXT,
        isp TEXT,
        target_url TEXT,
        latitude TEXT,
        longitude TEXT,
        street_address TEXT,
        created_at DATETIME
    )
");

// Insert record
$stmt = $pdo->prepare("
    INSERT INTO visits (visit_id, ip, device, os, browser, city, region, country, isp, target_url, created_at)
    VALUES (:visit_id, :ip, :device, :os, :browser, :city, :region, :country, :isp, :target_url, :created_at)
");

$stmt->execute([
    ':visit_id' => $visitId,
    ':ip' => $ip,
    ':device' => $device,
    ':os' => $os,
    ':browser' => $browser,
    ':city' => $geoData['city'],
    ':region' => $geoData['region'],
    ':country' => $geoData['country'],
    ':isp' => $geoData['isp'],
    ':target_url' => $targetUrl,
    ':created_at' => date('Y-m-d H:i:s', $timestamp),
]);
