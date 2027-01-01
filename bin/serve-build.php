<?php

declare(strict_types=1);

// Router for "php -S -t build": mimics Cloudflare Pages (/planning → planning.html, unknown → 404.html).
$root = __DIR__.'/../build';
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', \PHP_URL_PATH);
if ('/' !== $path && is_file($root.$path)) {
    return false;
}
$file = '/' === $path ? $root.'/index.html' : $root.$path.'.html';
if (!is_file($file)) {
    http_response_code(404);
    $file = $root.'/404.html';
}
header('Content-Type: text/html; charset=UTF-8');
readfile($file);
