<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('crm_shop_invoices',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('supplier_id')->nullable()->constrained('crm_shop_suppliers')->restrictOnDelete();$t->foreignId('purchase_id')->nullable()->constrained('crm_shop_purchases')->nullOnDelete();$t->string('name',255);$t->string('mime',80);$t->unsignedBigInteger('size');$t->string('sha256',64);$t->string('path');$t->string('status',24)->default('uploaded');$t->timestamps();$t->unique(['user_id','sha256']);});}
 public function down():void {Schema::dropIfExists('crm_shop_invoices');}
};
