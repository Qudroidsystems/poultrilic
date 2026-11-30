<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer orders for farm produce (wholesale and retail): price list, orders filled from produce lots
 * (reserved on confirm, picked when packed, sold on dispatch), delivery with returns, invoices and payments,
 * and standing orders that repeat on a schedule. Customers gain a type, credit limit and payment terms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('kind', 20)->default('retailer')->after('name');          // wholesaler | retailer | institution | individual
            $table->string('contact_person')->nullable()->after('kind');
            $table->decimal('credit_limit', 14, 2)->nullable()->after('notes');      // null = no limit; 0 = cash only
            $table->unsignedSmallInteger('payment_terms_days')->default(0)->after('credit_limit');
            $table->boolean('active')->default(true)->after('payment_terms_days');
        });

        Schema::create('produce_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('produce_product_id')->constrained()->cascadeOnDelete();
            $table->string('customer_kind', 20)->nullable();   // null = every kind of customer
            $table->string('grade', 30)->nullable();           // null = every grade
            $table->decimal('unit_price', 12, 2);
            $table->date('effective_from')->nullable();
            $table->timestamps();
            $table->index(['produce_product_id', 'customer_kind', 'grade']);
        });

        Schema::create('standing_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('every_days')->default(7);
            $table->date('next_on');                              // next delivery date
            $table->unsignedSmallInteger('lead_days')->default(2); // create the order this many days before
            $table->string('delivery_method', 20)->default('delivery');
            $table->string('delivery_address')->nullable();
            $table->json('lines');                                // [{product_id, grade, quantity, unit_price|null}]
            $table->boolean('active')->default(true);
            $table->date('ends_on')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farm_id')->default(1)->index();
            $table->string('order_number', 30)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->string('customer_kind', 20)->nullable();      // the customer's type when the order was taken
            $table->string('status', 20)->default('draft');       // draft | confirmed | packed | dispatched | delivered | cancelled
            $table->date('ordered_on');
            $table->date('wanted_on')->nullable();                // delivery or pick-up date asked for
            $table->string('delivery_method', 20)->default('delivery'); // delivery | pickup
            $table->string('delivery_address')->nullable();
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('customer_ref', 60)->nullable();       // the buyer's own PO number
            $table->foreignId('standing_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_number', 30)->nullable()->unique();
            $table->date('invoiced_on')->nullable();
            $table->date('payment_due_on')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->date('dispatched_on')->nullable();
            $table->string('driver')->nullable();
            $table->string('vehicle', 40)->nullable();
            $table->date('delivered_on')->nullable();
            $table->string('received_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('credit_override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'wanted_on']);
            $table->index('invoiced_on');
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('produce_product_id')->constrained();
            $table->string('grade', 30)->nullable();
            $table->decimal('quantity', 12, 3);                    // ordered
            $table->decimal('unit_price', 12, 2);
            $table->decimal('packed_quantity', 12, 3)->nullable();
            $table->decimal('accepted_quantity', 12, 3)->nullable(); // received by the buyer
            $table->decimal('line_total', 14, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('produce_lot_id')->constrained();
            $table->decimal('quantity', 12, 3);
            $table->decimal('returned', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('method', 30)->default('cash');
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'paid_on']);
        });

        Schema::table('produce_movements', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('produce_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('order_allocations');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('standing_orders');
        Schema::dropIfExists('produce_prices');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['kind', 'contact_person', 'credit_limit', 'payment_terms_days', 'active']);
        });
    }
};
