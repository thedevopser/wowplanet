<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_logins', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('bnet_user_id')->index();
            $blueprint->timestampTz('logged_in_at')->index();
            $blueprint->string('origin', 16);
            $blueprint->string('database_list', 32)->nullable();
            $blueprint->string('trigger', 16);

            $blueprint->foreign('bnet_user_id')->references('bnet_user_id')->on('players')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_logins');
    }
};
