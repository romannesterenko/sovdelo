<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('crm_marketplace_tokens',function(Blueprint $t){
  $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
  $t->string('token_hash',64)->unique(); $t->unsignedInteger('auth_version'); $t->timestamp('expires_at'); $t->timestamps();
 }); }
 public function down(): void { Schema::dropIfExists('crm_marketplace_tokens'); }
};
