<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_catalog_items',function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('name',240); $t->string('kind',20); $t->string('sku',80)->nullable();
   $t->string('category',120)->nullable(); $t->string('unit',40); $t->decimal('price',14,2);
   $t->string('currency',3); $t->text('description')->nullable(); $t->unsignedInteger('version')->default(1);
   $t->timestamp('archived_at')->nullable(); $t->timestamps(); $t->index(['user_id','archived_at','id']);
  });
 }
 public function down(): void {Schema::dropIfExists('crm_catalog_items');}
};
