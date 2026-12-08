<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_invoices',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('deal_id')->nullable()->constrained('crm_deals')->nullOnDelete();$t->string('title',240);$t->decimal('amount',16,2);$t->string('currency',3);$t->date('due_date')->nullable();$t->timestamps();$t->index(['user_id','id']);});
  Schema::create('crm_invoice_payments',function(Blueprint $t){$t->id();$t->foreignId('invoice_id')->constrained('crm_invoices')->cascadeOnDelete();$t->decimal('amount',16,2);$t->date('paid_date');$t->uuid('request_key');$t->unique(['invoice_id','request_key']);$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('crm_invoice_payments');Schema::dropIfExists('crm_invoices');}
};
