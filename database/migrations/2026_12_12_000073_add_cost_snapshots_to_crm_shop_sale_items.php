<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_shop_sale_items', function(Blueprint $table){$table->decimal('unit_cost_snapshot',24,6)->nullable();$table->decimal('cost_snapshot',24,2)->nullable();}); }
 public function down(): void { Schema::table('crm_shop_sale_items', function(Blueprint $table){$table->dropColumn(['unit_cost_snapshot','cost_snapshot']);}); }
};
