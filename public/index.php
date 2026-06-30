<?php

// Safe function to capture the real IP even behind Proxies/Load Balancers (Cloudflare, etc.)
function getRealIpAddress() {
    $headersToCheck = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'REMOTE_ADDR'
    ];

    foreach ($headersToCheck as $header) {
        if (!empty($_SERVER[$header])) {
            // If there are multiple IPs in X-Forwarded-For, the first one is the original client's
            $ipList = explode(',', $_SERVER[$header]);
            $ip = trim($ipList[0]);
            
            // Validate if the IP is not private/reserved (optional if you trust the proxy)
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

$ip = getRealIpAddress();
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$timestamp = time();

// Define the target URL based on the query string (e.g., ?target=https://example.com)
$targetUrl = $_GET['target'] ?? 'https://share.google/SmqjZfiAKnaWitZE5';

// Generate a unique identifier to link the current request with the asynchronous GPS request
$visitId = uniqid('v_', true);

// Encode data that may contain spaces or special characters to pass via command line
$b64Ua = base64_encode($userAgent);
$b64Target = base64_encode($targetUrl);

// Escape arguments for shell safety
$escIp = escapeshellarg($ip);
$escUa = escapeshellarg($b64Ua);
$escTime = escapeshellarg($timestamp);
$escTarget = escapeshellarg($b64Target);
$escVisitId = escapeshellarg($visitId);

// Build the command to call process.php asynchronously in the background
$processScript = realpath(__DIR__ . '/../src/process.php');

if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    $cmd = "start /B php {$processScript} {$escIp} {$escUa} {$escTime} {$escTarget} {$escVisitId}";
    pclose(popen($cmd, "r"));
} else {
    $cmd = "php " . escapeshellarg($processScript) . " {$escIp} {$escUa} {$escTime} {$escTarget} {$escVisitId} > /dev/null 2>&1 &";
    exec($cmd);
}

// Instead of an immediate header("Location: ..."), we now show the intermediate page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Redirecting...</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh; 
            background: #f4f4f9; 
            margin: 0; 
        }
        .loader { text-align: center; }
        .spinner { 
            border: 4px solid rgba(0,0,0,0.1); 
            width: 40px; 
            height: 40px; 
            border-radius: 50%; 
            border-left-color: #09f; 
            animation: spin 1s linear infinite; 
            margin: 0 auto 15px; 
        }
        @keyframes spin { 
            0% { transform: rotate(0deg); } 
            100% { transform: rotate(360deg); } 
        }
        p { color: #555; font-size: 16px; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="loader">
        <div class="spinner"></div>
        <p>Please wait, we are redirecting you securely...</p>
    </div>
    
    <script>
        const targetUrl = <?= json_encode($targetUrl) ?>;
        const visitId = <?= json_encode($visitId) ?>;
        let redirected = false;

        function redirect() {
            if (!redirected) {
                redirected = true;
                window.location.href = targetUrl;
            }
        }

        // Attempt to get location (Secure Context is required in Chrome)
        if (navigator.geolocation && window.isSecureContext) {
            let responded = false;

            navigator.geolocation.getCurrentPosition(
                function(position) {
                    responded = true;
                    const data = {
                        visit_id: visitId,
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude
                    };
                    
                    // keepalive: true ensures the POST is not aborted when the page is unloaded
                    fetch('location.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(data),
                        keepalive: true
                    }).catch(() => {});
                    
                    // Redirect immediately without waiting for the fetch response
                    redirect();
                },
                function(error) {
                    responded = true;
                    redirect();
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
            
            // Failsafe: setTimeout keeps running while the popup is open.
            // If we set 6s and the user takes 7s to click, they will be redirected BEFORE capture.
            // We increase to 15s to give the user time to read and click.
            setTimeout(function() {
                if (!responded) redirect();
            }, 15000);
        } else {
            // Browser does not support or page is not HTTPS / localhost
            redirect();
        }
    </script>
</body>
</html>
