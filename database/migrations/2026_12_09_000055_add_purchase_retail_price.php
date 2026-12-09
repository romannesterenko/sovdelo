<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_shop_purchase_items',fn(Blueprint $t)=>$t->decimal('retail_price',12,2)->nullable());}
 public function down():void {Schema::table('crm_shop_purchase_items',fn(Blueprint $t)=>$t->dropColumn('retail_price'));}
};
