<?php

namespace App\Support;

/**
 * Statuts de rendez-vous et transitions autorisées.
 *
 * scheduled ──► confirmed ──► completed
 *     │            │
 *     ├──► cancelled ◄┘
 *     └──► no_show ──► scheduled (reprogrammation)
 */
class AppointmentStatus
{
    public const SCHEDULED = 'scheduled';
    public const CONFIRMED = 'confirmed';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
    public const NO_SHOW = 'no_show';

    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        self::SCHEDULED => [self::CONFIRMED, self::CANCELLED, self::COMPLETED, self::NO_SHOW],
        self::CONFIRMED => [self::COMPLETED, self::CANCELLED, self::NO_SHOW],
        self::NO_SHOW => [self::SCHEDULED],
        self::COMPLETED => [],
        self::CANCELLED => [],
    ];

    /** @var array<string, string> */
    public const LABELS = [
        self::SCHEDULED => 'Prévu',
        self::CONFIRMED => 'Confirmé',
        self::COMPLETED => 'Terminé',
        self::CANCELLED => 'Annulé',
        self::NO_SHOW => 'Absent',
    ];

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::LABELS);
    }
}
