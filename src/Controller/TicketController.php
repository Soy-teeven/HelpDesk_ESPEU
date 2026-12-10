<?php

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\SlaService;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;

final class TicketController
{
    /** @var list<string> */
    private const STATES = ['abierto', 'en_proceso', 'resuelto', 'cerrado'];

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly AssetRepository $assets,
        private readonly UserRepository $users,
        private readonly SlaService $sla,
    ) {
    }

    /** @param array{id: string, nombre: string, email: string, rol: string} $user */
    public function create(array $data, array $user): array
    {
        $assetCode = strtoupper(trim((string) ($data['activoCodigo'] ?? '')));
        $asset = $this->assets->findByCode($assetCode);
        if ($asset === null) {
            throw new InvalidArgumentException('El activo seleccionado no existe.');
        }

        $title = trim((string) ($data['titulo'] ?? ''));
        $description = trim((string) ($data['descripcion'] ?? ''));
        $priority = strtolower((string) ($data['prioridad'] ?? 'media'));
        if (mb_strlen($title) < 5 || mb_strlen($title) > 150 || mb_strlen($description) < 10 || mb_strlen($description) > 5000 || !preg_match('/\p{L}/u', $title) || !preg_match('/[\p{L}\p{N}]/u', $description)) {
            throw new InvalidArgumentException('Introduce un título con letras (5 a 150 caracteres) y una descripción válida (10 a 5000 caracteres).');
        }
        $this->sla->hoursFor($priority);

        $createdAt = new UTCDateTime();
        $ticket = [
            'codigo' => $this->newCode(),
            'activo' => [
                'codigo' => $asset->codigo,
                'nombre' => $asset->nombre,
                'tipo' => $asset->tipo,
                'ubicacion' => $asset->ubicacion,
            ],
            'titulo' => $title,
            'descripcion' => $description,
            'prioridad' => $priority,
            'estado' => 'abierto',
            'reportero' => ['id' => $user['id'], 'nombre' => $user['nombre'], 'email' => $user['email']],
            'tecnico' => null,
            'comentarios' => [],
            'creadoEn' => $createdAt,
            'actualizadoEn' => $createdAt,
            'venceEn' => $this->sla->dueAt($createdAt, $priority),
        ];

        $ticket['_id'] = new \MongoDB\BSON\ObjectId($this->tickets->create($ticket));
        return $this->serialize((object) $ticket);
    }

    /** @param array{id: string, rol: string} $user @return list<array<string, mixed>> */
    public function list(array $user, ?string $assetCode = null): array
    {
        $filter = [];
        if (!in_array($user['rol'], ['administrador', 'tecnico'], true)) {
            $filter['reportero.id'] = $user['id'];
        }
        if ($assetCode !== null && $assetCode !== '') {
            $filter['activo.codigo'] = strtoupper($assetCode);
        }

        return array_map(fn (object $ticket): array => $this->serialize($ticket), $this->tickets->list($filter));
    }

    /** @param array{id: string, rol: string} $user */
    public function get(string $id, array $user): ?array
    {
        $ticket = $this->tickets->findById($id);
        if ($ticket === null || !$this->canAccess($ticket, $user)) {
            return null;
        }

        return $this->serialize($ticket);
    }

    /** @param array<string, mixed> $data */
    public function update(string $id, array $data): array
    {
        $ticket = $this->tickets->findById($id);
        if ($ticket === null) {
            throw new InvalidArgumentException('Ticket no encontrado.');
        }

        $changes = ['actualizadoEn' => new UTCDateTime()];
        if (isset($data['estado'])) {
            $state = strtolower((string) $data['estado']);
            if (!in_array($state, self::STATES, true)) {
                throw new InvalidArgumentException('El estado no es válido.');
            }
            $changes['estado'] = $state;
            if ($state === 'resuelto') {
                $changes['resueltoEn'] = new UTCDateTime();
            }
            if ($state === 'cerrado') {
                $changes['cerradoEn'] = new UTCDateTime();
            }
        }
        if (isset($data['prioridad'])) {
            $priority = strtolower((string) $data['prioridad']);
            $this->sla->hoursFor($priority);
            $changes['prioridad'] = $priority;
            $changes['venceEn'] = $this->sla->dueAt($ticket->creadoEn, $priority);
        }
        if (array_key_exists('tecnicoId', $data)) {
            $tech = $this->users->findById((string) $data['tecnicoId']);
            if ($tech === null || !in_array($tech->rol, ['administrador', 'tecnico'], true)) {
                throw new InvalidArgumentException('El técnico seleccionado no es válido.');
            }
            $changes['tecnico'] = ['id' => (string) $tech->_id, 'nombre' => $tech->nombre, 'email' => $tech->email];
        }

        $this->tickets->update($id, $changes);
        $updated = $this->tickets->findById($id);
        return $this->serialize($updated);
    }

    /** @param array{id: string, nombre: string, rol: string} $user */
    public function addComment(string $id, string $body, array $user): array
    {
        $ticket = $this->tickets->findById($id);
        if ($ticket === null || !$this->canAccess($ticket, $user)) {
            throw new InvalidArgumentException('Ticket no encontrado.');
        }
        if (mb_strlen(trim($body)) < 2 || mb_strlen(trim($body)) > 2000 || !preg_match('/[\p{L}\p{N}]/u', $body)) {
            throw new InvalidArgumentException('El comentario debe contener entre 2 y 2000 caracteres válidos.');
        }

        $this->tickets->addComment($id, [
            'autor' => ['id' => $user['id'], 'nombre' => $user['nombre'], 'rol' => $user['rol']],
            'mensaje' => trim($body),
            'creadoEn' => new UTCDateTime(),
        ]);

        return $this->serialize($this->tickets->findById($id));
    }

    /** @param array{id: string, rol: string} $user */
    private function canAccess(object $ticket, array $user): bool
    {
        return in_array($user['rol'], ['administrador', 'tecnico'], true)
            || ($ticket->reportero->id ?? null) === $user['id'];
    }

    private function newCode(): string
    {
        do {
            $code = 'TCK-' . gmdate('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        } while ($this->tickets->findByCode($code) !== null);

        return $code;
    }

    /** @return array<string, mixed> */
    private function serialize(object $ticket): array
    {
        $comments = [];
        foreach ($ticket->comentarios ?? [] as $comment) {
            $comments[] = [
                'autor' => ['id' => $comment->autor->id, 'nombre' => $comment->autor->nombre, 'rol' => $comment->autor->rol],
                'mensaje' => $comment->mensaje,
                'creadoEn' => $this->date($comment->creadoEn),
            ];
        }

        return [
            'id' => (string) $ticket->_id,
            'codigo' => $ticket->codigo,
            'activo' => (array) $ticket->activo,
            'titulo' => $ticket->titulo,
            'descripcion' => $ticket->descripcion,
            'prioridad' => $ticket->prioridad,
            'estado' => $ticket->estado,
            'reportero' => (array) $ticket->reportero,
            'tecnico' => $ticket->tecnico === null ? null : (array) $ticket->tecnico,
            'comentarios' => $comments,
            'creadoEn' => $this->date($ticket->creadoEn),
            'actualizadoEn' => $this->date($ticket->actualizadoEn),
            'sla' => $this->sla->status($ticket->venceEn, $ticket->prioridad),
        ];
    }

    private function date(UTCDateTime $date): string
    {
        return $date->toDateTime()->format(DATE_ATOM);
    }
}
