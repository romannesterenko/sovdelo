<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_invoices',fn(Blueprint $t)=>$t->timestamp('cancelled_at')->nullable());}
 public function down():void {throw new \RuntimeException('Rollback requires reconciliation of cancelled invoices.');}
};
