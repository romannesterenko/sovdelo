<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_contacts',function(Blueprint $t){$t->string('extra_phone',80)->nullable();$t->string('extra_email',254)->nullable();}); }
 public function down(): void { Schema::table('crm_contacts',function(Blueprint $t){$t->dropColumn(['extra_phone','extra_email']);}); }
};
