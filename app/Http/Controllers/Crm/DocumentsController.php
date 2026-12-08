<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
final class DocumentsController {
 private function owner(Request $r): int {abort_unless(app(Access::class)->enabled($r->user()),404);return $r->user()->id;}
 public function index(Request $r){
  $u=$this->owner($r);$r->validate(['q'=>'nullable|string|max:120','kind'=>'nullable|in:invoice,offer,contract,act,other','status'=>'nullable|in:draft,ready,archived','edit'=>'nullable|integer','template'=>'nullable|integer','source_deal'=>'nullable|integer','source_invoice'=>'nullable|integer']);
  $base=DB::table('crm_documents')->where('user_id',$u);$query=clone $base;
  if($r->filled('kind'))$query->where('kind',$r->query('kind'));
  if($r->filled('status'))$query->where('status',$r->query('status'));else $query->where('status','!=','archived');
  if($r->filled('q')){$q='%'.mb_strtolower($r->query('q')).'%';$query->where(fn($b)=>$b->whereRaw('LOWER(title) LIKE ?',[$q])->orWhereRaw('LOWER(number) LIKE ?',[$q]));}
  $edit=$r->filled('edit')?(clone $base)->where('id',$r->query('edit'))->first():null;if($r->filled('edit'))abort_unless($edit,404);
  $template=$r->filled('template')?DB::table('crm_document_templates')->where('user_id',$u)->where('archived',false)->where('id',$r->query('template'))->first():null;
  if($r->filled('template'))abort_unless($template,404);
  $generated=null;
  if($r->filled('source_deal') || $r->filled('source_invoice')) {
   abort_if($edit || $template || ($r->filled('source_deal') && $r->filled('source_invoice')),422);
   $invoice=$r->filled('source_invoice')?DB::table('crm_invoices')->where('user_id',$u)->where('id',$r->query('source_invoice'))->first():null;
   if($r->filled('source_invoice'))abort_unless($invoice,404);
   $dealId=$invoice?$invoice->deal_id:$r->query('source_deal');
   $deal=$dealId?DB::table('crm_deals')->where('user_id',$u)->where('id',$dealId)->first():null;
   if($dealId)abort_unless($deal,404);
   $client=($deal && $deal->client_id)?DB::table('crm_clients')->where('user_id',$u)->where('id',$deal->client_id)->first():null;
   $title=$invoice?'Счёт №'.$invoice->id:'Коммерческое предложение: '.$deal->title;
   $lines=[$title,'Организация: '.app(Access::class)->settings($r->user())['company_name'],'Клиент: '.($client->name??'Не указан')];
   if($client)foreach(['inn'=>'ИНН','ogrn'=>'ОГРН','address'=>'Адрес'] as $key=>$label)if(!empty($client->$key))$lines[]=$label.': '.$client->$key;
   if($deal)$lines[]='Сделка: '.$deal->title;
   if(!$invoice && $deal)foreach(DB::table('crm_deal_items')->where('deal_id',$deal->id)->orderBy('id')->get() as $item)$lines[]=$item->name.' — '.$item->quantity.' '.$item->unit.' × '.$item->price.'; скидка '.$item->discount.'%; итог '.$item->total.' '.$deal->currency;
   $lines[]='Итого: '.($invoice?$invoice->amount.' '.$invoice->currency:$deal->amount.' '.$deal->currency);
   if($invoice && $invoice->due_date)$lines[]='Оплатить до: '.$invoice->due_date;
   $generated=(object)['title'=>mb_substr($title,0,240),'kind'=>$invoice?'invoice':'offer','number'=>$invoice?(string)$invoice->id:'','client_id'=>$client->id??null,'deal_id'=>$deal->id??null,'body'=>implode("\n",$lines)];
  }
  return view('crm-documents',['generated'=>$generated,'invoices'=>DB::table('crm_invoices')->where('user_id',$u)->orderByDesc('id')->get(),'template'=>$template,'rows'=>$query->orderByDesc('document_date')->orderByDesc('id')->paginate(25)->withQueryString(),'edit'=>$edit,'clients'=>DB::table('crm_clients')->where('user_id',$u)->orderBy('name')->get(),'deals'=>DB::table('crm_deals')->where('user_id',$u)->orderBy('title')->get(),'today'=>now(app(Access::class)->settings($r->user())['timezone'])->toDateString()]);
 }
 public function save(Request $r,?int $id=null){
  $u=$this->owner($r);$d=$r->validate(['title'=>'required|string|max:240','kind'=>'required|in:invoice,offer,contract,act,other','number'=>'nullable|string|max:80','document_date'=>'required|date_format:Y-m-d','status'=>'required|in:draft,ready,archived','notes'=>'nullable|string|max:20000','body'=>'nullable|string|max:50000','client_id'=>['nullable','integer',Rule::exists('crm_clients','id')->where('user_id',$u)],'deal_id'=>['nullable','integer',Rule::exists('crm_deals','id')->where('user_id',$u)],'version'=>$id?'required|integer|min:1':'nullable']);
  DB::transaction(function()use($u,$id,$d){
   $v=$d['version']??null;unset($d['version']);
   if(!empty($d['deal_id'])){$deal=DB::table('crm_deals')->where('user_id',$u)->where('id',$d['deal_id'])->first();abort_unless($deal,404);if(!empty($d['client_id'])&&$deal->client_id&&(int)$d['client_id']!==(int)$deal->client_id)throw ValidationException::withMessages(['client_id'=>'Клиент не соответствует сделке.']);if(empty($d['client_id']))$d['client_id']=$deal->client_id;}
   if($id){$row=DB::table('crm_documents')->where('user_id',$u)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless((int)$row->version===(int)$v,409);DB::table('crm_documents')->where('user_id',$u)->where('id',$id)->update($d+['version'=>$row->version+1,'updated_at'=>now()]);}
   else $id=DB::table('crm_documents')->insertGetId($d+['user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'document.saved','details'=>json_encode(['document_id'=>$id]),'created_at'=>now()]);
  });return redirect('/crm/documents');
 }
}
