<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('crm_marketplace_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('crm_clients')->restrictOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained('crm_deals')->nullOnDelete();
            $t->string('number', 40);
            $t->string('currency', 3)->default('RUB');
            $t->decimal('agreed_total', 16, 2);
            $t->decimal('commission_rate', 7, 2)->default(10);
            $t->decimal('extra_cost', 16, 2)->default(0);
            $t->uuid('request_key');
            $t->string('request_hash', 64)->nullable();
            $t->text('notes')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['user_id', 'number']);
            $t->unique(['user_id', 'request_key']);
            $t->index(['user_id', 'client_id']);
        });
        Schema::create('crm_marketplace_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('crm_marketplace_orders')->cascadeOnDelete();
            $t->string('platform', 20);
            $t->string('article', 100);
            $t->string('name', 500);
            $t->string('variant', 240)->nullable();
            $t->text('product_url')->nullable();
            $t->text('image_path')->nullable();
            $t->string('barcode', 100)->nullable();
            $t->string('external_order_id', 150)->nullable();
            $t->string('external_item_id', 150)->nullable();
            $t->unsignedInteger('quantity');
            $t->decimal('regular_unit_price', 16, 2)->nullable();
            $t->decimal('actual_unit_price', 16, 2)->nullable();
            $t->unsignedInteger('arrived_quantity')->default(0);
            $t->unsignedInteger('received_quantity')->default(0);
            $t->unsignedInteger('issued_quantity')->default(0);
            $t->unsignedInteger('cancelled_quantity')->default(0);
            $t->string('status', 32)->default('in_transit');
            $t->string('storage_location', 120)->nullable();
            $t->date('expected_date')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index(['platform', 'article', 'status'], 'crm_mp_items_lookup');
            $t->index(['platform', 'external_order_id', 'external_item_id'], 'crm_mp_items_external');
        });
        Schema::create('crm_marketplace_order_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('crm_marketplace_orders')->cascadeOnDelete();
            $t->string('kind', 24);
            $t->decimal('amount', 16, 2);
            $t->string('method', 24);
            $t->timestamp('paid_at');
            $t->uuid('request_key');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'request_key'], 'crm_mp_payments_request_unique');
        });
        Schema::create('crm_marketplace_item_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('crm_marketplace_order_items')->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 32);
            $t->string('source', 24);
            $t->unsignedInteger('quantity');
            $t->uuid('request_key');
            $t->timestamp('occurred_at');
            $t->json('details')->nullable();
            $t->timestamps();
            $t->unique(['item_id', 'request_key'], 'crm_mp_events_request_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_marketplace_item_events');
        Schema::dropIfExists('crm_marketplace_order_payments');
        Schema::dropIfExists('crm_marketplace_order_items');
        Schema::dropIfExists('crm_marketplace_orders');
    }
};
