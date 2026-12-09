<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  Schema::create('crm_shop_invoice_pages',function(Blueprint $t){$t->id();$t->foreignId('invoice_id')->constrained('crm_shop_invoices')->cascadeOnDelete();$t->unsignedInteger('position');$t->string('name');$t->string('mime',80);$t->unsignedBigInteger('size');$t->string('sha256',64);$t->string('path');$t->timestamps();$t->unique(['invoice_id','position']);$t->index('sha256');});
  DB::table('crm_shop_invoices')->orderBy('id')->chunkById(200,function($rows){foreach($rows as $r)DB::table('crm_shop_invoice_pages')->insert(['invoice_id'=>$r->id,'position'=>1,'name'=>$r->name,'mime'=>$r->mime,'size'=>$r->size,'sha256'=>$r->sha256,'path'=>$r->path,'created_at'=>$r->created_at,'updated_at'=>$r->updated_at]);});
 }
 public function down():void {if(DB::table('crm_shop_invoice_pages')->where('position','>',1)->exists())throw new RuntimeException('Cannot remove invoice pages while multi-file invoices exist');Schema::dropIfExists('crm_shop_invoice_pages');}
};
