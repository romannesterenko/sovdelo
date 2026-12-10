<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('crm_catalog_items', function(Blueprint $table){$table->string('barcode',64)->nullable();$table->unique(['user_id','barcode'],'crm_catalog_owner_barcode_unique');}); }
 public function down(): void { Schema::table('crm_catalog_items', function(Blueprint $table){$table->dropUnique('crm_catalog_owner_barcode_unique');$table->dropColumn('barcode');}); }
};
