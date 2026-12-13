<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {foreach(['crm_shop_stock_counts','crm_shop_stock_moves'] as $name) Schema::table($name,function(Blueprint $t){$t->decimal('unit_cost_snapshot',24,6)->nullable();$t->decimal('cost_snapshot',24,2)->nullable();$t->string('cost_currency',8)->nullable();});}
 public function down():void {foreach(['crm_shop_stock_counts','crm_shop_stock_moves'] as $name) Schema::table($name,function(Blueprint $t){$t->dropColumn(['unit_cost_snapshot','cost_snapshot','cost_currency']);});}
};
