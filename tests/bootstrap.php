<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Tests read and write a copy of tests/fixtures/content in var/test (see .env.test), never the real content/ and data/.
$fs = new Filesystem();
$fs->remove(dirname(__DIR__).'/var/test');
$fs->mirror(dirname(__DIR__).'/tests/fixtures/content', dirname(__DIR__).'/var/test/content');
