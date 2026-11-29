<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
 Schema::table('manager_oauth_codes',fn(Blueprint $t)=>$t->boolean('project_write')->default(false));
 Schema::create('manager_project_changes',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('token_id');$t->unsignedBigInteger('project_id');$t->uuid('request_key');$t->string('fingerprint',64);$t->string('reason',500);$t->json('before');$t->json('result');$t->timestamp('created_at');$t->unique(['token_id','request_key']);});
 }
 public function down():void {Schema::dropIfExists('manager_project_changes');Schema::table('manager_oauth_codes',fn(Blueprint $t)=>$t->dropColumn('project_write'));}
};
