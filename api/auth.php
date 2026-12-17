<?php
require_once __DIR__ . '/helpers.php';

$action = $_GET['action'] ?? '';
$body = getJsonBody();
$usersCol = $db->selectCollection('users');

if ($action === 'send_otp') {
    $mobile = preg_replace('/\D/', '', $body['mobile'] ?? '');
    if (strlen($mobile) !== 10) {
        jsonOut(['error' => 'Enter a valid 10-digit mobile number'], 400);
    }
    $otp = strval(random_int(100000, 999999));
    $_SESSION['otp'] = [
        'mobile' => $mobile,
        'code' => $otp,
        'expires' => time() + 300
    ];

    // Plug in Fast2SMS / Twilio / MSG91 cURL call here for live SMS delivery.

    jsonOut([
        'status' => 'sent',
        'message' => 'OTP generated and sent to +91 ' . $mobile,
        'demo_otp' => $otp
    ]);
}

if ($action === 'register') {
    $role   = ($body['role'] ?? '') === 'owner' ? 'owner' : 'player';
    $name   = trim($body['name'] ?? '');
    $mobile = preg_replace('/\D/', '', $body['mobile'] ?? '');
    $otp    = trim($body['otp'] ?? '');
    $gmail  = trim($body['gmail'] ?? '');
    $locality = trim($body['locality'] ?? '');
    $lat    = isset($body['lat']) ? floatval($body['lat']) : null;
    $lng    = isset($body['lng']) ? floatval($body['lng']) : null;

    if ($name === '' || strlen($mobile) !== 10) {
        jsonOut(['error' => 'Name and valid 10-digit mobile number are required'], 400);
    }
    if (empty($_SESSION['otp']) || $_SESSION['otp']['mobile'] !== $mobile || $_SESSION['otp']['code'] !== $otp) {
        jsonOut(['error' => 'Invalid OTP. Please verify the OTP sent to your number.'], 400);
    }
    if (time() > $_SESSION['otp']['expires']) {
        jsonOut(['error' => 'OTP expired. Please request a new one.'], 400);
    }

    $existing = $usersCol->findOne(['mobile' => $mobile, 'role' => $role]);
    if ($existing) {
        jsonOut(['error' => 'This mobile number is already registered as ' . $role . '. Please login.'], 409);
    }

    $doc = [
        'name' => $name,
        'mobile' => $mobile,
        'gmail' => $gmail !== '' ? $gmail : null,
        'role' => $role,
        'locality' => $locality,
        'location' => ($lat !== null && $lng !== null) ? ['lat' => $lat, 'lng' => $lng] : null,
        'created_at' => new MongoDB\BSON\UTCDateTime()
    ];
    $res = $usersCol->insertOne($doc);
    unset($_SESSION['otp']);

    $_SESSION['user'] = [
        'id' => (string)$res->getInsertedId(),
        'name' => $name,
        'mobile' => $mobile,
        'gmail' => $doc['gmail'],
        'role' => $role,
        'locality' => $locality,
        'location' => $doc['location']
    ];

    jsonOut(['status' => 'ok', 'user' => $_SESSION['user']]);
}

if ($action === 'login') {
    $mobile = preg_replace('/\D/', '', $body['mobile'] ?? '');
    $role   = ($body['role'] ?? '') === 'owner' ? 'owner' : 'player';
    $otp    = trim($body['otp'] ?? '');

    if (strlen($mobile) !== 10) {
        jsonOut(['error' => 'Enter a valid 10-digit mobile number'], 400);
    }
    $user = $usersCol->findOne(['mobile' => $mobile, 'role' => $role]);
    if (!$user) {
        jsonOut(['error' => 'Account not found for this mobile number and role. Please register.'], 404);
    }
    if (empty($_SESSION['otp']) || $_SESSION['otp']['mobile'] !== $mobile || $_SESSION['otp']['code'] !== $otp) {
        jsonOut(['error' => 'Invalid OTP.'], 400);
    }
    unset($_SESSION['otp']);

    $_SESSION['user'] = [
        'id' => (string)$user['_id'],
        'name' => $user['name'],
        'mobile' => $user['mobile'],
        'gmail' => $user['gmail'] ?? null,
        'role' => $user['role'],
        'locality' => $user['locality'] ?? '',
        'location' => isset($user['location']) ? (array)$user['location'] : null
    ];
    jsonOut(['status' => 'ok', 'user' => $_SESSION['user']]);
}

if ($action === 'update_location') {
    $user = requireAuth();
    $lat = isset($body['lat']) ? floatval($body['lat']) : null;
    $lng = isset($body['lng']) ? floatval($body['lng']) : null;
    $locality = trim($body['locality'] ?? $user['locality'] ?? '');

    $update = ['locality' => $locality];
    if ($lat !== null && $lng !== null) {
        $update['location'] = ['lat' => $lat, 'lng' => $lng];
    }
    $usersCol->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($user['id'])],
        ['$set' => $update]
    );
    $_SESSION['user']['locality'] = $locality;
    if (isset($update['location'])) $_SESSION['user']['location'] = $update['location'];
    jsonOut(['status' => 'ok', 'user' => $_SESSION['user']]);
}

if ($action === 'me') {
    jsonOut(['user' => $_SESSION['user'] ?? null]);
}

if ($action === 'logout') {
    session_destroy();
    jsonOut(['status' => 'ok']);
}

jsonOut(['error' => 'Invalid auth action'], 400);