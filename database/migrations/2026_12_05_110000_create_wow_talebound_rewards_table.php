<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rewards of the Talebound game mode, rebuilt by its import stage. A mount, a pet, a toy
 * and a title may share a Blizzard identifier: the kind is part of the key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wow_talebound_rewards', function (Blueprint $blueprint): void {
            $blueprint->string('kind', 16);
            $blueprint->integer('blizzard_id');
            $blueprint->integer('item_id')->nullable();
            $blueprint->string('name_fr');
            $blueprint->string('name_en')->nullable();
            $blueprint->string('icon_url')->nullable();
            $blueprint->integer('achievement_id')->nullable();
            $blueprint->timestamps();

            $blueprint->primary(['kind', 'blizzard_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wow_talebound_rewards');
    }
};
