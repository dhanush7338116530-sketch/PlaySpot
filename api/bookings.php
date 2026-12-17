<?php
require_once __DIR__ . '/helpers.php';

$action = $_GET['action'] ?? '';
$body = getJsonBody();
$bookingsCol = $db->selectCollection('bookings');
$turfsCol = $db->selectCollection('turfs');

function formatBooking($doc): array {
    return [
        'id' => (string)$doc['_id'],
        'turf_id' => $doc['turf_id'] ?? '',
        'turf_name' => $doc['turf_name'] ?? '',
        'owner_id' => $doc['owner_id'] ?? '',
        'player_id' => $doc['player_id'] ?? '',
        'player_name' => $doc['player_name'] ?? '',
        'player_mobile' => $doc['player_mobile'] ?? '',
        'sport' => $doc['sport'] ?? '',
        'date' => $doc['date'] ?? '',
        'slot' => $doc['slot'] ?? '',
        'slot_mode' => $doc['slot_mode'] ?? 'hourly',
        'amount' => floatval($doc['amount'] ?? 0),
        'payment_method' => $doc['payment_method'] ?? 'upi',
        'payment_ref' => $doc['payment_ref'] ?? '',
        'payment_status' => $doc['payment_status'] ?? 'paid',
        'status' => $doc['status'] ?? 'confirmed', // confirmed, waitlisted, hold, cancelled
        'created_at' => isset($doc['created_at']) ? $doc['created_at']->toDateTime()->format('Y-m-d H:i') : ''
    ];
}

function promoteNextWaitlist($bookingsCol, string $turfId, string $date, string $slot): ?array {
    $next = $bookingsCol->findOne(
        [
            'turf_id' => $turfId,
            'date' => $date,
            'slot' => $slot,
            'status' => 'waitlisted'
        ],
        ['sort' => ['created_at' => 1]]
    );
    if ($next) {
        $bookingsCol->updateOne(
            ['_id' => $next['_id']],
            ['$set' => [
                'status' => 'confirmed',
                'updated_at' => new MongoDB\BSON\UTCDateTime()
            ]]
        );
        $next['status'] = 'confirmed';
        return formatBooking($next);
    }
    return null;
}

// Create a booking (player) — auto-confirmed or auto-waitlisted if full
if ($action === 'create') {
    $user = requireAuth('player');
    $turfId = trim($body['turf_id'] ?? '');
    $date = trim($body['date'] ?? '');
    $slot = trim($body['slot'] ?? '');
    $sport = trim($body['sport'] ?? '');
    $paymentMethod = trim($body['payment_method'] ?? 'upi');
    $paymentRef = trim($body['payment_ref'] ?? '');

    if ($turfId === '' || $date === '' || $slot === '' || $sport === '') {
        jsonOut(['error' => 'Turf, date, slot, and sport are required'], 400);
    }

    try {
        $turf = $turfsCol->findOne(['_id' => new MongoDB\BSON\ObjectId($turfId)]);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid turf ID'], 400);
    }
    if (!$turf) jsonOut(['error' => 'Turf not found'], 404);
    if (($turf['status'] ?? 'open') === 'maintenance') {
        jsonOut(['error' => 'This turf is currently closed due to maintenance'], 400);
    }

    $overrideKey = $date . '|' . $slot;
    $overrides = isset($turf['special_overrides']) ? (array)$turf['special_overrides'] : [];
    if (($overrides[$overrideKey] ?? '') === 'blocked') {
        jsonOut(['error' => 'This slot is blocked by the owner'], 400);
    }

    // Check if slot already has a confirmed or hold booking
    $occupied = $bookingsCol->findOne([
        'turf_id' => $turfId,
        'date' => $date,
        'slot' => $slot,
        'status' => ['$in' => ['confirmed', 'hold']]
    ]);

    $status = $occupied ? 'waitlisted' : 'confirmed';
    $amount = ($turf['slot_mode'] ?? 'hourly') === 'daily'
        ? floatval($turf['daily_price'] ?? 0)
        : floatval($turf['hourly_price'] ?? 0);

    $doc = [
        'turf_id' => $turfId,
        'turf_name' => $turf['name'],
        'owner_id' => $turf['owner_id'],
        'player_id' => $user['id'],
        'player_name' => $user['name'],
        'player_mobile' => $user['mobile'],
        'sport' => $sport,
        'date' => $date,
        'slot' => $slot,
        'slot_mode' => $turf['slot_mode'] ?? 'hourly',
        'amount' => $amount,
        'payment_method' => $paymentMethod,
        'payment_ref' => $paymentRef !== '' ? $paymentRef : ('PS-' . strtoupper(substr(uniqid(), -6))),
        'payment_status' => $status === 'waitlisted' ? 'pending_waitlist' : 'paid',
        'status' => $status,
        'created_at' => new MongoDB\BSON\UTCDateTime()
    ];

    $res = $bookingsCol->insertOne($doc);
    $created = $bookingsCol->findOne(['_id' => $res->getInsertedId()]);
    jsonOut(['status' => 'ok', 'booking' => formatBooking($created)]);
}

