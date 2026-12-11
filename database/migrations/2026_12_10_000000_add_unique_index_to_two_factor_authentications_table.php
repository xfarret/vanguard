<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * laragear/two-factor 4.1 creates a unique index on the authenticatable morph
 * for new installs. Databases migrated with 2.x lack it: add it here so every
 * install ends up with the same schema.
 *
 * Duplicate rows would make the index creation fail. Rather than deleting 2FA
 * data, the migration then skips the index and logs a warning.
 */
return new class extends Migration
{
    private const string TABLE = 'two_factor_authentications';

    private const string INDEX = 'two_factor_authenticatable_unique';

    public function up(): void
    {
        if (Schema::hasIndex(self::TABLE, self::INDEX)) {
            return;
        }

        $duplicates = DB::table(self::TABLE)
            ->select('authenticatable_type', 'authenticatable_id')
            ->groupBy('authenticatable_type', 'authenticatable_id')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        if ($duplicates > 0) {
            Log::warning(sprintf(
                'Skipped unique index %s: %d models have several two-factor rows. Remove the duplicates, then run: '
                . 'php artisan migrate:refresh --path=database/migrations/%s',
                self::INDEX,
                $duplicates,
                basename(__FILE__),
            ));

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unique(['authenticatable_type', 'authenticatable_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        // Nothing to undo: on new installs the index belongs to the package's own migration.
    }
};
