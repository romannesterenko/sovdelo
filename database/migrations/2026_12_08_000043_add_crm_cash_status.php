<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::table('crm_cash_entries',function(Blueprint $t){$t->string('status',12)->default('actual');});
  DB::statement("UPDATE crm_cash_entries SET status='planned' WHERE entry_date > CURRENT_DATE");
 }
 public function down():void {throw new \RuntimeException('Cash status rollback requires manual reconciliation.');}
};
