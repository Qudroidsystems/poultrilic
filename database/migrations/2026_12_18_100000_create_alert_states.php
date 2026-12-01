<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alerts centre: each person's dismissed/snoozed alerts, and their daily email summary choice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('alert_key', 191);
            $table->string('state', 10);                 // dismissed | snoozed
            $table->dateTime('until')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'alert_key']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('alert_digest', 10)->default('off')->after('remember_token');   // off | danger | all
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('alert_digest'));
        Schema::dropIfExists('alert_states');
    }
};
