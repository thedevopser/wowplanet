<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remembered_logins', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->char('selector', 24)->unique();
            $blueprint->char('validator_hash', 64);
            $blueprint->string('bnet_user_id')->index();
            $blueprint->timestampTz('expires_at');
            $blueprint->timestampTz('last_used_at')->nullable();
            $blueprint->timestampTz('created_at');

            $blueprint->foreign('bnet_user_id')->references('bnet_user_id')->on('players')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remembered_logins');
    }
};
