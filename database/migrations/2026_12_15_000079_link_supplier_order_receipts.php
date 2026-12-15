<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
 Schema::table('crm_shop_needs',function(Blueprint $t){$t->decimal('received_quantity',12,3)->default(0);$t->decimal('cancelled_quantity',12,3)->default(0);});
 Schema::table('crm_shop_purchases',function(Blueprint $t){$t->foreignId('supplier_order_id')->nullable()->constrained('crm_shop_supplier_orders')->restrictOnDelete();$t->uuid('supplier_receipt_key')->nullable();$t->unique(['supplier_order_id','supplier_receipt_key']);});
 Schema::table('crm_shop_purchase_items',fn(Blueprint $t)=>$t->foreignId('supplier_need_id')->nullable()->constrained('crm_shop_needs')->restrictOnDelete());
 }
 public function down():void {throw new \RuntimeException('Rollback requires explicit reconciliation of supplier receipts.');}
};
