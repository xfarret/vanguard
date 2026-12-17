<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\Entity\BackupTask;
use Cron\CronExpression;
use Cron\FieldFactory;

/**
 * Planning d'une tâche de sauvegarde, en UTC comme dans Laravel. Chaque mode devient une
 * expression cron :
 * - cron personnalisé : tel quel ;
 * - quotidien à HH:MM : « MM HH * * * » ;
 * - hebdomadaire à HH:MM : « MM HH * * <jour> », avec le jour fixe de la tâche.
 */
final class BackupScheduleService
{
    private const string TIMEZONE = 'UTC';

    /**
     * Nombre de jours examinés pour trouver deux exécutions à la même minute.
     */
    private const int CONFLICT_DAYS = 366;

    /**
     * @return string|null null pour une tâche sans planning (lancée à la main seulement)
     */
    public static function cronExpression(BackupTask $task): ?string
    {
        $custom = $task->getCustomCronExpression();
        if (null !== $custom) {
            return CronExpression::isValidExpression($custom) ? new CronExpression($custom)->getExpression() : null;
        }
        if (1 !== preg_match('/^(\d{1,2}):(\d{2})$/', (string) $task->getTimeToRunAt(), $time)) {
            return null;
        }
        $at = \sprintf('%d %d', (int) $time[2], (int) $time[1]);

        return match ($task->getFrequency()) {
            BackupTask::FREQUENCY_DAILY => $at.' * * *',
            BackupTask::FREQUENCY_WEEKLY => null !== $task->getWeeklyDay() ? $at.' * * '.$task->getWeeklyDay() : null,
            default => null,
        };
    }

    public function isDueAt(BackupTask $task, \DateTimeImmutable $minute): bool
    {
        $expression = self::cronExpression($task);

        return null !== $expression && new CronExpression($expression)->isDue($minute, self::TIMEZONE);
    }

    /**
     * Dernière exécution prévue avant $before (incluse), ou null sans planning.
     */
    public function previousRunBefore(BackupTask $task, \DateTimeImmutable $before): ?\DateTimeImmutable
    {
        $expression = self::cronExpression($task);
        if (null === $expression) {
            return null;
        }

        return \DateTimeImmutable::createFromMutable(new CronExpression($expression)->getPreviousRunDate($before, 0, true, self::TIMEZONE));
    }

    public function nextRunAfter(BackupTask $task, \DateTimeImmutable $after): ?\DateTimeImmutable
    {
        $expression = self::cronExpression($task);
        if (null === $expression) {
            return null;
        }

        return \DateTimeImmutable::createFromMutable(new CronExpression($expression)->getNextRunDate($after, 0, false, self::TIMEZONE));
    }

    /**
     * Les deux expressions ont-elles une exécution à la même minute dans les 366 jours
     * qui suivent $from ? Les heures et les minutes d'une expression cron se combinent
     * entre elles chaque jour où le jour, le mois et le jour de la semaine correspondent :
     * il suffit de comparer ces deux champs, puis de chercher un jour commun.
     */
    public function conflicts(string $first, string $second, \DateTimeImmutable $from): bool
    {
        $a = self::fields($first);
        $b = self::fields($second);
        if ([] === array_intersect(self::expand($a[0], 0, 59), self::expand($b[0], 0, 59))
            || [] === array_intersect(self::expand($a[1], 0, 23), self::expand($b[1], 0, 23))) {
            return false;
        }

        $day = $from->setTimezone(new \DateTimeZone(self::TIMEZONE))->setTime(0, 0);
        for ($i = 0; $i < self::CONFLICT_DAYS; ++$i, $day = $day->modify('+1 day')) {
            if (self::runsOn($a, $day) && self::runsOn($b, $day)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le jour correspond-il aux champs jour, mois et jour de la semaine ? Même règle que
     * CronExpression : quand le jour du mois et le jour de la semaine sont tous deux
     * restreints, l'un ou l'autre suffit. CronExpression::isDue() n'est pas utilisé : pour
     * une date qui n'existe jamais (30 février), il cherche la prochaine exécution
     * jusqu'à sa limite d'itérations, soit 2,6 s pour 366 jours.
     *
     * @param array{string, string, string, string, string} $fields
     */
    private static function runsOn(array $fields, \DateTimeImmutable $day): bool
    {
        if (!self::satisfies(CronExpression::MONTH, $fields[3], $day)) {
            return false;
        }
        $dayOfMonth = '*' === $fields[2] || '?' === $fields[2] ? null : self::satisfies(CronExpression::DAY, $fields[2], $day);
        $dayOfWeek = '*' === $fields[4] || '?' === $fields[4] ? null : self::satisfies(CronExpression::WEEKDAY, $fields[4], $day);

        return null === $dayOfMonth || null === $dayOfWeek ? false !== $dayOfMonth && false !== $dayOfWeek : $dayOfMonth || $dayOfWeek;
    }

    private static function satisfies(int $position, string $value, \DateTimeImmutable $day): bool
    {
        $field = new FieldFactory()->getField($position);
        return array_any(explode(',', $value), fn ($part): bool => $field->isSatisfiedBy($day, $part, false));
    }

    /**
     * @return array{string, string, string, string, string}
     */
    private static function fields(string $expression): array
    {
        $fields = preg_split('/\s+/', new CronExpression($expression)->getExpression() ?? '') ?: [];

        return [$fields[0] ?? '*', $fields[1] ?? '*', $fields[2] ?? '*', $fields[3] ?? '*', $fields[4] ?? '*'];
    }

    /**
     * Valeurs d'un champ minute ou heure : « * », « ? », « 5 », « 1-5 », « *\/15 »,
     * « 10-50/10 » et leurs listes séparées par des virgules.
     *
     * @return list<int>
     */
    private static function expand(string $field, int $min, int $max): array
    {
        $values = [];
        foreach (explode(',', $field) as $part) {
            [$range, $step] = array_pad(explode('/', $part, 2), 2, '1');
            [$start, $end] = match (true) {
                '*' === $range, '?' === $range => [$min, $max],
                str_contains($range, '-') => array_map(intval(...), explode('-', $range, 2)),
                default => [(int) $range, str_contains($part, '/') ? $max : (int) $range],
            };
            for ($value = $start; $value <= $end; $value += max(1, (int) $step)) {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }
}
