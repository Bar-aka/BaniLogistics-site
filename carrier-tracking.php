<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function bani_carrier_reply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function bani_carrier_text($value): string
{
    return is_scalar($value) ? trim((string) $value) : '';
}

function bani_carrier_http(string $url, string $method, array $headers = [], ?string $body = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The server HTTP client is unavailable.');
    }
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $failed = $raw === false;
    curl_close($handle);
    if ($failed || !is_string($raw)) {
        throw new RuntimeException('The carrier could not be reached.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('The carrier returned an unreadable response.');
    }
    return [$status, $decoded];
}

function bani_carrier_json(string $url, string $method, array $headers, array $body = []): array
{
    return bani_carrier_http(
        $url,
        $method,
        array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        $method === 'GET' ? null : json_encode($body, JSON_UNESCAPED_SLASHES)
    );
}

function bani_carrier_missing_config(string $carrier): void
{
    bani_carrier_reply(503, [
        'success' => false,
        'message' => $carrier . ' live tracking needs its API credentials added to config.local.php on the server.',
    ]);
}

function bani_carrier_result(string $carrier, string $number, string $status, string $latest, array $events): void
{
    $cleanEvents = [];
    foreach ($events as $event) {
        if (!is_array($event)) {
            continue;
        }
        $description = bani_carrier_text($event['description'] ?? '');
        if ($description === '') {
            continue;
        }
        $cleanEvents[] = [
            'date' => bani_carrier_text($event['date'] ?? ''),
            'location' => bani_carrier_text($event['location'] ?? ''),
            'description' => $description,
        ];
    }
    bani_carrier_reply(200, [
        'success' => true,
        'carrier' => $carrier,
        'tracking_number' => $number,
        'public_status' => $status !== '' ? $status : 'Tracking update available',
        'latest_event' => $latest !== '' ? $latest : ($cleanEvents[0]['description'] ?? 'The carrier has not posted a movement update yet.'),
        'events' => array_slice($cleanEvents, 0, 20),
    ]);
}

function bani_track_dhl(string $number): void
{
    $key = defined('BANI_DHL_API_KEY') ? (string) BANI_DHL_API_KEY : '';
    if ($key === '') {
        bani_carrier_missing_config('DHL');
    }
    $url = 'https://api-eu.dhl.com/track/shipments?' . http_build_query(['trackingNumber' => $number]);
    [$http, $data] = bani_carrier_http($url, 'GET', ['Accept: application/json', 'DHL-API-Key: ' . $key]);
    if ($http < 200 || $http >= 300) {
        bani_carrier_reply(502, ['success' => false, 'message' => 'DHL could not return tracking details for that number.']);
    }
    $shipment = $data['shipments'][0] ?? [];
    if (!is_array($shipment)) {
        $shipment = [];
    }
    $status = bani_carrier_text($shipment['status']['description'] ?? '');
    $events = [];
    foreach (($shipment['events'] ?? []) as $event) {
        if (is_array($event)) {
            $events[] = [
                'date' => $event['timestamp'] ?? '',
                'location' => $event['location']['address']['addressLocality'] ?? '',
                'description' => $event['description'] ?? '',
            ];
        }
    }
    bani_carrier_result('DHL', $number, $status, $status, $events);
}

