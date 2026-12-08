<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_document_templates',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('title',240);$t->string('kind',20);$t->text('body');
   $t->unsignedInteger('version')->default(1);$t->boolean('archived')->default(false);$t->timestamps();$t->index(['user_id','archived']);
  });
  Schema::table('crm_documents',function(Blueprint $t){$t->text('body')->nullable();});
 }
 public function down(): void {throw new RuntimeException('Document content must be preserved.');}
};
