<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_shop_directories', function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('kind',20); $t->string('name',120); $t->string('address',255)->nullable(); $t->string('contact',160)->nullable();
   $t->boolean('active')->default(true); $t->unsignedInteger('version')->default(1); $t->timestamps();
   $t->unique(['user_id','kind','name']);
  });
  Schema::create('crm_shop_settings',function(Blueprint $t){
   $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
   $t->string('sale_prefix',12)->default('SALE'); $t->string('order_prefix',12)->default('ORD'); $t->string('purchase_prefix',12)->default('PUR'); $t->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('crm_shop_settings'); Schema::dropIfExists('crm_shop_directories'); }
};
