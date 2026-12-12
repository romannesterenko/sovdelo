<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_shop_stock_valuations',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('point_id');$t->foreignId('catalog_id')->constrained('crm_catalog_items')->restrictOnDelete();
   $t->decimal('quantity',18,3);$t->decimal('unit_cost',18,4);$t->string('currency',8);$t->string('reason',500);$t->uuid('request_key');$t->timestamp('created_at',6);$t->unique(['user_id','request_key']);$t->index(['user_id','catalog_id','point_id']);
  });
 }
 public function down():void {Schema::dropIfExists('crm_shop_stock_valuations');}
};
