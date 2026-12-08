<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
  Schema::table('crm_stages',function(Blueprint $t){$t->string('color',7)->default('#65e6ad');$t->unsignedSmallInteger('probability')->default(0);});
  DB::table('crm_stages')->where('kind','won')->update(['probability'=>100]);
  DB::table('crm_stages')->where('kind','lost')->update(['color'=>'#e98181']);
 }
 public function down(): void {Schema::table('crm_stages',fn(Blueprint $t)=>$t->dropColumn(['color','probability']));}
};
