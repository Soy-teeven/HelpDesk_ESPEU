<?php

// Coordina el registro y la autenticación; el repositorio valida y guarda los usuarios.

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Http\Request;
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
        $name = Request::text($data, 'nombre');
        $email = Request::text($data, 'email');
        $password = Request::text($data, 'password');

        $id = $this->users->create($name, $email, $password);
        SessionAuth::login($id);

        return ['id' => $id, 'nombre' => trim($name), 'email' => mb_strtolower($email), 'rol' => 'usuario'];
    }

    /** @param array<string, mixed> $data */
    public function login(array $data): array
    {
        $email = trim(Request::text($data, 'email'));
        $password = Request::text($data, 'password');
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($password) <= 255
            ? $this->users->findByEmail($email)
            : null;
        if ($user === null || !($user->activo ?? false) || !password_verify($password, (string) $user->passwordHash)) {
            throw new InvalidArgumentException('Credenciales inválidas.');
        }

        SessionAuth::login((string) $user->_id);
        return self::serialize($user);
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

        return self::serialize($user);
    }

    /** @return list<array{id: string, nombre: string, email: string, rol: string}> */
    public function staff(): array
    {
        return array_map(self::serialize(...), $this->users->staff());
    }

    private static function serialize(object $user): array
    {
        return [
            'id' => (string) $user->_id,
            'nombre' => $user->nombre,
            'email' => $user->email,
            'rol' => $user->rol,
        ];
    }
}
