<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::create('crm_shop_needs',function(Blueprint $t){
  $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->uuid('request_key');$t->unique(['user_id','request_key']);
  $t->foreignId('catalog_id')->nullable()->constrained('crm_catalog_items')->nullOnDelete();$t->foreignId('client_id')->nullable()->constrained('crm_clients')->nullOnDelete();$t->foreignId('supplier_id')->nullable()->constrained('crm_shop_suppliers')->nullOnDelete();
  $t->string('name',240);$t->string('client_name',240)->nullable();$t->string('supplier_name',240)->nullable();$t->decimal('quantity',12,3);$t->decimal('price',12,2)->nullable();$t->string('currency',8);$t->string('url',2048)->nullable();$t->text('notes')->nullable();$t->date('expected_date')->nullable();$t->timestamp('ordered_at')->nullable();$t->string('status',20)->default('needed');$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['user_id','status']);
 }); }
 public function down():void {Schema::dropIfExists('crm_shop_needs');}
};
