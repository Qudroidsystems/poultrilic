<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suppliers and purchasing: supplier register, input store (items, batches with expiry, movements),
 * purchase orders, goods received notes, supplier bills and payments.
 *
 * Costing: goods for the store are not an expense when bought; they become an expense when issued to an
 * enterprise (flock, crop season, land). Feed keeps its own register: received feed becomes a feed purchase
 * (with its expense) as before. Services and one-off goods are expensed when the bill is posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('kind', 30)->default('agro_dealer');
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number', 20)->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->string('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('store_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('name');
            $table->string('category', 40)->default('other');     // expense category when issued
            $table->string('unit', 20)->default('pieces');
            $table->string('enterprise', 12)->default('general');  // usual user of the item
            $table->boolean('is_feed')->default(false);            // received into the feed register instead
            $table->decimal('reorder_level', 12, 3)->nullable();
            $table->decimal('reorder_quantity', 12, 3)->nullable();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->unsignedSmallInteger('withdrawal_days')->nullable(); // drugs / PHI for chemicals, for later rules
            $table->boolean('active')->default(true);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('po_number', 30)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->string('status', 20)->default('draft');   // draft | ordered | part_received | received | closed | cancelled
            $table->date('ordered_on');
            $table->date('expected_on')->nullable();
            $table->string('deliver_to')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('delivery_cost', 12, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'expected_on']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->decimal('received_quantity', 12, 3)->default(0);
            $table->decimal('billed_quantity', 12, 3)->default(0);
            $table->string('category', 40)->nullable();        // for non-store lines (services)
            $table->string('enterprise', 12)->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('grn_number', 30)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('received_on');
            $table->string('delivery_ref', 60)->nullable();    // supplier's waybill / delivery note
            $table->string('vehicle', 40)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3);                 // accepted
            $table->decimal('rejected_quantity', 12, 3)->default(0);
            $table->string('reject_reason')->nullable();
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('batch_no', 60)->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();
        });

        Schema::create('store_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_line_id')->nullable()->constrained()->nullOnDelete();
            $table->date('received_on');
            $table->string('batch_no', 60)->nullable();
            $table->date('expires_on')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->decimal('remaining', 12, 3);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->timestamps();
            $table->index(['store_item_id', 'remaining']);
        });

        Schema::create('store_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('store_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                          // received | issued | adjusted | written_off
            $table->decimal('quantity', 12, 3);                  // signed: + in, − out
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->date('moved_on');
            $table->string('enterprise', 12)->nullable();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crop_season_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('land_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('area_m2', 14, 2)->nullable();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('issued_to')->nullable();             // person who collected it
            $table->string('reference', 60)->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['store_item_id', 'moved_on']);
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('bill_number', 30)->unique();         // ours
            $table->string('supplier_invoice_no', 60)->nullable();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('bill_date');
            $table->date('due_on')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('delivery_cost', 12, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('status', 12)->default('draft');     // draft | posted | void
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('supplier_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 14, 2);
            $table->string('category', 40)->nullable();
            $table->string('enterprise', 12)->nullable();
            $table->foreignId('flock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crop_season_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('supplier_bill_id')->nullable()->constrained()->nullOnDelete(); // null = advance / on account
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('method', 30)->default('transfer');
            $table->string('reference')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('feed_purchases', function (Blueprint $table) {
            $table->foreignId('goods_receipt_line_id')->nullable()->after('expense_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('feed_purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('goods_receipt_line_id');
        });
        foreach (['supplier_payments', 'supplier_bill_lines', 'supplier_bills', 'store_movements', 'store_batches', 'goods_receipt_lines',
            'goods_receipts', 'purchase_order_lines', 'purchase_orders', 'store_items', 'suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
