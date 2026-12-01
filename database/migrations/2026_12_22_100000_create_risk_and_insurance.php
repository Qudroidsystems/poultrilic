<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Insurance policies and claims, risk register, compliance documents vault. New expense category: insurance. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('insurer');
            $table->string('policy_number')->nullable();
            $table->string('cover', 20);
            $table->text('covers')->nullable();
            $table->decimal('sum_insured', 16, 2)->nullable();
            $table->decimal('premium', 14, 2)->nullable();
            $table->date('premium_paid_on')->nullable();
            $table->foreignId('premium_expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('broker')->nullable();
            $table->string('contact')->nullable();
            $table->string('document_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 20)->unique();
            $table->foreignId('insurance_policy_id')->constrained('insurance_policies');
            $table->date('incident_on');
            $table->foreignId('loss_event_id')->nullable()->constrained('loss_events')->nullOnDelete();
            $table->foreignId('flock_id')->nullable()->constrained('flocks')->nullOnDelete();
            $table->foreignId('crop_season_id')->nullable()->constrained('crop_seasons')->nullOnDelete();
            $table->text('description');
            $table->decimal('amount_claimed', 14, 2);
            $table->date('submitted_on')->nullable();
            $table->string('status', 12)->default('draft');      // draft | submitted | approved | rejected | paid
            $table->decimal('amount_paid', 14, 2)->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_into_account_id')->nullable()->constrained('ledger_accounts')->nullOnDelete();
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('risks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('title');
            $table->string('category', 20);
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('impact');
            $table->string('owner')->nullable();
            $table->text('controls')->nullable();
            $table->text('actions')->nullable();
            $table->date('review_on')->nullable();
            $table->string('status', 10)->default('open');      // open | managed | closed
            $table->foreignId('insurance_policy_id')->nullable()->constrained('insurance_policies')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('compliance_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('kind', 20);
            $table->string('issuer')->nullable();
            $table->string('number')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('file_path')->nullable();
            $table->boolean('restricted')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (Schema::hasTable('ledger_accounts')) {
            \App\Support\ChartOfAccounts::seed();   // expense account for the insurance category
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_documents');
        Schema::dropIfExists('risks');
        Schema::dropIfExists('insurance_claims');
        Schema::dropIfExists('insurance_policies');
    }
};
