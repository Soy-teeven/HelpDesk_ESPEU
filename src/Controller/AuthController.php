<?php

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Repository\UserRepository;
use HelpDesk\Security\SessionAuth;
use InvalidArgumentException;

final class AuthController
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /** @param array<string, mixed> $data */
    public function register(array $data): array
    {
        $name = (string) ($data['nombre'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $password = (string) ($data['password'] ?? '');

        if (mb_strlen(trim($name)) < 3 || mb_strlen(trim($name)) > 100 || !preg_match("/^[\\p{L}\\p{M} .'-]+$/u", trim($name)) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 255) {
            throw new InvalidArgumentException('Introduce un nombre válido con letras, correo válido y contraseña de 8 a 255 caracteres.');
        }
        if ($this->users->findByEmail($email) !== null) {
            throw new InvalidArgumentException('El correo ya está registrado.');
        }

        $id = $this->users->create($name, $email, $password);
        SessionAuth::login($id);

        return ['id' => $id, 'nombre' => trim($name), 'email' => mb_strtolower($email), 'rol' => 'usuario'];
    }

    /** @param array<string, mixed> $data */
    public function login(array $data): array
    {
        $user = $this->users->findByEmail((string) ($data['email'] ?? ''));
        if ($user === null || !($user->activo ?? false) || !password_verify((string) ($data['password'] ?? ''), (string) $user->passwordHash)) {
            throw new InvalidArgumentException('Credenciales inválidas.');
        }

        SessionAuth::login((string) $user->_id);
        return ['id' => (string) $user->_id, 'nombre' => $user->nombre, 'email' => $user->email, 'rol' => $user->rol];
    }

    public function current(?string $userId): ?array
    {
        if ($userId === null) {
            return null;
        }

        $user = $this->users->findById($userId);
        if ($user === null || !($user->activo ?? false)) {
            return null;
        }

        return [
            'id' => (string) $user->_id,
            'nombre' => $user->nombre,
            'email' => $user->email,
            'rol' => $user->rol,
        ];
    }

    /** @return list<array{id: string, nombre: string, email: string, rol: string}> */
    public function staff(): array
    {
        return array_map(static fn (object $user): array => [
            'id' => (string) $user->_id,
            'nombre' => $user->nombre,
            'email' => $user->email,
            'rol' => $user->rol,
        ], $this->users->staff());
    }
}
