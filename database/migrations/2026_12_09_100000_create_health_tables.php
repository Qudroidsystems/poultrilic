<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Poultry health: vaccination programmes (by age), each flock's calendar, and every vaccination, treatment,
 * deworming, vet visit or disease case. Drugs with a withdrawal period stop eggs (and birds for meat) from
 * being sold until it ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('meat_withdrawal_days')->nullable()->after('withdrawal_days');
        });

        Schema::create('vaccination_programmes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('flock_type', 20)->nullable();     // layer | broiler | null = any
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('vaccination_programme_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vaccination_programme_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('age_days');          // from hatch
            $table->string('vaccine');
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('route', 20)->default('water');
            $table->unsignedSmallInteger('repeat_every_days')->nullable();  // boosters, e.g. every 56 days in lay
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('flocks', function (Blueprint $table) {
            $table->foreignId('vaccination_programme_id')->nullable()->after('status')->constrained()->nullOnDelete();
        });

        Schema::create('health_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 30)->unique();
            $table->foreignId('flock_id')->constrained()->cascadeOnDelete();
            $table->date('event_date');
            $table->string('kind', 20);                        // vaccination | treatment | deworming | supplement | vet_visit | disease
            $table->foreignId('vaccination_programme_item_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date')->nullable();               // the programme date this vaccination fulfils
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name')->nullable();
            $table->decimal('quantity', 12, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('route', 20)->nullable();
            $table->unsignedInteger('birds')->nullable();
            $table->unsignedSmallInteger('course_days')->default(1);
            $table->string('reason')->nullable();               // disease, signs or purpose
            $table->text('signs')->nullable();
            $table->string('vet_name')->nullable();
            $table->string('batch_no', 60)->nullable();
            $table->unsignedSmallInteger('egg_withdrawal_days')->default(0);
            $table->unsignedSmallInteger('meat_withdrawal_days')->default(0);
            $table->date('eggs_ok_from')->nullable();           // first day eggs may be sold again
            $table->date('meat_ok_from')->nullable();
            $table->unsignedInteger('deaths')->nullable();     // for disease cases
            $table->string('operator_name')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['flock_id', 'event_date']);
            $table->index(['flock_id', 'eggs_ok_from']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('withdrawal_note')->nullable()->after('notes');   // confirmation that no withheld eggs were sold
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn('withdrawal_note'));
        Schema::dropIfExists('health_events');
        Schema::table('flocks', fn (Blueprint $t) => $t->dropConstrainedForeignId('vaccination_programme_id'));
        Schema::dropIfExists('vaccination_programme_items');
        Schema::dropIfExists('vaccination_programmes');
        Schema::table('store_items', fn (Blueprint $t) => $t->dropColumn('meat_withdrawal_days'));
    }
};
