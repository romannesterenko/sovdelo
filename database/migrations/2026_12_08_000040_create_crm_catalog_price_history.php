<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_catalog_price_history',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('item_id')->constrained('crm_catalog_items')->cascadeOnDelete();
   $t->decimal('old_price',14,2)->nullable();$t->string('old_currency',3)->nullable();
   $t->decimal('new_price',14,2);$t->string('new_currency',3);$t->timestamp('created_at');
   $t->index(['user_id','item_id','id']);
  });
 }
 public function down():void {Schema::dropIfExists('crm_catalog_price_history');}
};
