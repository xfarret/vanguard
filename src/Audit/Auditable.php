<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * Entité dont les créations, modifications et suppressions sont écrites dans audit_logs,
 * au format du paquet Laravel motomedialab/simple-laravel-audit (trait AuditableModel).
 */
interface Auditable
{
    /**
     * Nom de la classe du modèle Laravel, écrit dans le contexte (« App\Models\BackupTask »),
     * pour que l'historique reste homogène avant et après la bascule.
     */
    public static function getAuditClass(): string;

    /**
     * Colonnes à ne pas journaliser, en plus de AuditLogger::ALWAYS_EXCLUDED.
     *
     * @return list<string>
     */
    public static function getExcludedFromAuditing(): array;

    public function getId(): mixed;
}
