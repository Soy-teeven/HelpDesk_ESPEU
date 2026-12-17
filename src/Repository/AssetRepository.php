<?php

// Centraliza las consultas y operaciones de la colección de activos de MongoDB.

declare(strict_types=1);

namespace HelpDesk\Repository;

use HelpDesk\Infrastructure\MongoConnection;
use MongoDB\BSON\ObjectId;
use MongoDB\Collection;

final class AssetRepository
{
    private Collection $collection;

    public function __construct(MongoConnection $connection)
    {
        $this->collection = $connection->database()->selectCollection('activos');
        // El índice único protege el código aunque dos solicitudes intenten registrarlo a la vez.
        $this->collection->createIndex(['codigo' => 1], ['unique' => true]);
    }

    /** @return list<object> */
    public function all(): array
    {
        return $this->collection->find([], ['sort' => ['codigo' => 1]])->toArray();
    }

    public function findByCode(string $code): ?object
    {
        return $this->collection->findOne(['codigo' => strtoupper($code)]);
    }

    public function findById(string $id): ?object
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return null;
        }

        return $this->collection->findOne(['_id' => new ObjectId($id)]);
    }

    public function create(array $asset): string
    {
        return (string) $this->collection->insertOne($asset)->getInsertedId();
    }

    public function update(string $id, array $asset): bool
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return false;
        }

        return $this->collection->updateOne(
            ['_id' => new ObjectId($id)],
            ['$set' => $asset],
        )->getMatchedCount() === 1;
    }

    public function delete(string $id): bool
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return false;
        }

        return $this->collection->deleteOne(['_id' => new ObjectId($id)])->getDeletedCount() === 1;
    }
}
