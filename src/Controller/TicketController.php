<?php

// Coordina las incidencias, sus permisos, comentarios y cambios de estado o prioridad.

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Http\Request;
use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\SlaService;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;

final class TicketController
{
    /** @var list<string> */
    private const STATES = ['abierto', 'en_proceso', 'resuelto', 'cerrado', 'cancelado'];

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
        $assetCode = strtoupper(trim(Request::text($data, 'activoCodigo')));
        $asset = $this->assets->findByCode($assetCode);
        if ($asset === null) {
            throw new InvalidArgumentException('El activo seleccionado no existe.');
        }

        $title = trim(Request::text($data, 'titulo'));
        $description = trim(Request::text($data, 'descripcion'));
        $priority = strtolower(Request::text($data, 'prioridad', 'media'));
        if (mb_strlen($title) < 5 || mb_strlen($title) > 150 || mb_strlen($description) < 10 || mb_strlen($description) > 5000 || !preg_match('/\p{L}/u', $title) || !preg_match('/[\p{L}\p{N}]/u', $description)) {
            throw new InvalidArgumentException('Introduce un título con letras (5 a 150 caracteres) y una descripción válida (10 a 5000 caracteres).');
        }
        $this->sla->hoursFor($priority);

        // El ticket incorpora una copia del activo y comentarios anidados en un solo documento MongoDB.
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
    public function update(string $id, array $data, ?array $user = null): array
    {
        if (array_intersect_key($data, array_flip(['estado', 'prioridad', 'tecnicoId', 'mensaje'])) === []) {
            throw new InvalidArgumentException('Indica el estado, la prioridad, el técnico o un comentario.');
        }

        $ticket = $this->tickets->findById($id);
        if ($ticket === null) {
            throw new InvalidArgumentException('Ticket no encontrado.');
        }

        $now = new UTCDateTime();
        $changes = ['actualizadoEn' => $now];
        $unset = [];
        $history = null;
        $oldState = (string) $ticket->estado;
        $newState = $oldState;
        $wasFinished = in_array($oldState, ['resuelto', 'cerrado'], true);
        if (array_key_exists('estado', $data)) {
            $state = strtolower(Request::text($data, 'estado'));
            if (!in_array($state, self::STATES, true)) {
                throw new InvalidArgumentException('El estado no es válido.');
            }
            $newState = $state;
            $changes['estado'] = $state;
        }
        if (($wasFinished && $newState === 'cancelado') || ($oldState === 'cancelado' && in_array($newState, ['resuelto', 'cerrado'], true))) {
            throw new InvalidArgumentException('Primero debes reabrir el ticket para realizar ese cambio de estado.');
        }
        if (array_key_exists('prioridad', $data)) {
            $priority = strtolower(Request::text($data, 'prioridad'));
            $this->sla->hoursFor($priority);
            if (($wasFinished || $oldState === 'cancelado') && $priority !== (string) $ticket->prioridad) {
                throw new InvalidArgumentException('Para cambiar la prioridad de un ticket finalizado, primero debes reabrirlo.');
            }
            if ($priority !== (string) $ticket->prioridad) {
                $changes['prioridad'] = $priority;
                $changes['venceEn'] = $this->sla->dueAt($ticket->creadoEn, $priority);
            }
        }
        // Al finalizar, se guarda el resultado del SLA; al reabrir, se conserva el historial y se limpia el resultado vigente.
        $isFinished = in_array($newState, ['resuelto', 'cerrado'], true);
        if (!$wasFinished && $isFinished) {
            $dueAt = $changes['venceEn'] ?? $ticket->venceEn;
            $priorityAtResolution = $changes['prioridad'] ?? $ticket->prioridad;
            $compliant = (float) $now->toDateTime()->format('U.u') <= (float) $dueAt->toDateTime()->format('U.u');
            $changes['resueltoEn'] = $now;
            $changes['slaResolucion'] = ['resultado' => $compliant ? 'cumplido' : 'incumplido', 'prioridad' => $priorityAtResolution, 'venceEn' => $dueAt];
            $history = ['evento' => 'resolucion', 'fecha' => $now] + $changes['slaResolucion'];
        } elseif ($wasFinished && !$isFinished) {
            $history = ['evento' => 'reapertura', 'fecha' => $now];
            $unset = ['resueltoEn', 'cerradoEn', 'slaResolucion'];
        } elseif ($newState === 'cancelado' && $oldState !== 'cancelado') {
            $history = ['evento' => 'cancelacion', 'fecha' => $now];
        } elseif ($oldState === 'cancelado' && $newState !== 'cancelado') {
            $history = ['evento' => 'reapertura', 'fecha' => $now];
        }
        if ($newState === 'cerrado' && $oldState !== 'cerrado') {
            $changes['cerradoEn'] = $now;
        } elseif ($oldState === 'cerrado' && $newState !== 'cerrado' && !in_array('cerradoEn', $unset, true)) {
            $unset[] = 'cerradoEn';
        }
        if (array_key_exists('tecnicoId', $data)) {
            $tech = $this->users->findById(Request::text($data, 'tecnicoId'));
            if ($tech === null || !($tech->activo ?? false) || !in_array($tech->rol, ['administrador', 'tecnico'], true)) {
                throw new InvalidArgumentException('El técnico seleccionado no es válido.');
            }
            $changes['tecnico'] = ['id' => (string) $tech->_id, 'nombre' => $tech->nombre, 'email' => $tech->email];
        }

        $comment = null;
        if (array_key_exists('mensaje', $data)) {
            if ($user === null) {
                throw new InvalidArgumentException('El comentario requiere un autor.');
            }
            $comment = $this->comment(Request::text($data, 'mensaje'), $user, $now);
        }
        $this->tickets->update($id, $changes, $unset, $history, $comment);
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
        $this->tickets->addComment($id, $this->comment($body, $user, new UTCDateTime()));

        return $this->serialize($this->tickets->findById($id));
    }

    private function comment(string $body, array $user, UTCDateTime $createdAt): array
    {
        $body = trim($body);
        if (mb_strlen($body) < 2 || mb_strlen($body) > 2000 || !preg_match('/[\p{L}\p{N}]/u', $body)) {
            throw new InvalidArgumentException('El comentario debe contener entre 2 y 2000 caracteres válidos.');
        }

        return [
            'autor' => ['id' => $user['id'], 'nombre' => $user['nombre'], 'rol' => $user['rol']],
            'mensaje' => $body,
            'creadoEn' => $createdAt,
        ];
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

        $sla = $this->sla->status($ticket->venceEn, $ticket->prioridad);
        if ($ticket->estado === 'cancelado') {
            $sla['semaforo'] = null;
            $sla['minutosRestantes'] = null;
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
            'sla' => $sla + [
                'resultado' => $this->resolutionResult($ticket),
            ],
        ];
    }

    private function date(UTCDateTime $date): string
    {
        return $date->toDateTime()->format(DATE_ATOM);
    }

    private function resolutionResult(object $ticket): ?string
    {
        if (!in_array($ticket->estado, ['resuelto', 'cerrado'], true)) return null;
        if (isset($ticket->slaResolucion->resultado)) return (string) $ticket->slaResolucion->resultado;
        // Compatibilidad con tickets antiguos que registraron resolución, sin inventar fechas ausentes.
        if (isset($ticket->resueltoEn) && $ticket->resueltoEn instanceof UTCDateTime) {
            return (float) $ticket->resueltoEn->toDateTime()->format('U.u') <= (float) $ticket->venceEn->toDateTime()->format('U.u') ? 'cumplido' : 'incumplido';
        }
        return null;
    }
}
