<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('crm_deal_items',function(Blueprint $t){$t->id();$t->foreignId('deal_id')->constrained('crm_deals')->cascadeOnDelete();$t->foreignId('catalog_item_id')->nullable()->constrained('crm_catalog_items')->nullOnDelete();$t->string('name',240);$t->string('unit',40);$t->decimal('price',14,2);$t->decimal('quantity',9,3);$t->decimal('discount',5,2);$t->decimal('total',16,2);$t->timestamps();}); }
 public function down(): void {Schema::dropIfExists('crm_deal_items');}
};
