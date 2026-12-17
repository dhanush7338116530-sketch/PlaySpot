<?php
require_once __DIR__ . '/helpers.php';
$user = requireAuth('owner');

$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

$allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
$type = $_GET['type'] ?? 'turf'; // 'turf' or 'qr'

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['file'])) {
    jsonOut(['error' => 'No file uploaded'], 400);
}

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    jsonOut(['error' => 'Upload failed with error code ' . $file['error']], 400);
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExt, true)) {
    jsonOut(['error' => 'Only JPG, JPEG, PNG, and WEBP images are allowed'], 400);
}

if ($file['size'] > 5 * 1024 * 1024) {
    jsonOut(['error' => 'File must be smaller than 5 MB'], 400);
}

$prefix = $type === 'qr' ? 'qr_' : 'turf_';
$filename = $prefix . uniqid('', true) . '.' . $ext;
$target = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $target)) {
    jsonOut(['error' => 'Could not save uploaded file'], 500);
}

jsonOut([
    'status' => 'ok',
    'url' => 'uploads/' . $filename
]);