<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_shop_sales',function(Blueprint $t){$t->date('sale_date')->nullable();});
  DB::table('crm_shop_sales')->whereNull('sale_date')->update(['sale_date'=>DB::raw('DATE(created_at)')]);
  Schema::table('crm_shop_sales',function(Blueprint $t){$t->index(['user_id','sale_date']);});
 }
 public function down():void {
  Schema::table('crm_shop_sales',function(Blueprint $t){$t->dropIndex(['user_id','sale_date']);$t->dropColumn('sale_date');});
 }
};
