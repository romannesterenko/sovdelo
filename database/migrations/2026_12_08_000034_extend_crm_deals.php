<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_deals',fn(Blueprint $t)=>$t->date('close_date')->nullable());}
 public function down():void {Schema::table('crm_deals',fn(Blueprint $t)=>$t->dropColumn('close_date'));}
};
