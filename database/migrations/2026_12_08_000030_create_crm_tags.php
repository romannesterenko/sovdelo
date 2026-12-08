<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_tags',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name',80);$t->string('name_key',80);$t->string('color',7);$t->unsignedInteger('version')->default(1);$t->timestamps();$t->unique(['user_id','name_key']);});
  Schema::create('crm_client_tags',function(Blueprint $t){$t->foreignId('client_id')->constrained('crm_clients')->cascadeOnDelete();$t->foreignId('tag_id')->constrained('crm_tags')->cascadeOnDelete();$t->primary(['client_id','tag_id']);});
 }
 public function down(): void {Schema::dropIfExists('crm_client_tags');Schema::dropIfExists('crm_tags');}
};
