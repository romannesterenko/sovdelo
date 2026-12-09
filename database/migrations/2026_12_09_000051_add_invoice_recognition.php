<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_shop_invoices',function(Blueprint $t){$t->text('recognition')->nullable();});}
 public function down():void {Schema::table('crm_shop_invoices',fn(Blueprint $t)=>$t->dropColumn('recognition'));}
};
