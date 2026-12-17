<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_shop_sales',function(Blueprint $t){$t->date('cash_refund_date')->nullable();$t->boolean('cash_void_confirmed')->default(false);});
 }
 public function down():void {
  throw new RuntimeException('Confirmed cash refund history must be preserved.');
 }
};
