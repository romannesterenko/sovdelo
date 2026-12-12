<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_shop_receipts', function(Blueprint $t){
   $t->id(); $t->foreignId('purchase_id')->constrained('crm_shop_purchases')->restrictOnDelete();
   $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
   $t->uuid('request_key'); $t->timestamps(); $t->unique(['purchase_id','request_key']);
  });
  Schema::create('crm_shop_receipt_items', function(Blueprint $t){
   $t->id(); $t->foreignId('receipt_id')->constrained('crm_shop_receipts')->restrictOnDelete();
   $t->foreignId('purchase_item_id')->constrained('crm_shop_purchase_items')->restrictOnDelete();
   $t->foreignId('catalog_id')->constrained('crm_catalog_items')->restrictOnDelete();
   $t->decimal('quantity',12,3); $t->decimal('cost',18,2); $t->unique(['receipt_id','purchase_item_id']);
  });
 }
 public function down(): void { Schema::dropIfExists('crm_shop_receipt_items'); Schema::dropIfExists('crm_shop_receipts'); }
};
