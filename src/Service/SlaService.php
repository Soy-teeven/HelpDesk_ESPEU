<?php

// Define los plazos por prioridad y calcula el vencimiento y semáforo de los tickets activos.

declare(strict_types=1);

namespace HelpDesk\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;

final class SlaService
{
    /** @var array<string, int> */
    private const HOURS_BY_PRIORITY = [
        'critica' => 2,
        'alta' => 4,
        'media' => 12,
        'baja' => 24,
    ];

    public function hoursFor(string $priority): int
    {
        if (!isset(self::HOURS_BY_PRIORITY[$priority])) {
            throw new InvalidArgumentException('La prioridad no es válida.');
        }

        return self::HOURS_BY_PRIORITY[$priority];
    }

    public function dueAt(UTCDateTime $createdAt, string $priority): UTCDateTime
    {
        $date = DateTimeImmutable::createFromMutable($createdAt->toDateTime())
            ->setTimezone(new DateTimeZone('UTC'))
            ->add(new DateInterval('PT' . $this->hoursFor($priority) . 'H'));

        return new UTCDateTime($date);
    }

    /** @return array{horas: int, venceEn: string, minutosRestantes: int, semaforo: string} */
    public function status(UTCDateTime $dueAt, string $priority): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $due = DateTimeImmutable::createFromMutable($dueAt->toDateTime())->setTimezone(new DateTimeZone('UTC'));
        $remainingMinutes = (int) floor(($due->getTimestamp() - $now->getTimestamp()) / 60);
        $totalMinutes = $this->hoursFor($priority) * 60;

        return [
            'horas' => $this->hoursFor($priority),
            'venceEn' => $due->format(DATE_ATOM),
            'minutosRestantes' => $remainingMinutes,
            'semaforo' => $remainingMinutes <= 0
                ? 'rojo'
                : ($remainingMinutes <= (int) ceil($totalMinutes * 0.25) ? 'amarillo' : 'verde'),
        ];
    }
}
