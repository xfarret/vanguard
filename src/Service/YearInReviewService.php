<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Helper\FileSizeHelper;
use App\Manager\BackupTaskDataManager;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Bilan de l'année du profil (YearInReviewPage de Laravel), calculé à la demande puis
 * gardé en cache. Écarts voulus : la clé du cache porte l'année (Laravel montrait le
 * bilan de l'année précédente l'année suivante), et le volume sauvegardé ne compte que
 * les sauvegardes de l'utilisateur. L'année est en UTC, comme dans Laravel.
 */
readonly class YearInReviewService
{
    public function __construct(
        private BackupTaskManager $backupTaskManager,
        private BackupTaskLogManager $backupTaskLogManager,
        private BackupTaskDataManager $backupTaskDataManager,
        #[Autowire(service: 'cache.year_in_review')]
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    public function year(): int
    {
        return (int) $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y');
    }

    /**
     * Bilan déjà calculé, ou null.
     *
     * @return array{backup_tasks_created: int, backup_tasks_ran: int, successful_backup_tasks: int, data_amount: string}|null
     */
    public function find(User $user): ?array
    {
        $item = $this->cache->getItem($this->key($user));
        $data = $item->get();
        if (!$item->isHit() || !\is_array($data)) {
            return null;
        }

        return [
            'backup_tasks_created' => \is_int($data['backup_tasks_created'] ?? null) ? $data['backup_tasks_created'] : 0,
            'backup_tasks_ran' => \is_int($data['backup_tasks_ran'] ?? null) ? $data['backup_tasks_ran'] : 0,
            'successful_backup_tasks' => \is_int($data['successful_backup_tasks'] ?? null) ? $data['successful_backup_tasks'] : 0,
            'data_amount' => \is_string($data['data_amount'] ?? null) ? $data['data_amount'] : '',
        ];
    }

    /**
     * Calcule le bilan de l'année en cours et le garde en cache sans expiration
     * (generateYearInReviewData()).
     *
     * @return array{backup_tasks_created: int, backup_tasks_ran: int, successful_backup_tasks: int, data_amount: string}
     */
    public function generate(User $user): array
    {
        $start = new \DateTimeImmutable(\sprintf('%d-01-01 00:00:00', $this->year()), new \DateTimeZone('UTC'));
        $end = $start->modify('+1 year -1 second');
        $logs = $this->backupTaskLogManager->countForUserBetween($user, $start, $end);
        $data = [
            'backup_tasks_created' => $this->backupTaskManager->countCreatedForUserSince($user, $start),
            'backup_tasks_ran' => $logs['total'],
            'successful_backup_tasks' => $logs['successful'],
            'data_amount' => FileSizeHelper::format($this->backupTaskDataManager->sumSizeForUser($user, $start)),
        ];

        $this->cache->save($this->cache->getItem($this->key($user))->set($data));

        return $data;
    }

    private function key(User $user): string
    {
        return \sprintf('year_in_review_%d_%d', $this->year(), $user->getId());
    }
}
