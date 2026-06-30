<?php
// location.php
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || empty($input['visit_id']) || empty($input['latitude']) || empty($input['longitude'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid data']);
    exit;
}

$visitId = $input['visit_id'];
$lat = $input['latitude'];
$lon = $input['longitude'];
$streetAddress = null;

// Reverse Geocoding using the free OpenStreetMap Nominatim API
$url = "https://nominatim.openstreetmap.org/reverse?format=json&lat={$lat}&lon={$lon}";

// Nominatim requires a descriptive and real User-Agent
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'PHP-Tracker-App/1.0 (teste@exemplo.com)');
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
$response = curl_exec($ch);

if ($response) {
    $json = json_decode($response, true);
    if (isset($json['display_name'])) {
        $streetAddress = $json['display_name'];
    }
}

// Update in the database
$dbPath = __DIR__ . '/../data/tracker.sqlite';
if (file_exists($dbPath)) {
    try {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // We wait a bit in case the initial background query has not finished inserting yet
        // In a high volume scenario, the ideal would be to use UPSERT (INSERT ... ON CONFLICT DO UPDATE)
        // But since we have a unique UUID, we can use UPDATE.
        // If the background query is slower, this would fail without UPSERT, so we use INSERT ON CONFLICT
        
        $stmt = $pdo->prepare("
            INSERT INTO visits (visit_id, latitude, longitude, street_address)
            VALUES (:visit_id, :lat, :lon, :address)
            ON CONFLICT(visit_id) DO UPDATE SET
            latitude = excluded.latitude,
            longitude = excluded.longitude,
            street_address = excluded.street_address
        ");
        
        $stmt->execute([
            ':lat' => $lat,
            ':lon' => $lon,
            ':address' => $streetAddress,
            ':visit_id' => $visitId
        ]);
        
        echo json_encode(['status' => 'success', 'address' => $streetAddress]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error', 'details' => $e->getMessage()]);
    }
} else {
    http_response_code(500);
    echo json_encode(['error' => 'DB not found']);
}
