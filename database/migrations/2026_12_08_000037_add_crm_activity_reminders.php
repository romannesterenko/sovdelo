<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_activities',function(Blueprint $t){$t->unsignedSmallInteger('reminder_minutes')->nullable();}); }
 public function down(): void { Schema::table('crm_activities',function(Blueprint $t){$t->dropColumn('reminder_minutes');}); }
};
