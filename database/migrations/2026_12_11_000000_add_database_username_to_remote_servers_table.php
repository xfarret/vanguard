<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_servers', function (Blueprint $table): void {
            $table->string('database_username')->nullable()->after('database_password');
        });
    }

    public function down(): void
    {
        Schema::table('remote_servers', function (Blueprint $table): void {
            $table->dropColumn('database_username');
        });
    }
};
