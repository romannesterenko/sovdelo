<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {public function up():void{Schema::create('manager_oauth_codes',function(Blueprint $t){$t->string('digest',64)->primary();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('auth_version');$t->string('challenge',43);$t->json('projects');$t->timestamp('expires_at');});}public function down():void{Schema::dropIfExists('manager_oauth_codes');}};
