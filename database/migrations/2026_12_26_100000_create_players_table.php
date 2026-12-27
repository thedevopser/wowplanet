<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $blueprint): void {
            $blueprint->string('bnet_user_id')->primary();
            $blueprint->string('battletag', 64)->nullable();
            $blueprint->text('blizzard_token')->nullable();
            $blueprint->timestampTz('blizzard_token_expires_at')->nullable();
            $blueprint->jsonb('characters')->default('[]');
            $blueprint->timestampTz('characters_synced_at')->nullable();
            $blueprint->timestampTz('first_seen_at');
            $blueprint->timestampTz('last_seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('players');
    }
};
