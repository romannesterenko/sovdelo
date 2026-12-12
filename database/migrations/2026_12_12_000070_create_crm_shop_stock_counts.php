<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_shop_stock_counts',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('point_id');$t->foreignId('catalog_id')->constrained('crm_catalog_items')->restrictOnDelete();
   $t->decimal('quantity',18,3);$t->decimal('balance_before',18,3);$t->decimal('delta',18,3);$t->uuid('request_key');$t->timestamp('created_at');$t->unique(['user_id','request_key']);$t->index(['user_id','point_id','catalog_id']);
  });
 }
 public function down():void {Schema::dropIfExists('crm_shop_stock_counts');}
};
