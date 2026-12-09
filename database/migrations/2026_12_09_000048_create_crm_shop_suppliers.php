<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('crm_shop_suppliers',function(Blueprint $t){
 $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('name',160);
 foreach(['contact','phone','email','website','address','requisites','payment_terms','delivery_terms'] as $field) $t->string($field,255)->nullable();
 $t->text('notes')->nullable(); $t->boolean('active')->default(true); $t->unsignedInteger('version')->default(1); $t->timestamps();
 $t->index(['user_id','active']); $t->unique(['user_id','name']);
 }); }
 public function down(): void { Schema::dropIfExists('crm_shop_suppliers'); }
};
