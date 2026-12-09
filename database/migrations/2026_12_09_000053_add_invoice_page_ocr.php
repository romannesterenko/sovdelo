<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('crm_shop_invoice_pages',function(Blueprint $t){$t->string('ocr_status',24)->default('pending');$t->uuid('ocr_token')->nullable();$t->text('ocr_result')->nullable();});}
 public function down():void {throw new RuntimeException('OCR page results must be preserved');}
};
