<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expansion_reports', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->char('evidence_fingerprint', 64);
            $blueprint->timestamp('created_at');
        });

        Schema::create('expansion_report_counts', function (Blueprint $blueprint): void {
            $blueprint->foreignId('report_id')->constrained('expansion_reports')->cascadeOnDelete();
            $blueprint->string('type', 16);
            $blueprint->smallInteger('current_expansion')->nullable();
            $blueprint->smallInteger('proposed_expansion');
            $blueprint->string('source', 16);
            $blueprint->unsignedInteger('elements');

            $blueprint->unique(['report_id', 'type', 'current_expansion', 'proposed_expansion', 'source'])->nullsNotDistinct();
        });

        Schema::create('expansion_report_items', function (Blueprint $blueprint): void {
            $blueprint->foreignId('report_id')->constrained('expansion_reports')->cascadeOnDelete();
            $blueprint->string('type', 16);
            $blueprint->integer('element_id');
            $blueprint->string('name_fr');
            $blueprint->smallInteger('current_expansion')->nullable();
            $blueprint->smallInteger('proposed_expansion');
            $blueprint->string('source', 16);
            $blueprint->string('change', 16);
            $blueprint->smallInteger('blizzard_expansion')->nullable();
            $blueprint->string('blizzard_method', 16)->nullable();
            $blueprint->string('blizzard_version', 32)->nullable();
            $blueprint->integer('att_patch')->nullable();
            $blueprint->integer('tier_id')->nullable();
            $blueprint->boolean('is_disagreement')->default(false);
            $blueprint->boolean('in_sample')->default(false);

            $blueprint->unique(['report_id', 'type', 'element_id']);
            $blueprint->index(['report_id', 'type', 'change']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expansion_report_items');
        Schema::dropIfExists('expansion_report_counts');
        Schema::dropIfExists('expansion_reports');
    }
};
