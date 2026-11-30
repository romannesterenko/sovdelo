<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('crm_settings', function(Blueprint $t){
   $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
   $t->boolean('enabled')->default(true);
   $t->timestamps();
  });
  Schema::create('crm_audit_events', function(Blueprint $t){
   $t->id();
   $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
   $t->string('event',100);
   $t->json('details');
   $t->timestamp('created_at');
   $t->index(['user_id','id']);
  });
 }
 public function down(): void {
  Schema::dropIfExists('crm_audit_events');
  Schema::dropIfExists('crm_settings');
 }
};
