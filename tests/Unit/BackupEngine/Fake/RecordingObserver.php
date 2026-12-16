<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Fake;

use App\BackupEngine\BackupObserver;
use App\BackupEngine\Model\ScriptSettings;

final class RecordingObserver implements BackupObserver
{
    /** @var list<string> */
    public array $outputs = [];

    public int $reachable = 0;

    public int $progress = 0;

    /** @var list<array{id: string, output: string, successful: bool}> */
    public array $scripts = [];

    public function onOutput(string $output): void
    {
        $this->outputs[] = $output;
    }

    public function onServerReachable(): void
    {
        ++$this->reachable;
    }

    public function onScriptFinished(ScriptSettings $script, string $output, bool $successful): void
    {
        $this->scripts[] = ['id' => $script->id, 'output' => $output, 'successful' => $successful];
    }

    public function onProgress(): void
    {
        ++$this->progress;
    }
}
