<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The titles of the game, with the achievements that give them. Only the title detail of
 * the API carries that link: it is kept so that the next import reads the details of new
 * titles alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wow_titles', function (Blueprint $blueprint): void {
            $blueprint->integer('id')->primary();
            $blueprint->string('name_fr');
            $blueprint->string('name_en')->nullable();
            $blueprint->json('achievement_ids');
            $blueprint->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wow_titles');
    }
};
