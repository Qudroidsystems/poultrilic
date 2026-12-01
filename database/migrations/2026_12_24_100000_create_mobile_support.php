<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile app support: voice notes on diary entries (with an optional transcript a supervisor checks),
 * app wording in English / Yoruba / Pidgin that the farm can edit and have checked, and SMS entry from basic phones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_voice_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diary_entry_id')->constrained('diary_entries')->cascadeOnDelete();
            $table->string('path');
            $table->unsignedInteger('seconds')->nullable();
            $table->text('transcript')->nullable();
            $table->string('language', 5)->nullable();
            $table->boolean('transcript_checked')->default(false);
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('app_strings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->text('en');
            $table->text('yo')->nullable();
            $table->text('pcm')->nullable();
            $table->string('yo_checked_by')->nullable();
            $table->string('pcm_checked_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('direction', 3);               // in | out
            $table->string('phone', 30)->index();
            $table->text('body');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('received');   // received | done | rejected | sent | failed
            $table->string('result')->nullable();
            $table->string('provider_id')->nullable();
            $table->timestamps();
        });

        Schema::table('flocks', function (Blueprint $table) {
            $table->string('sms_code', 10)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('flocks', fn (Blueprint $t) => $t->dropColumn('sms_code'));
        Schema::dropIfExists('sms_messages');
        Schema::dropIfExists('app_strings');
        Schema::dropIfExists('diary_voice_notes');
    }
};
