<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_marketplace_order_items',fn(Blueprint $t)=>$t->text('image_url')->nullable()); }
 public function down(): void { Schema::table('crm_marketplace_order_items',fn(Blueprint $t)=>$t->dropColumn('image_url')); }
};
