<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('crm_catalog_barcodes',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->foreignId('item_id')->constrained('crm_catalog_items')->cascadeOnDelete();$t->string('barcode',64);$t->unique(['user_id','barcode']);$t->index(['user_id','item_id']);});}
 public function down(): void {Schema::dropIfExists('crm_catalog_barcodes');}
};
