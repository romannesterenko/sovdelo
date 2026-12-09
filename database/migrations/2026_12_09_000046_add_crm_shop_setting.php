<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_settings',fn(Blueprint $t)=>$t->boolean('shop_enabled')->default(false)); }
 public function down(): void { Schema::table('crm_settings',fn(Blueprint $t)=>$t->dropColumn('shop_enabled')); }
};
