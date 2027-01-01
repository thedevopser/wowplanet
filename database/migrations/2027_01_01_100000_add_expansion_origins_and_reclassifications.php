<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\OriginColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array CATALOGUE_TABLES = ['wow_quests', 'wow_achievements', 'wow_recipes'];

    public function up(): void
    {
        foreach (self::CATALOGUE_TABLES as $table) {
            Schema::table($table, OriginColumns::addTo(...));
        }

        Schema::create('expansion_reclassifications', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->foreignId('report_id')->nullable()->constrained('expansion_reports')->nullOnDelete();
            $blueprint->char('evidence_fingerprint', 64);
            $blueprint->unsignedInteger('elements');
            $blueprint->timestamp('created_at');
            $blueprint->timestamp('undone_at')->nullable();
        });

        Schema::create('expansion_restore_points', function (Blueprint $blueprint): void {
            $blueprint->foreignId('reclassification_id')->constrained('expansion_reclassifications')->cascadeOnDelete();
            $blueprint->string('type', 16);
            $blueprint->integer('element_id');
            $blueprint->smallInteger('expansion_id')->nullable();
            OriginColumns::addTo($blueprint);

            $blueprint->primary(['type', 'element_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expansion_restore_points');
        Schema::dropIfExists('expansion_reclassifications');

        foreach (self::CATALOGUE_TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn(array_keys(OriginColumns::TYPES)));
        }
    }
};
