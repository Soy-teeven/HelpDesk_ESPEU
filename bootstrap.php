<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\QrCodeService;
use HelpDesk\Service\SlaService;

require __DIR__ . '/vendor/autoload.php';

if (is_file(__DIR__ . '/.env')) {
    Dotenv::createImmutable(__DIR__)->safeLoad();
}

$database = new MongoConnection(
    $_ENV['MONGODB_URI'] ?? 'mongodb://127.0.0.1:27017',
    $_ENV['MONGODB_DATABASE'] ?? 'helpdesk_espeu',
);

return [
    'appEnv' => $_ENV['APP_ENV'] ?? 'production',
    'sessionName' => $_ENV['SESSION_NAME'] ?? 'helpdesk_espeu_session',
    'database' => $database,
    'users' => new UserRepository($database),
    'assets' => new AssetRepository($database),
    'qrCodes' => new QrCodeService(__DIR__ . '/storage/qrcodes'),
    'tickets' => new TicketRepository($database),
    'sla' => new SlaService(),
];
