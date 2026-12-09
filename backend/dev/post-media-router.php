<?php

// Router for the loopback listener behind the development tunnel.
define('WRITEPATH', dirname(__DIR__) . '/writable/');
require dirname(__DIR__) . '/app/Services/PostMediaStorage.php';

use App\Services\PostMediaStorage;

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    || !preg_match('#^/api/v1/post-media/([a-f0-9]{48})$#D', $_SERVER['REQUEST_URI'], $match)
    || !($metadata = PostMediaStorage::metadata($match[1]))) {
    http_response_code(404);
    return;
}

$file = WRITEPATH . 'post-media/' . $match[1];
header('Content-Type: ' . $metadata['mime']);
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    readfile($file);
}
