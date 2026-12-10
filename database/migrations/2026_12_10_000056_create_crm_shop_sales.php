<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_shop_sales',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('point_id');$t->string('point_name',120);$t->unsignedBigInteger('sequence');$t->string('number',40);$t->uuid('request_key');$t->string('request_hash',64);$t->string('currency',3);$t->string('payment',12);$t->decimal('total',16,2);$t->decimal('received',16,2)->nullable();$t->timestamps();$t->unique(['user_id','request_key']);$t->unique(['user_id','sequence']);});
  Schema::create('crm_shop_sale_items',function(Blueprint $t){$t->id();$t->foreignId('sale_id')->constrained('crm_shop_sales')->cascadeOnDelete();$t->unsignedBigInteger('catalog_id')->nullable();$t->string('name',240);$t->string('sku',80)->nullable();$t->string('unit',40);$t->decimal('quantity',12,3);$t->decimal('price',12,2);$t->decimal('total',16,2);});
 }
 public function down():void {Schema::dropIfExists('crm_shop_sale_items');Schema::dropIfExists('crm_shop_sales');}
};
