<?php

// Crea el cliente MongoDB y proporciona acceso a la base configurada en el entorno.

declare(strict_types=1);

namespace HelpDesk\Infrastructure;

use MongoDB\Client;
use MongoDB\Database;

final class MongoConnection
{
    private Client $client;

    public function __construct(
        private readonly string $uri,
        private readonly string $databaseName,
    ) {
        $this->client = new Client($this->uri, [], [
            'serverSelectionTimeoutMS' => 5000,
        ]);
    }

    public function database(): Database
    {
        return $this->client->selectDatabase($this->databaseName);
    }

    public function ping(): bool
    {
        $result = $this->client->selectDatabase('admin')
            ->command(['ping' => 1])
            ->toArray()[0];

        return (float) ($result->ok ?? 0) === 1.0;
    }
}
