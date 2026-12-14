<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_shop_supplier_orders',function(Blueprint $t){
   $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->uuid('request_key');$t->unique(['user_id','request_key']);
   $t->foreignId('supplier_id')->nullable()->constrained('crm_shop_suppliers')->nullOnDelete();$t->string('supplier_name',240);$t->string('external_number',160)->nullable();$t->string('currency',8);$t->decimal('delivery_cost',12,2)->default(0);$t->date('ordered_date');$t->date('expected_date')->nullable();$t->text('notes')->nullable();$t->timestamps();$t->index(['user_id','supplier_name']);
  });
  Schema::table('crm_shop_needs',fn(Blueprint $t)=>$t->foreignId('supplier_order_id')->nullable()->constrained('crm_shop_supplier_orders')->nullOnDelete());
 }
 public function down():void {Schema::table('crm_shop_needs',fn(Blueprint $t)=>$t->dropConstrainedForeignId('supplier_order_id'));Schema::dropIfExists('crm_shop_supplier_orders');}
};
