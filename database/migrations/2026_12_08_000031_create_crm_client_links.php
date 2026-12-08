<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {foreach(['tasks','projects'] as $target) Schema::create('crm_client_'.$target,function(Blueprint $t)use($target){$t->foreignId('client_id')->constrained('crm_clients')->cascadeOnDelete();$t->foreignId('target_id')->constrained($target)->cascadeOnDelete();$t->primary(['client_id','target_id']);});}
 public function down():void {Schema::dropIfExists('crm_client_tasks');Schema::dropIfExists('crm_client_projects');}
};
