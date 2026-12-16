<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_shop_sales',fn(Blueprint $t)=>$t->foreignId('return_of_id')->nullable()->constrained('crm_shop_sales')->restrictOnDelete());
  Schema::table('crm_shop_sale_items',fn(Blueprint $t)=>$t->foreignId('return_of_item_id')->nullable()->constrained('crm_shop_sale_items')->restrictOnDelete());
 }
 public function down():void {throw new RuntimeException('Return history must be preserved.');}
};
