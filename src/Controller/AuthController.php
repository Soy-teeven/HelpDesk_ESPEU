<?php

// Coordina el registro y la autenticación; el repositorio valida y guarda los usuarios.

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Http\Request;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Repository\TicketRepository;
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

        $this->checkPasswordConfirmation($data, $password);

        $id = $this->users->create($name, $email, $password, recovery: $this->recoveryHashes($data));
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

        SessionAuth::login((string) $user->_id, $user->versionSesion ?? null);
        return self::serialize($user);
    }

    public function current(?string $userId, ?string $version = null): ?array
    {
        if ($userId === null) {
            return null;
        }

        $user = $this->users->findById($userId);
        if ($user === null || !($user->activo ?? false) || ($user->versionSesion ?? null) !== $version) {
            return null;
        }

        return self::serialize($user);
    }

    public function configureRecovery(string $id, array $data): void
    {
        $user = $this->users->findById($id);
        $password = Request::text($data, 'passwordActual');
        if ($user === null || !password_verify($password, $user->passwordHash)) {
            throw new InvalidArgumentException('La contraseña actual es incorrecta.');
        }
        if (!$this->users->configureRecovery($user, $this->recoveryHashes($data))) {
            throw new InvalidArgumentException('Vuelve a iniciar sesión antes de configurar la recuperación.');
        }
    }

    public function recover(array $data): void
    {
        $email = trim(Request::text($data, 'email'));
        $password = Request::text($data, 'password');
        $this->checkPasswordConfirmation($data, $password);
        UserRepository::validatePassword($password);
        [$first, $second] = $this->recoveryAnswers($data);

        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->users->reserveRecoveryAttempt($email) : null;
        if ($user !== null) {
            $firstMatches = password_verify($first, $user->recuperacion->respuesta1Hash);
            $secondMatches = password_verify($second, $user->recuperacion->respuesta2Hash);
            if ($firstMatches && $secondMatches && $this->users->resetPassword($user, $password)) {
                return;
            }
        }
        throw new InvalidArgumentException('No se pudo comprobar la información de recuperación. Si se agotaron los intentos, vuelve a probar en 15 minutos.');
    }

    private function recoveryHashes(array $data): array
    {
        [$first, $second] = $this->recoveryAnswers($data);
        if ($first === $second) {
            throw new InvalidArgumentException('Usa dos respuestas diferentes.');
        }
        return [
            'respuesta1Hash' => password_hash($first, PASSWORD_DEFAULT),
            'respuesta2Hash' => password_hash($second, PASSWORD_DEFAULT),
        ];
    }

    private function checkPasswordConfirmation(array $data, string $password): void
    {
        // La interfaz envía la confirmación; las integraciones antiguas pueden omitirla.
        if (array_key_exists('confirmarPassword', $data) && Request::text($data, 'confirmarPassword') !== $password) {
            throw new InvalidArgumentException('Las contraseñas no coinciden.');
        }
    }

    private function recoveryAnswers(array $data): array
    {
        $answers = [];
        foreach (['respuesta1', 'respuesta2'] as $field) {
            $answer = mb_strtolower(trim(Request::text($data, $field)));
            if (mb_strlen($answer) < 2 || strlen($answer) > 72) {
                throw new InvalidArgumentException('Cada respuesta debe tener al menos 2 caracteres y no superar 72 bytes.');
            }
            $answers[] = $answer;
        }
        return $answers;
    }

    /** @return list<array{id: string, nombre: string, email: string, rol: string}> */
    public function staff(): array
    {
        return array_map(self::serialize(...), $this->users->staff());
    }

    public function listUsers(): array
    {
        return array_map(static fn ($user) => self::serialize($user) + ['activo' => (bool) ($user->activo ?? false)], $this->users->all());
    }

    public function changeAccess(string $id, array $data, string $actorId): void
    {
        $id = strtolower($id);
        $role = Request::text($data, 'rol');
        $active = $data['activo'] ?? null;
        if (!in_array($role, ['usuario', 'tecnico', 'administrador'], true) || !is_bool($active)) {
            throw new InvalidArgumentException('Selecciona un rol y un estado válidos.');
        }
        if ($id === $actorId && ($role !== 'administrador' || !$active)) {
            throw new InvalidArgumentException('No puedes desactivar tu cuenta ni quitarte el rol de administrador.');
        }
        if ($this->users->findById($id) === null || !$this->users->changeAccess($id, $role, $active)) {
            throw new InvalidArgumentException('Usuario no encontrado.');
        }
    }

    public function deleteUser(string $id, string $actorId, string $password, TicketRepository $tickets): void
    {
        $id = strtolower($id);
        $admin = $this->users->findById($actorId);
        if ($admin === null || !($admin->activo ?? false) || $admin->rol !== 'administrador'
            || !password_verify($password, (string) $admin->passwordHash)) {
            throw new InvalidArgumentException('La contraseña del administrador es incorrecta.');
        }
        if ($id === $actorId) {
            throw new InvalidArgumentException('No puedes eliminar tu propia cuenta.');
        }
        if ($this->users->findById($id) === null) {
            throw new InvalidArgumentException('Usuario no encontrado.');
        }
        // Mantiene íntegros el reportero, técnico y autores que aparecen en los tickets.
        if ($tickets->hasForUser($id)) {
            throw new InvalidArgumentException('Este usuario tiene tickets o comentarios asociados. Puedes desactivar la cuenta para conservar el historial.');
        }
        if (!$this->users->delete($id)) {
            throw new InvalidArgumentException('Usuario no encontrado.');
        }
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
