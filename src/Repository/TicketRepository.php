<?php

// Centraliza las consultas y actualizaciones de la colección de tickets de MongoDB.

declare(strict_types=1);

namespace HelpDesk\Repository;

use HelpDesk\Infrastructure\MongoConnection;
use MongoDB\BSON\ObjectId;
use MongoDB\Collection;

final class TicketRepository
{
    private Collection $collection;

    public function __construct(MongoConnection $connection)
    {
        $this->collection = $connection->database()->selectCollection('tickets');
        $this->collection->createIndex(['codigo' => 1], ['unique' => true]);
        $this->collection->createIndex(['reportero.id' => 1, 'creadoEn' => -1]);
        $this->collection->createIndex(['tecnico.id' => 1, 'estado' => 1]);
        $this->collection->createIndex(['activo.codigo' => 1]);
    }

    /** @return list<object> */
    public function list(array $filter): array
    {
        return $this->collection->find($filter, ['sort' => ['creadoEn' => -1]])->toArray();
    }

    public function findById(string $id): ?object
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return null;
        }

        return $this->collection->findOne(['_id' => new ObjectId($id)]);
    }

    public function findByCode(string $code): ?object
    {
        return $this->collection->findOne(['codigo' => strtoupper($code)]);
    }

    public function hasForAsset(string $code): bool
    {
        return $this->collection->countDocuments(['activo.codigo' => $code], ['limit' => 1]) > 0;
    }

    public function hasForUser(string $id): bool
    {
        return $this->collection->countDocuments(['$or' => [
            ['reportero.id' => $id],
            ['tecnico.id' => $id],
            ['comentarios.autor.id' => $id],
        ]], ['limit' => 1]) > 0;
    }

    public function create(array $ticket): string
    {
        return (string) $this->collection->insertOne($ticket)->getInsertedId();
    }

    public function update(string $id, array $changes, array $unset = [], ?array $history = null, ?array $comment = null): bool
    {
        $operation = ['$set' => $changes];
        if ($unset !== []) {
            $operation['$unset'] = array_fill_keys($unset, '');
        }
        if ($history !== null) {
            $operation['$push']['historialSla'] = $history;
        }
        if ($comment !== null) {
            $operation['$push']['comentarios'] = $comment;
        }
        return $this->collection->updateOne(
            ['_id' => new ObjectId($id)],
            $operation,
        )->getMatchedCount() === 1;
    }

    public function addComment(string $id, array $comment): bool
    {
        return $this->collection->updateOne(
            ['_id' => new ObjectId($id)],
            ['$push' => ['comentarios' => $comment], '$set' => ['actualizadoEn' => new \MongoDB\BSON\UTCDateTime()]],
        )->getMatchedCount() === 1;
    }
}
