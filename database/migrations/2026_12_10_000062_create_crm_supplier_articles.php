<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_supplier_articles',function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('supplier_id')->constrained('crm_shop_suppliers')->cascadeOnDelete();
   $t->foreignId('catalog_id')->constrained('crm_catalog_items')->cascadeOnDelete();
   $t->string('supplier_sku',100); $t->timestamps();
   $t->unique(['user_id','supplier_id','supplier_sku'],'crm_supplier_article_unique');
  });
 }
 public function down():void {Schema::dropIfExists('crm_supplier_articles');}
};
