<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_destinations', function (Blueprint $table): void {
            $table->string('sftp_host')->nullable();
            $table->unsignedInteger('sftp_port')->nullable();
            $table->string('sftp_username')->nullable();
            $table->string('sftp_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('backup_destinations', function (Blueprint $table): void {
            $table->dropColumn(['sftp_host', 'sftp_port', 'sftp_username', 'sftp_path']);
        });
    }
};
