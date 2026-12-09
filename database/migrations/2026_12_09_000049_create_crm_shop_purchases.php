<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('crm_shop_purchases',function(Blueprint $t){
 $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('supplier_id')->constrained('crm_shop_suppliers')->restrictOnDelete(); $t->foreignId('point_id')->constrained('crm_shop_directories')->restrictOnDelete();
 $t->unsignedBigInteger('sequence'); $t->string('number',40); $t->string('invoice_number',100)->nullable(); $t->date('invoice_date')->nullable(); $t->string('currency',3); $t->string('status',20)->default('draft'); $t->decimal('extra',14,2); $t->decimal('total',18,2); $t->unsignedInteger('version')->default(1); $t->timestamps(); $t->unique(['user_id','sequence']); $t->unique(['user_id','supplier_id','invoice_number','invoice_date']);
 });
 Schema::create('crm_shop_purchase_items',function(Blueprint $t){$t->id(); $t->foreignId('purchase_id')->constrained('crm_shop_purchases')->cascadeOnDelete(); $t->foreignId('catalog_id')->nullable()->constrained('crm_catalog_items')->restrictOnDelete(); $t->string('supplier_sku',100)->nullable(); $t->string('name',240); $t->string('unit',40); $t->decimal('packages',12,3)->nullable(); $t->decimal('quantity',12,3); $t->decimal('price',12,2); $t->decimal('discount',14,2); $t->decimal('total',18,2); });
 }
 public function down():void {Schema::dropIfExists('crm_shop_purchase_items');Schema::dropIfExists('crm_shop_purchases');}
};
