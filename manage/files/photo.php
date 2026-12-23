<?php
// Sends one site photo (or its thumbnail) to a signed-in user. Photos are never reachable by a
// plain web address; this is the only way to see them.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/siteentries.php';
requireLogin();

function photoNotFound(): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Photo not found.';
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$stmt = getDB()->prepare("SELECT * FROM site_entry_photos WHERE id = ?");
$stmt->execute([$id]);
$photo = $stmt->fetch();
if (!$photo) photoNotFound();

$name = !empty($_GET['thumb']) ? $photo['thumb_name'] : $photo['file_name'];
if (!siteValidFileName($name)) photoNotFound();
$path = siteUploadDir() . '/' . $name;
if (!is_file($path)) photoNotFound();

// The stored type is fixed at upload time; never trust the file extension or content to pick it.
$mime = isset(SITE_MIME_EXT[$photo['mime']]) ? $photo['mime'] : 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="photo-' . $id . '.' . (SITE_MIME_EXT[$mime] ?? 'bin') . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=604800');   // a photo never changes once saved
readfile($path);
