<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_clients',function(Blueprint $t){
  foreach(['tax_id'=>32,'registration_id'=>32,'contact_name'=>160,'extra_phone'=>80,'address'=>500,'tags'=>500] as $field=>$length) $t->string($field,$length)->nullable();
 }); }
 public function down(): void { Schema::table('crm_clients',fn(Blueprint $t)=>$t->dropColumn(['tax_id','registration_id','contact_name','extra_phone','address','tags'])); }
};
