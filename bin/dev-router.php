<?php

declare(strict_types=1);

// Router for "php -S": real files under public/ are served as is, everything else goes to Symfony.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', \PHP_URL_PATH);

// /admin while developing: Sveltia CMS in "local repository" mode (Chrome or Edge, button "Work with Local
// Repository", then choose the project folder). It edits content/ directly, without GitHub. The repository and
// login address are placeholders here: app:build injects the real ones for production.
if ('/admin' === $path || '/admin/' === $path) {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__.'/../admin/index.html');

    return true;
}
if ('/admin/config.yml' === $path) {
    header('Content-Type: text/yaml; charset=utf-8');
    echo strtr((string) file_get_contents(__DIR__.'/../admin/config.yml'), [
        '__CMS_REPO__' => 'aranha-montmelian/site',
        '__CMS_AUTH_URL__' => 'https://aranha-cms.invalid',
    ]);

    return true;
}

if (\is_string($path) && '/' !== $path && is_file(__DIR__.'/../public'.$path)) {
    return false;
}

require __DIR__.'/../public/index.php';
