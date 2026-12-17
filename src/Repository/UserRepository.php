<?php

// Valida y almacena usuarios en MongoDB; las contraseñas se guardan mediante un hash de PHP.

declare(strict_types=1);

namespace HelpDesk\Repository;

use HelpDesk\Infrastructure\MongoConnection;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\Collection;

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

    public function create(string $name, string $email, string $password, string $role = 'usuario'): string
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
        if (mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres y no superar 72 bytes.');
        }
        if (!in_array($role, ['usuario', 'tecnico', 'administrador'], true)) {
            throw new InvalidArgumentException('El rol del usuario no es válido.');
        }
        if ($this->findByEmail($email) !== null) {
            throw new InvalidArgumentException('El correo ya está registrado.');
        }

        // Se guarda un hash; al iniciar sesión password_verify compara la contraseña con ese hash.
        $result = $this->collection->insertOne([
            'nombre' => $name,
            'email' => $email,
            'passwordHash' => password_hash($password, PASSWORD_DEFAULT),
            'rol' => $role,
            'activo' => true,
            'creadoEn' => new \MongoDB\BSON\UTCDateTime(),
        ]);

        return (string) $result->getInsertedId();
    }

    /** @return list<object> */
    public function staff(): array
    {
        return $this->collection->find([
            'activo' => true,
            'rol' => ['$in' => ['administrador', 'tecnico']],
        ], ['sort' => ['nombre' => 1]])->toArray();
    }
}
