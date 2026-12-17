<?php
require_once __DIR__ . '/helpers.php';

$action = $_GET['action'] ?? 'list';
$body = getJsonBody();
$turfsCol = $db->selectCollection('turfs');

function formatTurf($doc): array {
    return [
        'id' => (string)$doc['_id'],
        'owner_id' => $doc['owner_id'] ?? '',
        'owner_name' => $doc['owner_name'] ?? '',
        'owner_mobile' => $doc['owner_mobile'] ?? '',
        'name' => $doc['name'] ?? '',
        'locality' => $doc['locality'] ?? '',
        'address' => $doc['address'] ?? '',
        'sports' => isset($doc['sports']) ? array_values((array)$doc['sports']) : [],
        'facilities' => isset($doc['facilities']) ? array_values((array)$doc['facilities']) : [],
        'description' => $doc['description'] ?? '',
        'slot_mode' => $doc['slot_mode'] ?? 'hourly', // 'hourly' or 'daily'
        'hourly_price' => floatval($doc['hourly_price'] ?? 0),
        'daily_price' => floatval($doc['daily_price'] ?? 0),
        'open_time' => $doc['open_time'] ?? '06:00',
        'close_time' => $doc['close_time'] ?? '22:00',
        'status' => $doc['status'] ?? 'open', // 'open' or 'maintenance'
        'maintenance_note' => $doc['maintenance_note'] ?? '',
        'images' => isset($doc['images']) ? array_values((array)$doc['images']) : [],
        'payment_methods' => isset($doc['payment_methods']) ? array_values((array)$doc['payment_methods']) : ['upi'],
        'upi_id' => $doc['upi_id'] ?? '',
        'qr_code' => $doc['qr_code'] ?? '',
        'bank_details' => $doc['bank_details'] ?? '',
        'special_overrides' => isset($doc['special_overrides']) ? (array)$doc['special_overrides'] : []
    ];
}

// Public / Player list of turfs (with optional locality filter)
if ($action === 'list') {
    $locality = trim($_GET['locality'] ?? '');
    $filter = [];
    if ($locality !== '') {
        $filter['locality'] = new MongoDB\BSON\Regex(preg_quote($locality, '/'), 'i');
    }
    $docs = $turfsCol->find($filter, ['sort' => ['created_at' => -1]]);
    $list = [];
    foreach ($docs as $d) {
        $list[] = formatTurf($d);
    }
    jsonOut(['turfs' => $list]);
}

// Get single turf details
if ($action === 'get') {
    $id = $_GET['id'] ?? '';
    if (!$id) jsonOut(['error' => 'Turf ID required'], 400);
    try {
        $doc = $turfsCol->findOne(['_id' => new MongoDB\BSON\ObjectId($id)]);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid turf ID'], 400);
    }
    if (!$doc) jsonOut(['error' => 'Turf not found'], 404);
    jsonOut(['turf' => formatTurf($doc)]);
}

// Owner's own turfs
if ($action === 'mine') {
    $user = requireAuth('owner');
    $docs = $turfsCol->find(['owner_id' => $user['id']], ['sort' => ['created_at' => -1]]);
    $list = [];
    foreach ($docs as $d) {
        $list[] = formatTurf($d);
    }
    jsonOut(['turfs' => $list]);
}

