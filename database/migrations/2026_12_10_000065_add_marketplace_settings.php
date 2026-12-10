<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_settings',function(Blueprint $t){
  $t->boolean('marketplace_enabled')->default(false);
  $t->decimal('marketplace_commission',5,2)->default(10);
  $t->unsignedInteger('marketplace_round_step')->default(0);
 }); }
 public function down(): void { Schema::table('crm_settings',fn(Blueprint $t)=>$t->dropColumn(['marketplace_enabled','marketplace_commission','marketplace_round_step'])); }
};
