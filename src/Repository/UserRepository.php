<?php

// Valida y almacena usuarios en MongoDB; las contraseñas se guardan mediante un hash de PHP.

declare(strict_types=1);

namespace HelpDesk\Repository;

use HelpDesk\Infrastructure\MongoConnection;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\Collection;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Operation\FindOneAndUpdate;

final class UserRepository
{
    private Collection $collection;

    public function __construct(MongoConnection $connection)
    {
        $this->collection = $connection->database()->selectCollection('usuarios');
    }

    /** @return object|null */
    public function findByEmail(string $email): ?object
    {
        return $this->collection->findOne(['email' => mb_strtolower($email)]);
    }

    /** @return object|null */
    public function findById(string $id): ?object
    {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return null;
        }

        return $this->collection->findOne(['_id' => new ObjectId($id)]);
    }

    public function create(string $name, string $email, string $password, string $role = 'usuario', ?array $recovery = null): string
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 100
            || !preg_match("/^[\p{L}\p{M} .'-]+$/u", $name) || !preg_match('/\p{L}/u', $name)) {
            throw new InvalidArgumentException('El nombre debe contener letras y tener entre 3 y 100 caracteres.');
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Introduce un correo válido.');
        }
        self::validatePassword($password);
        if (!in_array($role, ['usuario', 'tecnico', 'administrador'], true)) {
            throw new InvalidArgumentException('El rol del usuario no es válido.');
        }
        if ($this->findByEmail($email) !== null) {
            throw new InvalidArgumentException('El correo ya está registrado.');
        }

        // Se guarda un hash; al iniciar sesión password_verify compara la contraseña con ese hash.
        $account = [
            'nombre' => $name,
            'email' => $email,
            'passwordHash' => password_hash($password, PASSWORD_DEFAULT),
            'rol' => $role,
            'activo' => true,
            'creadoEn' => new \MongoDB\BSON\UTCDateTime(),
        ];
        if ($recovery !== null) {
            $account['recuperacion'] = $recovery;
        }
        return (string) $this->collection->insertOne($account)->getInsertedId();
    }

    public static function validatePassword(string $password): void
    {
        if (mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres y no superar 72 bytes.');
        }
    }

    public function configureRecovery(object $user, array $recovery): bool
    {
        return $this->collection->updateOne(
            ['_id' => $user->_id, 'activo' => true, 'passwordHash' => $user->passwordHash],
            ['$set' => ['recuperacion' => $recovery]],
        )->getMatchedCount() === 1;
    }

    public function reserveRecoveryAttempt(string $email): ?object
    {
        $now = new UTCDateTime();
        $cutoff = new UTCDateTime((time() - 900) * 1000);
        $activeWindow = ['$gt' => [['$ifNull' => ['$recuperacion.ventana', $cutoff]], $cutoff]];
        return $this->collection->findOneAndUpdate([
            'email' => mb_strtolower($email),
            'activo' => true,
            'recuperacion.respuesta1Hash' => ['$type' => 'string'],
            'recuperacion.respuesta2Hash' => ['$type' => 'string'],
            '$or' => [
                ['recuperacion.ventana' => ['$exists' => false]],
                ['recuperacion.ventana' => ['$lte' => $cutoff]],
                ['recuperacion.intentos' => ['$lt' => 5]],
            ],
        ], [
            ['$set' => [
                'recuperacion.ventana' => ['$cond' => [$activeWindow, '$recuperacion.ventana', $now]],
                'recuperacion.intentos' => ['$cond' => [$activeWindow, ['$add' => ['$recuperacion.intentos', 1]], 1]],
            ]],
        ], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
    }

    public function resetPassword(object $user, string $password): bool
    {
        return $this->collection->updateOne(
            [
                '_id' => $user->_id,
                'activo' => true,
                'passwordHash' => $user->passwordHash,
                'recuperacion.respuesta1Hash' => $user->recuperacion->respuesta1Hash,
                'recuperacion.respuesta2Hash' => $user->recuperacion->respuesta2Hash,
            ],
            [
                '$set' => ['passwordHash' => password_hash($password, PASSWORD_DEFAULT), 'versionSesion' => bin2hex(random_bytes(16))],
                '$unset' => ['recuperacion.codigoHash' => ''],
            ],
        )->getMatchedCount() === 1;
    }

    /** @return list<object> */
    public function staff(): array
    {
        return $this->collection->find([
            'activo' => true,
            'rol' => ['$in' => ['administrador', 'tecnico']],
        ], ['sort' => ['nombre' => 1]])->toArray();
    }

    public function all(): array
    {
        return $this->collection->find([], ['sort' => ['nombre' => 1]])->toArray();
    }

    public function changeAccess(string $id, string $role, bool $active): bool
    {
        return $this->collection->updateOne(
            ['_id' => new ObjectId($id)],
            ['$set' => ['rol' => $role, 'activo' => $active, 'versionSesion' => bin2hex(random_bytes(16))]],
        )->getMatchedCount() === 1;
    }

    public function delete(string $id): bool
    {
        return $this->collection->deleteOne(['_id' => new ObjectId($id)])->getDeletedCount() === 1;
    }
}
