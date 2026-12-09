<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_shop_purchase_items',fn(Blueprint $t)=>$t->unsignedInteger('source_page')->nullable());
  Schema::table('crm_shop_purchases',fn(Blueprint $t)=>$t->decimal('original_total',18,2)->nullable());
 }
 public function down():void {
  Schema::table('crm_shop_purchase_items',fn(Blueprint $t)=>$t->dropColumn('source_page'));
  Schema::table('crm_shop_purchases',fn(Blueprint $t)=>$t->dropColumn('original_total'));
 }
};
