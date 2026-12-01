<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SOP library and training: staff list (extended with pay in the labour module), versioned SOPs with checked translations,
 * training records with refresher dates. Diary workers are linked to the staff list by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('job_title')->nullable();
            $table->string('kind', 20)->default('permanent');     // permanent | casual | contract | student
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('started_on')->nullable();
            $table->date('left_on')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('diary_entry_workers', function (Blueprint $table) {
            $table->foreignId('worker_id')->nullable()->after('user_id')->constrained('workers')->nullOnDelete();
        });

        Schema::create('sops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('code', 20);
            $table->string('title');
            $table->string('category', 20)->default('poultry');
            $table->json('activity_types')->nullable();          // diary activities this SOP covers
            $table->boolean('high_risk')->default(false);         // only trained staff may do the work
            $table->unsignedSmallInteger('refresh_months')->default(12);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('sop_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_id')->constrained('sops')->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->longText('body');
            $table->string('changes')->nullable();
            $table->string('status', 10)->default('draft');      // draft | approved | retired
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('approved_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sop_id', 'version']);
        });

        Schema::create('sop_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sop_version_id')->constrained('sop_versions')->cascadeOnDelete();
            $table->string('language', 5);                        // yo | pcm | ig | ha
            $table->longText('body');
            $table->string('translated_by')->nullable();
            $table->string('checked_by')->nullable();
            $table->date('checked_on')->nullable();
            $table->timestamps();
            $table->unique(['sop_version_id', 'language']);
        });

        Schema::create('training_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->foreignId('sop_id')->constrained('sops')->cascadeOnDelete();
            $table->foreignId('sop_version_id')->nullable()->constrained('sop_versions')->nullOnDelete();
            $table->date('trained_on');
            $table->string('trainer')->nullable();
            $table->string('method', 20)->default('on_the_job');   // classroom | on_the_job | assessment
            $table->boolean('passed')->default(true);
            $table->date('valid_until')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_records');
        Schema::dropIfExists('sop_translations');
        Schema::dropIfExists('sop_versions');
        Schema::dropIfExists('sops');
        Schema::table('diary_entry_workers', fn (Blueprint $t) => $t->dropConstrainedForeignId('worker_id'));
        Schema::dropIfExists('workers');
    }
};
