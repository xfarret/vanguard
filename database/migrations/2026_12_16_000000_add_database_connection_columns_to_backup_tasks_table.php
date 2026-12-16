<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_tasks', function (Blueprint $table): void {
            $table->string('database_type')->nullable()->after('database_name');
            $table->string('database_host')->nullable()->after('database_type');
            $table->unsignedInteger('database_port')->nullable()->after('database_host');
        });
    }

    public function down(): void
    {
        Schema::table('backup_tasks', function (Blueprint $table): void {
            $table->dropColumn(['database_type', 'database_host', 'database_port']);
        });
    }
};
