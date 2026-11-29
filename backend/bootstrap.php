<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use ReceiptLens\Config\Settings;

require __DIR__ . '/vendor/autoload.php';

$projectRoot = dirname(__DIR__);
Dotenv::createImmutable($projectRoot)->safeLoad();

return Settings::fromEnvironment($projectRoot, $_ENV);