function bani_track_fedex(string $number): void
{
    $clientId = defined('BANI_FEDEX_CLIENT_ID') ? (string) BANI_FEDEX_CLIENT_ID : '';
    $clientSecret = defined('BANI_FEDEX_CLIENT_SECRET') ? (string) BANI_FEDEX_CLIENT_SECRET : '';
    if ($clientId === '' || $clientSecret === '') {
        bani_carrier_missing_config('FedEx');
    }
    [$tokenStatus, $tokenData] = bani_carrier_http(
        'https://apis.fedex.com/oauth/token',
        'POST',
        ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        http_build_query(['grant_type' => 'client_credentials', 'client_id' => $clientId, 'client_secret' => $clientSecret])
    );
    $token = bani_carrier_text($tokenData['access_token'] ?? '');
    if ($tokenStatus < 200 || $tokenStatus >= 300 || $token === '') {
        bani_carrier_reply(502, ['success' => false, 'message' => 'FedEx authorization failed. Check the server credentials.']);
    }
    [$http, $data] = bani_carrier_json(
        'https://apis.fedex.com/track/v1/trackingnumbers',
        'POST',
        ['Authorization: Bearer ' . $token, 'x-locale: en_US'],
        [
            'includeDetailedScans' => true,
            'trackingInfo' => [[
                'trackingNumberInfo' => ['trackingNumber' => $number],
            ]],
        ]
    );
    if ($http < 200 || $http >= 300) {
        bani_carrier_reply(502, ['success' => false, 'message' => 'FedEx could not return tracking details for that number.']);
    }
    $track = $data['output']['completeTrackResults'][0]['trackResults'][0] ?? [];
    if (!is_array($track)) {
        $track = [];
    }
    $status = bani_carrier_text($track['latestStatusDetail']['description'] ?? '');
    $events = [];
    foreach (($track['scanEvents'] ?? []) as $event) {
        if (is_array($event)) {
            $address = $event['scanLocation'] ?? [];
            $location = is_array($address)
                ? implode(', ', array_filter([
                    bani_carrier_text($address['city'] ?? ''),
                    bani_carrier_text($address['stateOrProvinceCode'] ?? ''),
                    bani_carrier_text($address['countryName'] ?? ''),
                ]))
                : '';
            $events[] = [
                'date' => $event['date'] ?? '',
                'location' => $location,
                'description' => $event['eventDescription'] ?? '',
            ];
        }
    }
    bani_carrier_result('FedEx', $number, $status, $status, $events);
}

function bani_track_ups(string $number): void
{
    $clientId = defined('BANI_UPS_CLIENT_ID') ? (string) BANI_UPS_CLIENT_ID : '';
    $clientSecret = defined('BANI_UPS_CLIENT_SECRET') ? (string) BANI_UPS_CLIENT_SECRET : '';
    if ($clientId === '' || $clientSecret === '') {
        bani_carrier_missing_config('UPS');
    }
    [$tokenStatus, $tokenData] = bani_carrier_http(
        'https://onlinetools.ups.com/security/v1/oauth/token',
        'POST',
        [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($clientId . ':' . $clientSecret),
        ],
        'grant_type=client_credentials'
    );
    $token = bani_carrier_text($tokenData['access_token'] ?? '');
    if ($tokenStatus < 200 || $tokenStatus >= 300 || $token === '') {
        bani_carrier_reply(502, ['success' => false, 'message' => 'UPS authorization failed. Check the server credentials.']);
    }
    $url = 'https://onlinetools.ups.com/api/track/v1/details/' . rawurlencode($number)
        . '?' . http_build_query(['locale' => 'en_US', 'returnMilestones' => 'true']);
    [$http, $data] = bani_carrier_http($url, 'GET', [
        'Accept: application/json',
        'Authorization: Bearer ' . $token,
        'transId: bani-' . bin2hex(random_bytes(8)),
        'transactionSrc: BaniLogistics',
    ]);
    if ($http < 200 || $http >= 300) {
        bani_carrier_reply(502, ['success' => false, 'message' => 'UPS could not return tracking details for that number.']);
    }
    $package = $data['trackResponse']['shipment'][0]['package'][0] ?? [];
    if (!is_array($package)) {
        $package = [];
    }
    $status = bani_carrier_text($package['currentStatus']['description'] ?? '');
    $events = [];
    foreach (($package['activity'] ?? []) as $event) {
        if (is_array($event)) {
            $address = $event['location']['address'] ?? [];
            $location = is_array($address)
                ? implode(', ', array_filter([
                    bani_carrier_text($address['city'] ?? ''),
                    bani_carrier_text($address['stateProvince'] ?? ''),
                    bani_carrier_text($address['country'] ?? ''),
                ]))
                : '';
            $date = bani_carrier_text($event['date'] ?? '');
            $time = bani_carrier_text($event['time'] ?? '');
            $events[] = [
                'date' => trim($date . ' ' . $time),
                'location' => $location,
                'description' => $event['status']['description'] ?? '',
            ];
        }
    }
    bani_carrier_result('UPS', $number, $status, $status, $events);
}

