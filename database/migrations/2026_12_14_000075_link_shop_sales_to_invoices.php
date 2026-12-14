<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_invoices',fn(Blueprint $t)=>$t->foreignId('client_id')->nullable()->constrained('crm_clients')->restrictOnDelete());
  Schema::table('crm_shop_sales',fn(Blueprint $t)=>$t->foreignId('invoice_id')->nullable()->unique()->constrained('crm_invoices')->restrictOnDelete());
  Schema::table('crm_invoice_payments',fn(Blueprint $t)=>$t->string('method',12)->nullable());
 }
 public function down():void {throw new \RuntimeException('Rollback requires explicit migration of sale debts.');}
};
