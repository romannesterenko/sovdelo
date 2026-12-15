<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_cash_entries',function(Blueprint $t){$t->foreignId('supplier_order_id')->nullable()->constrained('crm_shop_supplier_orders')->restrictOnDelete();});}
 public function down():void {throw new \RuntimeException('Supplier payments require manual reconciliation before rollback.');}
};