function bani_track_aramex(string $number): void
{
    $required = [
        'BANI_ARAMEX_USERNAME',
        'BANI_ARAMEX_PASSWORD',
        'BANI_ARAMEX_ACCOUNT_NUMBER',
        'BANI_ARAMEX_ACCOUNT_PIN',
        'BANI_ARAMEX_ACCOUNT_ENTITY',
        'BANI_ARAMEX_ACCOUNT_COUNTRY',
    ];
    foreach ($required as $constant) {
        if (!defined($constant) || (string) constant($constant) === '') {
            bani_carrier_missing_config('Aramex');
        }
    }
    if (!class_exists('SoapClient')) {
        bani_carrier_reply(503, ['success' => false, 'message' => 'Aramex tracking needs the PHP SOAP extension enabled for this hosting account.']);
    }
    try {
        $client = new SoapClient('https://ws.aramex.net/shippingapi/tracking/service_1_0.svc?wsdl', [
            'exceptions' => true,
            'connection_timeout' => 10,
            'cache_wsdl' => WSDL_CACHE_MEMORY,
        ]);
        $response = $client->__soapCall('TrackShipments', [[
            'ClientInfo' => [
                'UserName' => (string) BANI_ARAMEX_USERNAME,
                'Password' => (string) BANI_ARAMEX_PASSWORD,
                'Version' => 'v1.0',
                'AccountNumber' => (string) BANI_ARAMEX_ACCOUNT_NUMBER,
                'AccountPin' => (string) BANI_ARAMEX_ACCOUNT_PIN,
                'AccountEntity' => (string) BANI_ARAMEX_ACCOUNT_ENTITY,
                'AccountCountryCode' => (string) BANI_ARAMEX_ACCOUNT_COUNTRY,
            ],
            'Shipments' => [$number],
            'GetLastTrackingUpdateOnly' => false,
        ]]);
    } catch (Throwable $exception) {
        bani_carrier_reply(502, ['success' => false, 'message' => 'Aramex could not return tracking details. Check the server credentials and PHP SOAP setting.']);
    }

    $payload = $response->TrackingResults ?? $response->TrackShipmentsResult->TrackingResults ?? null;
    $events = [];
    if (is_object($payload) && isset($payload->Key)) {
        $payload = [$payload];
    }
    if (is_iterable($payload)) {
        foreach ($payload as $entry) {
            $value = is_object($entry) ? ($entry->Value ?? null) : null;
            $records = is_object($value) ? ($value->TrackingResult ?? []) : [];
            if (is_object($records)) {
                $records = [$records];
            }
            if (is_iterable($records)) {
                foreach ($records as $record) {
                    if (is_object($record)) {
                        $events[] = [
                            'date' => bani_carrier_text($record->UpdateDateTime ?? ''),
                            'location' => bani_carrier_text($record->UpdateLocation ?? ''),
                            'description' => bani_carrier_text($record->UpdateDescription ?? ''),
                        ];
                    }
                }
            }
        }
    }
    $latest = $events[0]['description'] ?? '';
    bani_carrier_result('Aramex', $number, $latest, $latest, $events);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    bani_carrier_reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$number = trim((string) ($_GET['tracking_number'] ?? ''));
$carrier = strtolower(trim((string) ($_GET['carrier'] ?? '')));
if ($number === '' || strlen($number) > 80 || preg_match('/^[A-Za-z0-9 ._-]+$/', $number) !== 1) {
    bani_carrier_reply(400, ['success' => false, 'message' => 'Enter a valid carrier tracking number.']);
}
if (!in_array($carrier, ['aramex', 'dhl', 'fedex', 'ups'], true)) {
    bani_carrier_reply(400, ['success' => false, 'message' => 'Choose Aramex, DHL, FedEx, or UPS.']);
}
try {
    switch ($carrier) {
        case 'aramex':
            bani_track_aramex($number);
            break;
        case 'dhl':
            bani_track_dhl($number);
            break;
        case 'fedex':
            bani_track_fedex($number);
            break;
        case 'ups':
            bani_track_ups($number);
            break;
    }
} catch (Throwable $exception) {
    bani_carrier_reply(502, ['success' => false, 'message' => 'The carrier tracking service is temporarily unavailable. Please try again.']);
}
