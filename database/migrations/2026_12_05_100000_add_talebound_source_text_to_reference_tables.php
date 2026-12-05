<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-game source texts of mounts, battle pets and toys, in English: the only place where the
 * client says that a collectible comes from the Talebound game mode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wow_ref_mount', function (Blueprint $blueprint): void {
            $blueprint->text('source_text_lang')->default('');
        });

        Schema::create('wow_ref_battle_pet_species', function (Blueprint $blueprint): void {
            $blueprint->integer('id')->primary();
            $blueprint->text('source_text_lang')->default('');
        });

        Schema::create('wow_ref_toy', function (Blueprint $blueprint): void {
            $blueprint->integer('id')->primary();
            $blueprint->integer('item_id')->nullable();
            $blueprint->text('source_text_lang')->default('');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wow_ref_toy');
        Schema::dropIfExists('wow_ref_battle_pet_species');

        Schema::table('wow_ref_mount', function (Blueprint $blueprint): void {
            $blueprint->dropColumn('source_text_lang');
        });
    }
};
