<?php
namespace App\Http\Controllers\Crm;
use App\Models\User;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class InvoicesController {
 private function owner(Request $r,Access $a):int {abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);return $r->user()->id;}
 private function rows(int $u){return DB::table('crm_shop_invoices')->where('user_id',$u);}
 public function index(Request $r,Access $a){$u=$this->owner($r,$a);$rows=$this->rows($u)->orderByDesc('id')->paginate(25);$pages=DB::table('crm_shop_invoice_pages')->whereIn('invoice_id',$rows->pluck('id'))->orderBy('position')->get()->groupBy('invoice_id');$suppliers=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->orderBy('name')->get();$purchases=DB::table('crm_shop_purchases')->where('user_id',$u)->orderByDesc('id')->limit(100)->get();return response()->view('crm-shop-invoices',compact('rows','suppliers','purchases','pages'))->header('Cache-Control','private, no-store');}
 public function upload(Request $r,Access $a){
  $u=$this->owner($r,$a);
  $d=$r->validate(['document'=>'required_without:documents|prohibits:documents|file|mimes:pdf,jpg,jpeg,png|max:10240','documents'=>'required_without:document|prohibits:document|array|min:1|max:10','documents.*'=>'required|file|mimes:jpg,jpeg,png|max:10240','supplier_id'=>'nullable|integer','purchase_id'=>'nullable|integer']);
  $files=array_values($r->file('documents')??[$r->file('document')]);$disk=Storage::disk('local');$written=[];$pages=[];$hashes=[];$size=0;
  foreach($files as $f){$mime=$f->getMimeType();abort_unless(in_array($mime,['application/pdf','image/jpeg','image/png'],true),422);$hash=hash_file('sha256',$f->getRealPath());if(in_array($hash,$hashes,true))throw ValidationException::withMessages(['documents'=>'Повторяющиеся страницы.']);$hashes[]=$hash;$size+=$f->getSize();$pages[]=['name'=>Str::limit(basename($f->getClientOriginalName()),240,''),'mime'=>$mime,'size'=>$f->getSize(),'sha256'=>$hash,'path'=>'crm-invoices/'.$u.'/'.Str::uuid()];}
  if($size>30*1024*1024)throw ValidationException::withMessages(['documents'=>'Общий размер не более 30 МБ.']);
  try{return DB::transaction(function()use($r,$u,$d,$files,$pages,$hashes,$disk,&$written){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$supplier=$d['supplier_id']??null;$purchase=$d['purchase_id']??null;
   if($purchase){$p=DB::table('crm_shop_purchases')->where('user_id',$u)->where('id',$purchase)->first();if(!$p||($supplier&&(int)$supplier!==(int)$p->supplier_id))throw ValidationException::withMessages(['purchase_id'=>'Закупка недоступна или поставщик не совпадает.']);$supplier=$p->supplier_id;}
   if($supplier&&!DB::table('crm_shop_suppliers')->where('user_id',$u)->where('id',$supplier)->exists())throw ValidationException::withMessages(['supplier_id'=>'Поставщик недоступен.']);
   if($this->rows($u)->whereIn('sha256',$hashes)->exists()||DB::table('crm_shop_invoice_pages')->join('crm_shop_invoices','crm_shop_invoices.id','=','crm_shop_invoice_pages.invoice_id')->where('crm_shop_invoices.user_id',$u)->whereIn('crm_shop_invoice_pages.sha256',$hashes)->exists())throw ValidationException::withMessages(['document'=>'Этот файл уже загружен.']);
   foreach($pages as $i=>$page){$written[]=$page['path'];$stream=fopen($files[$i]->getRealPath(),'rb');try{abort_unless($disk->put($page['path'],$stream,['visibility'=>'private']),500);}finally{fclose($stream);}}
   $id=DB::table('crm_shop_invoices')->insertGetId($pages[0]+['user_id'=>$u,'supplier_id'=>$supplier,'purchase_id'=>$purchase,'status'=>'uploaded','created_at'=>now(),'updated_at'=>now()]);
   foreach($pages as $i=>$page)DB::table('crm_shop_invoice_pages')->insert($page+['invoice_id'=>$id,'position'=>$i+1,'created_at'=>now(),'updated_at'=>now()]);
   return $r->expectsJson()?response()->json(['id'=>$id],201):redirect('/crm/shop/invoices');
  });}catch(\Throwable $e){foreach($written as $path)$disk->delete($path);throw $e;}
 }
 public function page(Request $r,Access $a,int $id,int $page){$u=$this->owner($r,$a);abort_unless($this->rows($u)->where('id',$id)->exists(),404);$row=DB::table('crm_shop_invoice_pages')->where('invoice_id',$id)->where('id',$page)->first();abort_unless($row,404);return $this->download($row,$id.'-'.$page);}
 public function file(Request $r,Access $a,int $id){$u=$this->owner($r,$a);$row=$this->rows($u)->where('id',$id)->first();abort_unless($row,404);return $this->download($row,(string)$id);}
 private function download($row,string $id){$disk=Storage::disk('local');abort_unless($disk->exists($row->path),404);$inline=$row->mime!=='application/pdf';return $disk->response($row->path,'invoice-'.$id.(['image/jpeg'=>'.jpg','image/png'=>'.png','application/pdf'=>'.pdf'][$row->mime]),['Content-Type'=>$row->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox"],$inline?'inline':'attachment');}
 public function progress(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);$row=$this->rows($u)->where('id',$id)->first();abort_unless($row,404);
  $pages=DB::table('crm_shop_invoice_pages')->where('invoice_id',$id)->orderBy('position')->get(['position','ocr_status']);
  return response()->json(['status'=>$row->status,'purchase_id'=>$row->purchase_id,'pages'=>$pages])->header('Cache-Control','private, no-store');
 }
 public function recognize(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $row=$this->rows($u)->where('id',$id)->first();abort_unless($row,404);
  if(!\App\Services\Crm\InvoiceQueue::allowed($u))throw ValidationException::withMessages(['document'=>'Распознавание недоступно.']);
  DB::transaction(function()use($u,$id){
   $row=$this->rows($u)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
   if($row->purchase_id||$row->mime==='application/pdf'||$row->status==='recognized')throw ValidationException::withMessages(['document'=>'Документ недоступен для распознавания.']);
   $pages=DB::table('crm_shop_invoice_pages')->where('invoice_id',$id)->whereIn('ocr_status',['pending','failed'])->get();
   foreach($pages as $page){$token=(string)Str::uuid();DB::table('crm_shop_invoice_pages')->where('id',$page->id)->update(['ocr_status'=>'queued','ocr_token'=>$token,'updated_at'=>now()]);
    \Illuminate\Support\Facades\Bus::dispatch((new \App\Jobs\RecognizeInvoicePage($u,$id,$page->id,$token))->onConnection('database-ocr')->onQueue('shop-ocr'));}
   if($pages->isNotEmpty())$this->rows($u)->where('id',$id)->update(['status'=>'processing','updated_at'=>now()]);
  });
  return $r->expectsJson()?response()->json(['id'=>$id],202):redirect('/crm/shop/invoices');
 }
}
