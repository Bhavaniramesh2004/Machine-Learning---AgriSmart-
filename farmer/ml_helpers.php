<?php

function ml_post(string $path, array $fields = [], ?array $file = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException(
            'PHP cURL is not enabled. Enable the curl extension in php.ini and restart Apache.'
        );
    }

    $url = 'http://127.0.0.1:5000' . $path;
    $data = $fields;

    if ($file !== null && !empty($file['tmp_name'])) {
        $mime = $file['type'] ?: 'application/octet-stream';
        $data['image'] = new CURLFile(
            $file['tmp_name'],
            $mime,
            $file['name']
        );
    }

    $curl = curl_init($url);

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $data,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 60,
    ]);

    $raw = curl_exec($curl);
    $error = curl_error($curl);
    $statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($raw === false) {
        $message = $error ?: 'Unknown cURL error.';
        throw new RuntimeException(
            'ML service is not reachable. Start ml_engine/start_server.bat. ' . $message
        );
    }

    $result = json_decode($raw, true);

    if (!is_array($result)) {
        throw new RuntimeException('Invalid response from the ML service.');
    }

    if ($statusCode >= 400 || isset($result['error'])) {
        throw new RuntimeException(
            $result['error'] ?? 'ML prediction failed.'
        );
    }

    return $result;
}
