<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('crm_contacts',function(Blueprint $t){$t->id();$t->foreignId('client_id')->constrained('crm_clients')->cascadeOnDelete();$t->string('name',160);$t->string('position',160)->nullable();$t->string('phone',80)->nullable();$t->string('email',254)->nullable();$t->text('notes')->nullable();$t->boolean('is_primary')->default(false);$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['client_id','is_primary']);}); }
 public function down(): void { Schema::dropIfExists('crm_contacts'); }
};
