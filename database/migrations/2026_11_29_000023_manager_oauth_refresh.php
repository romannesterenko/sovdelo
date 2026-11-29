<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('manager_oauth_refresh',function(Blueprint $t){$t->string('digest',64)->primary();$t->foreignId('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();$t->timestamp('expires_at');$t->timestamp('used_at')->nullable();});}
 public function down():void {Schema::dropIfExists('manager_oauth_refresh');}
};
