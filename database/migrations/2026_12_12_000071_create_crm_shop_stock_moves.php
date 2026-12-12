<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('crm_shop_stock_moves',function(Blueprint $t){
  $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('catalog_id')->constrained('crm_catalog_items')->restrictOnDelete();
  $t->unsignedBigInteger('from_point_id');$t->unsignedBigInteger('to_point_id')->nullable();$t->string('kind',16);$t->decimal('quantity',18,3);$t->string('reason',500);$t->uuid('request_key');$t->timestamp('created_at');$t->unique(['user_id','request_key']);$t->index(['user_id','from_point_id','catalog_id']);$t->index(['user_id','to_point_id','catalog_id']);
 });}
 public function down():void {Schema::dropIfExists('crm_shop_stock_moves');}
};
