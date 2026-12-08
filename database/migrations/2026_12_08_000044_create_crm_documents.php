<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_documents',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('client_id')->nullable()->constrained('crm_clients')->nullOnDelete();
   $t->foreignId('deal_id')->nullable()->constrained('crm_deals')->nullOnDelete();
   $t->string('title',240);$t->string('kind',20);$t->string('number',80)->nullable();
   $t->date('document_date');$t->string('status',20)->default('draft');$t->text('notes')->nullable();
   $t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['user_id','document_date']);
  });
 }
 public function down(): void {Schema::dropIfExists('crm_documents');}
};
