<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('crm_cash_entries',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('title',240);$t->string('kind',10);$t->decimal('amount',16,2);$t->string('currency',3);$t->date('entry_date');$t->uuid('request_key');$t->unique(['user_id','request_key']);$t->index(['user_id','entry_date']);$t->timestamps();});}
 public function down():void {Schema::dropIfExists('crm_cash_entries');}
};
