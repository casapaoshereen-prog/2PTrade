<?php
/** Lightweight internet check used by the PWA before writing local actions. */
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');

echo json_encode(['ok' => true]);
