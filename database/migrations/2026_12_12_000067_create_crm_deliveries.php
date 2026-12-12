<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_settings',function(Blueprint $t){$t->boolean('delivery_enabled')->default(false);});
  Schema::create('crm_deliveries',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('client_id')->constrained('crm_clients')->restrictOnDelete();$t->foreignId('cash_entry_id')->unique()->constrained('crm_cash_entries')->cascadeOnDelete();$t->timestamps();$t->index(['user_id','created_at']);});
 }
 public function down():void {throw new \RuntimeException('Delivery rollback requires financial reconciliation.');}
};
