<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;

/** @var \ReceiptLens\Config\Settings $settings */
$settings = require __DIR__ . '/../bootstrap.php';

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->addErrorMiddleware(($_ENV['APP_DEBUG'] ?? 'false') === 'true', true, true);

// Placeholder: le route reali verranno aggiunte nelle fasi successive.
$app->get('/api/health', function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
    $response->getBody()->write((string) json_encode(['status' => 'ok']));

    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
