<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_visit_days', function (Blueprint $blueprint): void {
            $blueprint->string('bnet_user_id');
            $blueprint->date('visited_on')->index();

            $blueprint->primary(['bnet_user_id', 'visited_on']);
            $blueprint->foreign('bnet_user_id')->references('bnet_user_id')->on('players')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_visit_days');
    }
};
