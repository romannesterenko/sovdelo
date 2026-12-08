<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::create('crm_activities',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('title',240);$t->string('kind',20);$t->date('scheduled_date');$t->time('scheduled_time')->nullable();$t->text('notes')->nullable();$t->foreignId('client_id')->nullable()->constrained('crm_clients')->nullOnDelete();$t->foreignId('deal_id')->nullable()->constrained('crm_deals')->nullOnDelete();$t->timestamp('completed_at')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['user_id','scheduled_date']);}); }
 public function down(): void {Schema::dropIfExists('crm_activities');}
};
