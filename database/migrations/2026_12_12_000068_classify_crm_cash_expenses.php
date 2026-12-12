<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_cash_entries',fn(Blueprint $t)=>$t->string('expense_category',32)->nullable());}
 public function down():void {Schema::table('crm_cash_entries',fn(Blueprint $t)=>$t->dropColumn('expense_category'));}
};
