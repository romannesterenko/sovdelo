<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_catalog_categories',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('parent_id')->nullable();$t->string('name',120);$t->decimal('markup',7,2)->nullable();$t->decimal('round_step',10,2)->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['user_id','parent_id']);});
  Schema::table('crm_catalog_items',fn(Blueprint $t)=>$t->unsignedBigInteger('category_id')->nullable()->index());
 }
 public function down():void {Schema::table('crm_catalog_items',fn(Blueprint $t)=>$t->dropColumn('category_id'));Schema::dropIfExists('crm_catalog_categories');}
};