// Get booked/held/waitlisted slot status for a turf + date
if ($action === 'slot_status') {
    $turfId = trim($_GET['turf_id'] ?? '');
    $date = trim($_GET['date'] ?? '');
    if ($turfId === '' || $date === '') {
        jsonOut(['error' => 'Turf ID and date required'], 400);
    }
    $docs = $bookingsCol->find([
        'turf_id' => $turfId,
        'date' => $date,
        'status' => ['$in' => ['confirmed', 'hold', 'waitlisted']]
    ]);
    $slots = [];
    foreach ($docs as $d) {
        $s = $d['slot'];
        if (!isset($slots[$s])) {
            $slots[$s] = ['booked' => false, 'hold' => false, 'waitlist_count' => 0];
        }
        if ($d['status'] === 'confirmed') $slots[$s]['booked'] = true;
        if ($d['status'] === 'hold') $slots[$s]['hold'] = true;
        if ($d['status'] === 'waitlisted') $slots[$s]['waitlist_count']++;
    }
    jsonOut(['slots' => $slots]);
}

// List bookings for current player
if ($action === 'my_bookings') {
    $user = requireAuth('player');
    $docs = $bookingsCol->find(['player_id' => $user['id']], ['sort' => ['created_at' => -1]]);
    $list = [];
    foreach ($docs as $d) $list[] = formatBooking($d);
    jsonOut(['bookings' => $list]);
}

// List bookings for current owner's turfs
if ($action === 'owner_bookings') {
    $user = requireAuth('owner');
    $docs = $bookingsCol->find(['owner_id' => $user['id']], ['sort' => ['created_at' => -1]]);
    $list = [];
    foreach ($docs as $d) $list[] = formatBooking($d);
    jsonOut(['bookings' => $list]);
}

// Owner updates booking status (confirm, hold, cancel) + AUTO WAITLIST PROMOTION
if ($action === 'update_status') {
    $user = requireAuth('owner');
    $bookingId = trim($body['booking_id'] ?? '');
    $newStatus = trim($body['status'] ?? '');
    $allowed = ['confirmed', 'hold', 'cancelled'];

    if (!in_array($newStatus, $allowed, true)) {
        jsonOut(['error' => 'Invalid booking status'], 400);
    }

    try {
        $oid = new MongoDB\BSON\ObjectId($bookingId);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid booking ID'], 400);
    }

    $booking = $bookingsCol->findOne(['_id' => $oid, 'owner_id' => $user['id']]);
    if (!$booking) jsonOut(['error' => 'Booking not found or unauthorized'], 404);

    $oldStatus = $booking['status'] ?? '';
    $bookingsCol->updateOne(
        ['_id' => $oid],
        ['$set' => ['status' => $newStatus, 'updated_at' => new MongoDB\BSON\UTCDateTime()]]
    );

    $promoted = null;
    if ($newStatus === 'cancelled' && in_array($oldStatus, ['confirmed', 'hold'], true)) {
        $promoted = promoteNextWaitlist($bookingsCol, $booking['turf_id'], $booking['date'], $booking['slot']);
    }

    jsonOut([
        'status' => 'ok',
        'promoted' => $promoted
    ]);
}

// Player cancels their own booking + AUTO WAITLIST PROMOTION
if ($action === 'player_cancel') {
    $user = requireAuth('player');
    $bookingId = trim($body['booking_id'] ?? '');

    try {
        $oid = new MongoDB\BSON\ObjectId($bookingId);
    } catch (Exception $e) {
        jsonOut(['error' => 'Invalid booking ID'], 400);
    }

    $booking = $bookingsCol->findOne(['_id' => $oid, 'player_id' => $user['id']]);
    if (!$booking) jsonOut(['error' => 'Booking not found'], 404);

    $oldStatus = $booking['status'] ?? '';
    $bookingsCol->updateOne(
        ['_id' => $oid],
        ['$set' => ['status' => 'cancelled', 'updated_at' => new MongoDB\BSON\UTCDateTime()]]
    );

    $promoted = null;
    if (in_array($oldStatus, ['confirmed', 'hold'], true)) {
        $promoted = promoteNextWaitlist($bookingsCol, $booking['turf_id'], $booking['date'], $booking['slot']);
    }

    jsonOut(['status' => 'ok', 'promoted' => $promoted]);
}

jsonOut(['error' => 'Invalid booking action'], 400);