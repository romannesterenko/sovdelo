<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_settings',function(Blueprint $t){$t->string('company_name',160)->nullable();$t->string('currency',3)->default('RUB');$t->string('timezone',64)->nullable();}); }
 public function down(): void { Schema::table('crm_settings',fn(Blueprint $t)=>$t->dropColumn(['company_name','currency','timezone'])); }
};
