<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_deals',function(Blueprint $t){$t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();$t->string('responsible_name',160)->nullable();});}
 public function down():void {Schema::table('crm_deals',function(Blueprint $t){$t->dropConstrainedForeignId('project_id');$t->dropColumn('responsible_name');});}
};
