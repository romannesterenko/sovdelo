<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_shop_sales',function(Blueprint $t){$t->timestamp('cancelled_at')->nullable();$t->string('cancel_reason',500)->nullable();});}
 public function down():void {Schema::table('crm_shop_sales',function(Blueprint $t){$t->dropColumn(['cancelled_at','cancel_reason']);});}
};
