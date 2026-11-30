<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The daily farm diary: every piece of work recorded on the day, who did it, where, on how much land, with what.
 *
 *  diary_entries         one activity: date and time, type, enterprise (crop season/plots, flock, livestock unit, land),
 *                        area, result quantity, notes; late entries carry a reason; review flags
 *  diary_entry_workers   who worked and for how long (named staff or casual workers)
 *  diary_entry_inputs    products used (stock linking comes with the inventory module)
 *  diary_entry_photos    evidence photos
 *  diary_days            supervisor approval of a day; an approved day is locked
 *  diary_changes         audit trail of every change to an entry after it was saved
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->date('entry_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('activity_type', 30);
            $table->string('title');
            $table->foreignId('crop_season_id')->nullable()->constrained()->nullOnDelete();
            $table->json('plot_ids')->nullable();
            $table->foreignId('crop_activity_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('livestock_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('area_value', 14, 4)->nullable();
            $table->string('area_unit', 10)->nullable();
            $table->decimal('area_m2', 16, 4)->nullable();
            $table->decimal('quantity', 14, 3)->nullable();         // result: kg harvested, birds vaccinated, crates collected
            $table->string('quantity_unit', 30)->nullable();
            $table->decimal('water_litres', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_late')->default(false);
            $table->string('late_reason')->nullable();
            $table->json('review_flags')->nullable();               // e.g. ["no_area"]
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['farm_id', 'entry_date']);
            $table->index(['crop_season_id', 'entry_date']);
        });

        Schema::create('diary_entry_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diary_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('hours', 6, 2)->nullable();
            $table->decimal('units', 12, 2)->nullable();             // piece work: crates, plots, bags
            $table->timestamps();
        });

        Schema::create('diary_entry_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diary_entry_id')->constrained()->cascadeOnDelete();
            $table->string('item');
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('batch', 60)->nullable();
            $table->timestamps();
        });

        Schema::create('diary_entry_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diary_entry_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('diary_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1);
            $table->date('day');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->unique(['farm_id', 'day']);
        });

        Schema::create('diary_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('diary_entry_id')->index();  // kept after the entry is deleted
            $table->date('entry_date');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 12);                           // updated | deleted
            $table->json('changes')->nullable();                    // {field: [old, new]}
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_changes');
        Schema::dropIfExists('diary_days');
        Schema::dropIfExists('diary_entry_photos');
        Schema::dropIfExists('diary_entry_inputs');
        Schema::dropIfExists('diary_entry_workers');
        Schema::dropIfExists('diary_entries');
    }
};
