<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
auth_require_login();

header('Content-Type: application/json; charset=utf-8');

$reservationId = (string)($_GET['reservationId'] ?? '');
$profileId = (string)($_GET['profileId'] ?? ($_GET['companyProfileId'] ?? ''));
$profileType = (string)($_GET['profileType'] ?? 'Company');
$profileName = (string)($_GET['profileName'] ?? ($profileType === 'TravelAgent' ? 'Travel Agent' : 'Company'));
$dry = in_array(strtolower((string)($_GET['dry'] ?? '1')), ['1','true','yes','on'], true);

if ($reservationId === '' || $profileId === '') {
    http_response_code(400);
    echo json_encode(['ok'=>false,'error'=>'Provide reservationId and profileId'], JSON_PRETTY_PRINT);
    exit;
}

if (!in_array($profileType, ['Company', 'TravelAgent'], true)) {
    http_response_code(400);
    echo json_encode(['ok'=>false,'error'=>'profileType must be Company or TravelAgent'], JSON_PRETTY_PRINT);
    exit;
}

try {
    $client = app_client();
    $payload = $client->buildReservationProfilePayload($reservationId, $profileId, $profileType, $profileName);

    if ($dry) {
        echo json_encode([
            'ok' => true,
            'dry' => true,
            'profileType' => $profileType,
            'payload' => $payload,
            'version' => trim(@file_get_contents(__DIR__ . '/VERSION.txt')),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $resp = $client->putReservationAttachProfile($reservationId, $profileId, $profileType, $profileName);
    echo json_encode([
        'ok' => true,
        'status' => $resp['status'],
        'body' => $resp['body'],
        'version' => trim(@file_get_contents(__DIR__ . '/VERSION.txt')),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
        'version' => trim(@file_get_contents(__DIR__ . '/VERSION.txt')),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}