// Create or update a turf
if ($action === 'save') {
    $user = requireAuth('owner');
    $turfId = trim($body['id'] ?? '');

    $name = trim($body['name'] ?? '');
    $locality = trim($body['locality'] ?? '');
    if ($name === '' || $locality === '') {
        jsonOut(['error' => 'Turf name and locality are required'], 400);
    }

    $sports = array_values(array_filter(array_map('trim', is_array($body['sports'] ?? null) ? $body['sports'] : explode(',', $body['sports'] ?? ''))));
    $facilities = array_values(array_filter(array_map('trim', is_array($body['facilities'] ?? null) ? $body['facilities'] : explode(',', $body['facilities'] ?? ''))));
    $paymentMethods = is_array($body['payment_methods'] ?? null) ? array_values($body['payment_methods']) : ['upi'];
    $images = is_array($body['images'] ?? null) ? array_values(array_filter($body['images'])) : [];

    $data = [
        'owner_id' => $user['id'],
        'owner_name' => $user['name'],
        'owner_mobile' => $user['mobile'],
        'name' => $name,
        'locality' => $locality,
        'address' => trim($body['address'] ?? ''),
        'sports' => $sports,
        'facilities' => $facilities,
        'description' => trim($body['description'] ?? ''),
        'slot_mode' => ($body['slot_mode'] ?? 'hourly') === 'daily' ? 'daily' : 'hourly',
        'hourly_price' => max(0, floatval($body['hourly_price'] ?? 0)),
        'daily_price' => max(0, floatval($body['daily_price'] ?? 0)),
        'open_time' => trim($body['open_time'] ?? '06:00'),
        'close_time' => trim($body['close_time'] ?? '22:00'),
        'status' => ($body['status'] ?? 'open') === 'maintenance' ? 'maintenance' : 'open',
        'maintenance_note' => trim($body['maintenance_note'] ?? ''),
        'images' => $images,
        'payment_methods' => $paymentMethods,
        'upi_id' => trim($body['upi_id'] ?? ''),
        'qr_code' => trim($body['qr_code'] ?? ''),
        'bank_details' => trim($body['bank_details'] ?? ''),
        'updated_at' => new MongoDB\BSON\UTCDateTime()
    ];

    if ($turfId !== '') {
        try {
            $oid = new MongoDB\BSON\ObjectId($turfId);
        } catch (Exception $e) {
            jsonOut(['error' => 'Invalid turf ID'], 400);
        }
        $existing = $turfsCol->findOne(['_id' => $oid, 'owner_id' => $user['id']]);
        if (!$existing) jsonOut(['error' => 'Turf not found or unauthorized'], 404);

        $turfsCol->updateOne(['_id' => $oid], ['$set' => $data]);
        $updated = $turfsCol->findOne(['_id' => $oid]);
        jsonOut(['status' => 'updated', 'turf' => formatTurf($updated)]);
    } else {
        $data['special_overrides'] = (object)[];
        $data['created_at'] = new MongoDB\BSON\UTCDateTime();
        $res = $turfsCol->insertOne($data);
        $created = $turfsCol->findOne(['_id' => $res->getInsertedId()]);
        jsonOut(['status' => 'created', 'turf' => formatTurf($created)]);
    }
}

// Toggle maintenance / open status quickly
if ($action === 'set_status') {
    $user = requireAuth('owner');
    $turfId = trim($body['turf_id'] ?? '');
    $status = ($body['status'] ?? 'open') === 'maintenance' ? 'maintenance' : 'open';
    $note = trim($body['maintenance_note'] ?? '');

    try {
        $oid = new MongoDB\BSON\ObjectId($turfId);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid turf ID'], 400);
    }
    $turfsCol->updateOne(
        ['_id' => $oid, 'owner_id' => $user['id']],
        ['$set' => ['status' => $status, 'maintenance_note' => $note, 'updated_at' => new MongoDB\BSON\UTCDateTime()]]
    );
    jsonOut(['status' => 'ok', 'turf_status' => $status]);
}

// Special case slot availability override (block/open specific date+slot)
if ($action === 'set_override') {
    $user = requireAuth('owner');
    $turfId = trim($body['turf_id'] ?? '');
    $date = trim($body['date'] ?? '');
    $slot = trim($body['slot'] ?? '');
    $state = trim($body['state'] ?? 'blocked'); // 'blocked', 'open', or 'remove'

    if ($turfId === '' || $date === '' || $slot === '') {
        jsonOut(['error' => 'Turf ID, date, and slot are required'], 400);
    }
    try {
        $oid = new MongoDB\BSON\ObjectId($turfId);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid turf ID'], 400);
    }
    $key = $date . '|' . $slot;
    if ($state === 'remove') {
        $turfsCol->updateOne(
            ['_id' => $oid, 'owner_id' => $user['id']],
            ['$unset' => ['special_overrides.' . $key => '']]
        );
    } else {
        $turfsCol->updateOne(
            ['_id' => $oid, 'owner_id' => $user['id']],
            ['$set' => ['special_overrides.' . $key => $state]]
        );
    }
    $updated = $turfsCol->findOne(['_id' => $oid]);
    jsonOut(['status' => 'ok', 'turf' => formatTurf($updated)]);
}

jsonOut(['error' => 'Invalid turf action'], 400);