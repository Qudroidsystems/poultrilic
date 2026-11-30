<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Double-entry accounts. Every money record already kept (egg and order invoices, payments, expenses, store
 * receipts and issues, supplier bills and payments) posts its own journal entry; manual journals cover the rest
 * (opening balances, capital, loans, bank charges, transfers, depreciation). Months can be closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('code', 10);
            $table->string('name');
            $table->string('type', 12);                       // asset | liability | equity | income | expense
            $table->string('system_key', 40)->nullable();     // used by automatic postings
            $table->boolean('is_money')->default(false);      // cash, bank or mobile money: payments can go in and out
            $table->json('methods')->nullable();              // payment methods that land in this account
            $table->boolean('active')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['farm_id', 'code']);
            $table->unique(['farm_id', 'system_key']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('number', 20)->unique();
            $table->date('entry_date');
            $table->string('description');
            $table->string('source_key', 60)->nullable()->index();   // e.g. sale:12 — the record it was posted from
            $table->string('source_url')->nullable();
            $table->boolean('is_adjustment')->default(false);        // change to a record in a closed month
            $table->foreignId('reverses_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('entry_date');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained();
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('credit', 16, 2)->default(0);
            $table->string('memo')->nullable();
            $table->string('enterprise', 12)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['ledger_account_id', 'journal_entry_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('supplier_bill_id')->nullable()->after('crop_variety_id')->constrained()->nullOnDelete();
            $table->foreignId('paid_from_account_id')->nullable()->after('supplier_bill_id')->constrained('ledger_accounts')->nullOnDelete();
        });

        // Charge-to-bill link for expenses posted from supplier bills before this migration
        foreach (DB::table('supplier_bill_lines')->whereNotNull('expense_id')->get(['supplier_bill_id', 'expense_id']) as $l) {
            DB::table('expenses')->where('id', $l->expense_id)->update(['supplier_bill_id' => $l->supplier_bill_id]);
        }
        foreach (DB::table('supplier_bills')->where('status', 'posted')->get(['id', 'bill_number']) as $b) {
            DB::table('expenses')->where('description', 'Delivery charge (' . $b->bill_number . ')')->update(['supplier_bill_id' => $b->id]);
        }

        \App\Support\ChartOfAccounts::seed();
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_from_account_id');
            $table->dropConstrainedForeignId('supplier_bill_id');
        });
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
