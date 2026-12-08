<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_pipelines',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name',120);$t->unsignedInteger('version')->default(1);$t->timestamps();$t->unique(['user_id','name']);});
  Schema::create('crm_stages',function(Blueprint $t){$t->id();$t->foreignId('pipeline_id')->constrained('crm_pipelines')->cascadeOnDelete();$t->string('name',120);$t->string('kind',10)->default('open');$t->unsignedInteger('position');$t->timestamps();$t->unique(['pipeline_id','position']);});
  Schema::create('crm_deals',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('stage_id')->constrained('crm_stages')->cascadeOnDelete();$t->foreignId('client_id')->nullable()->constrained('crm_clients')->nullOnDelete();$t->string('title',240);$t->decimal('amount',16,2)->default(0);$t->string('currency',3);$t->text('notes')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['user_id','stage_id']);});
 }
 public function down(): void {Schema::dropIfExists('crm_deals');Schema::dropIfExists('crm_stages');Schema::dropIfExists('crm_pipelines');}
};
