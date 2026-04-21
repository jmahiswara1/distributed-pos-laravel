<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $syncColumns = function (Blueprint $table, bool $withBranch = true): void {
            if ($withBranch) {
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            }

            $table->string('origin_instance_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('synced_at')->nullable();
        };

        Schema::create('terminals', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('device_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $syncColumns($table, false);
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::create('categories', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $syncColumns($table);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('sku')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit')->default('pcs');
            $table->decimal('cost_price', 15, 2)->default(0);
            $table->decimal('base_price', 15, 2)->default(0);
            $table->string('status')->default('active');
            $table->boolean('track_stock')->default(true);
            $table->json('metadata')->nullable();
            $syncColumns($table);
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });

        Schema::create('barcodes', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('code')->unique();
            $table->boolean('is_primary')->default(false);
            $syncColumns($table);
            $table->timestamps();
        });

        Schema::create('prices', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('price_type')->default('selling');
            $table->decimal('amount', 15, 2);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $syncColumns($table);
            $table->timestamps();
            $table->index(['product_id', 'branch_id', 'price_type', 'is_active']);
        });

        Schema::create('stock_balances', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 15, 2)->default(0);
            $syncColumns($table, false);
            $table->timestamps();
            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('shifts', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('terminal_id')->nullable()->constrained('terminals')->nullOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('open')->index();
            $table->timestamp('opened_at');
            $table->decimal('opening_cash', 15, 2)->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->decimal('closing_cash_expected', 15, 2)->nullable();
            $table->decimal('closing_cash_actual', 15, 2)->nullable();
            $table->decimal('variance', 15, 2)->nullable();
            $table->text('notes')->nullable();
            $syncColumns($table, false);
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('terminal_id')->nullable()->constrained('terminals')->nullOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->string('receipt_number');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('payment_total', 15, 2)->default(0);
            $table->decimal('change_total', 15, 2)->default(0);
            $table->unsignedInteger('item_count')->default(0);
            $table->timestamp('sold_at')->index();
            $table->string('status')->default('completed')->index();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->foreignId('manager_override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('manager_override_note')->nullable();
            $table->string('source')->default('pos');
            $table->json('payload')->nullable();
            $syncColumns($table, false);
            $table->timestamps();
            $table->unique(['branch_id', 'receipt_number']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->json('product_snapshot');
            $table->decimal('quantity', 15, 2)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method')->index();
            $table->decimal('amount', 15, 2);
            $table->string('reference')->nullable();
            $table->timestamp('paid_at');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type')->index();
            $table->decimal('quantity', 15, 2);
            $table->string('note')->nullable();
            $table->timestamp('moved_at')->index();
            $table->json('payload')->nullable();
            $syncColumns($table, false);
            $table->timestamps();
        });

        Schema::create('cash_movements', function (Blueprint $table) use ($syncColumns) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type')->index();
            $table->decimal('amount', 15, 2);
            $table->string('note')->nullable();
            $table->timestamp('happened_at')->index();
            $syncColumns($table, false);
            $table->timestamps();
        });

        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('entity_type')->index();
            $table->string('entity_uuid')->index();
            $table->string('action')->default('upsert');
            $table->json('payload');
            $table->string('status')->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('sync_inbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('source_instance_id')->index();
            $table->string('entity_type')->index();
            $table->string('record_uuid');
            $table->string('payload_hash');
            $table->json('payload');
            $table->string('status')->default('processed')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['source_instance_id', 'entity_type', 'record_uuid']);
        });

        Schema::create('sync_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('direction')->index();
            $table->string('channel')->index();
            $table->string('cursor')->nullable();
            $table->timestamp('checkpointed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'direction', 'channel']);
        });

        Schema::create('sync_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('sync_outbox_id')->nullable()->constrained('sync_outbox')->nullOnDelete();
            $table->string('entity_type')->nullable()->index();
            $table->string('entity_uuid')->nullable()->index();
            $table->string('error_code')->nullable();
            $table->text('error_message');
            $table->json('payload')->nullable();
            $table->timestamp('failed_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_failures');
        Schema::dropIfExists('sync_checkpoints');
        Schema::dropIfExists('sync_inbox');
        Schema::dropIfExists('sync_outbox');
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('prices');
        Schema::dropIfExists('barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('terminals');
    }
};
