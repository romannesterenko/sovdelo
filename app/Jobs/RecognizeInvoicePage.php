<?php
namespace App\Jobs;
use App\Services\Crm\InvoiceQueue;
use App\Services\Crm\InvoiceRecognition;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
final class RecognizeInvoicePage implements ShouldQueue {
 use Queueable;
 public int $tries=2;
 public int $timeout=360;
 public int $backoff=30;
 public function __construct(public int $owner,public int $invoice,public int $page,public string $token){}
 private function pages(){return DB::table('crm_shop_invoice_pages')->where('invoice_id',$this->invoice)->where('id',$this->page)->where('ocr_token',$this->token);}
 public function handle(InvoiceRecognition $ocr):void {
  $row=DB::table('crm_shop_invoices')->where('id',$this->invoice)->where('user_id',$this->owner)->whereNull('purchase_id')->first();
  $page=$this->pages()->whereIn('ocr_status',['queued','running'])->first();if(!$row||!$page)return;
  if(!InvoiceQueue::allowed($this->owner)||!in_array($page->mime,['image/jpeg','image/png'],true)){$this->finish(null);return;}
  $this->pages()->update(['ocr_status'=>'running','updated_at'=>now()]);
  $data=$ocr->recognize(Storage::disk('local')->get($page->path),$page->mime);
  $this->finish($data);
 }
 public function failed(?\Throwable $e):void {$this->finish(null);}
 private function finish(?array $data):void {
  DB::transaction(function()use($data){
   $parent=DB::table('crm_shop_invoices')->where('id',$this->invoice)->where('user_id',$this->owner)->whereNull('purchase_id')->lockForUpdate()->first();if(!$parent)return;
   $changed=$this->pages()->whereIn('ocr_status',['queued','running'])->update(['ocr_status'=>$data===null?'failed':'recognized','ocr_result'=>$data===null?null:json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now()]);if(!$changed)return;
   $pages=DB::table('crm_shop_invoice_pages')->where('invoice_id',$this->invoice)->orderBy('position')->get();
   $values=['updated_at'=>now()];
   if($pages->contains(fn($p)=>in_array($p->ocr_status,['queued','running'],true)))$values['status']='processing';
   elseif($pages->contains(fn($p)=>$p->ocr_status!=='recognized'))$values['status']='ocr_failed';
   else {
    $items=[];$numbers=[];$dates=[];$totals=[];
    foreach($pages as $p){$d=json_decode($p->ocr_result,true,512,JSON_THROW_ON_ERROR);foreach($d['items'] as $item)$items[]=$item+['source_page'=>$p->position];foreach(['invoice_number'=>'numbers','invoice_date'=>'dates','document_total'=>'totals'] as $key=>$target)if(isset($d[$key])&&$d[$key]!=='')${$target}[]=$d[$key];}
    $unique=fn($v)=>count(array_unique($v))===1?reset($v):null;
    $values['status']='recognized';$values['recognition']=json_encode(['items'=>$items,'invoice_number'=>$unique($numbers),'invoice_date'=>$unique($dates),'document_total'=>$unique($totals)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   }
   DB::table('crm_shop_invoices')->where('id',$this->invoice)->update($values);
  });
 }
}
