<?php
// The uncropped picture of a piece, for the crop tool. Pieces never cropped have no separate copy yet: their web copy is the whole picture.
require __DIR__ . '/inc/auth.php';
require_login();

$it = get_item((int)($_GET['id'] ?? 0));
$f = $it ? master_path((int)$it['id']) : '';
if ($it && !is_file($f)) { $f = UPLOAD_DIR . '/' . $it['filename']; }
if (!$it || !is_file($f)) { http_response_code(404); exit('Not found'); }
session_write_close();
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($f));
header('Cache-Control: private, max-age=86400');
header_remove('Pragma');
readfile($f);
