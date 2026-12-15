<?php
namespace App\Http\Controllers\Crm;
use App\Models\User;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class SupplierOrdersController {
 private function owner(Request $r,Access $a):int {abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);return $r->user()->id;}
 private function orders(int $u){return DB::table('crm_shop_supplier_orders')->where('user_id',$u);}
 private function needs(int $u){return DB::table('crm_shop_needs')->where('user_id',$u);}
 public function index(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['q'=>'nullable|string|max:160']);$q=$this->orders($u);
  if(!empty($d['q'])){$term='%'.$d['q'].'%';$q->where(fn($q)=>$q->whereRaw('LOWER(supplier_name) LIKE LOWER(?)',[$term])->orWhereRaw('LOWER(external_number) LIKE LOWER(?)',[$term]));}
  $orders=$q->orderByDesc('id')->paginate(30)->withQueryString();
  $items=$this->needs($u)->whereIn('supplier_order_id',$orders->pluck('id'))->get()->groupBy('supplier_order_id');
  $available=$this->needs($u)->whereNull('supplier_order_id')->whereIn('status',['needed','ordered'])->orderByDesc('id')->get();
  $suppliers=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->orderBy('name')->get();
  $points=DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->orderBy('name')->get();
  $catalog=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereNull('archived_at')->orderBy('name')->get(['id','name','unit']);
  $history=DB::table('crm_shop_purchases')->where('user_id',$u)->whereIn('supplier_order_id',$orders->pluck('id'))->orderByDesc('id')->get()->groupBy('supplier_order_id');
  $payments=DB::table('crm_cash_entries')->where('user_id',$u)->whereIn('supplier_order_id',$orders->pluck('id'))->orderByDesc('id')->get()->groupBy('supplier_order_id');
  $today=now($a->settings($r->user())['timezone'])->toDateString();
  return response()->view('crm-shop-supplier-orders',compact('payments','today','orders','items','available','suppliers','points','catalog','history'))->header('Cache-Control','private, no-store');
 }
 public function store(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['request_key'=>'required|uuid','supplier_id'=>'nullable|integer','supplier_name'=>'nullable|string|max:240','external_number'=>'nullable|string|max:160','ordered_date'=>'required|date_format:Y-m-d','expected_date'=>'nullable|date_format:Y-m-d','delivery_cost'=>'nullable|numeric|decimal:0,2|min:0|max:9999999','notes'=>'nullable|string|max:4000','items'=>'required|array|min:1|max:200','items.*'=>'required|integer|distinct']);
  return DB::transaction(function()use($u,$d){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   if($this->orders($u)->where('request_key',$d['request_key'])->exists())return redirect('/crm/shop/supplier-orders');
   $supplierId=$d['supplier_id']??null;$name=trim($d['supplier_name']??'');
   if($supplierId){$supplier=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->where('id',$supplierId)->first();if(!$supplier)throw ValidationException::withMessages(['supplier_id'=>'Поставщик недоступен.']);$name=$supplier->name;}
   if($name==='')throw ValidationException::withMessages(['supplier_name'=>'Укажите поставщика.']);
   $items=$this->needs($u)->whereIn('id',$d['items'])->whereNull('supplier_order_id')->whereIn('status',['needed','ordered'])->lockForUpdate()->get();
   if($items->count()!==count($d['items']))throw ValidationException::withMessages(['items'=>'Некоторые позиции недоступны или уже включены в заказ.']);
   if($items->pluck('currency')->unique()->count()!==1)throw ValidationException::withMessages(['items'=>'Выберите позиции в одной валюте.']);
   foreach($items as $item){if(($item->supplier_id && $supplierId && (int)$item->supplier_id!==(int)$supplierId)||($item->supplier_name && mb_strtolower(trim($item->supplier_name))!==mb_strtolower($name)))throw ValidationException::withMessages(['items'=>'Выбраны позиции другого поставщика.']);}
   $id=DB::table('crm_shop_supplier_orders')->insertGetId(['user_id'=>$u,'request_key'=>$d['request_key'],'supplier_id'=>$supplierId,'supplier_name'=>$name,'external_number'=>$d['external_number']??null,'currency'=>$items->first()->currency,'ordered_date'=>$d['ordered_date'],'expected_date'=>$d['expected_date']??null,'delivery_cost'=>$d['delivery_cost']??0,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
   foreach($items as $item){$this->needs($u)->where('id',$item->id)->update(['supplier_order_id'=>$id,'supplier_id'=>$supplierId??$item->supplier_id,'supplier_name'=>$name,'status'=>'ordered','ordered_at'=>$item->ordered_at??$d['ordered_date'].' 00:00:00','expected_date'=>$item->expected_date??($d['expected_date']??null),'version'=>$item->version+1,'updated_at'=>now()]);}
   return redirect('/crm/shop/supplier-orders');
  });
 }
 public function payment(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['request_key'=>'required|uuid','kind'=>'required|in:expense,income','amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99','entry_date'=>'required|date_format:Y-m-d|before_or_equal:'.now($a->settings($r->user())['timezone'])->toDateString()]);
  return DB::transaction(function()use($u,$id,$d){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   $order=$this->orders($u)->where('id',$id)->first();abort_unless($order,404);
   $q=DB::table('crm_cash_entries')->where('user_id',$u);
   $existing=(clone $q)->where('request_key',$d['request_key'])->first();
   if($existing){abort_unless((int)$existing->supplier_order_id===$id && $existing->kind===$d['kind'] && (int)round($existing->amount*100)===(int)round($d['amount']*100) && $existing->entry_date===$d['entry_date'],409);return redirect('/crm/shop/supplier-orders#order-'.$id);}
   $entries=(clone $q)->where('supplier_order_id',$id)->where('status','actual');
   $net=(int)round(((clone $entries)->where('kind','expense')->sum('amount')-(clone $entries)->where('kind','income')->sum('amount'))*100);
   if($d['kind']==='income' && (int)round($d['amount']*100)>$net)throw ValidationException::withMessages(['amount'=>'Возврат превышает сумму перечисленных средств.']);
   $cashId=DB::table('crm_cash_entries')->insertGetId($d+['user_id'=>$u,'supplier_order_id'=>$id,'title'=>($d['kind']==='expense'?'Оплата поставщику':'Возврат от поставщика').' · заказ #'.$id,'currency'=>$order->currency,'status'=>'actual','expense_category'=>$d['kind']==='expense'?'stock':null,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'supplier_order.payment','details'=>json_encode(['supplier_order_id'=>$id,'cash_entry_id'=>$cashId]),'created_at'=>now()]);
   return redirect('/crm/shop/supplier-orders#order-'.$id);
  });
 }
 public function receive(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['request_key'=>'required|uuid','point_id'=>'required|integer','lines'=>'required|array|max:200','lines.*.quantity'=>'nullable|numeric|decimal:0,3|min:0|max:999999','lines.*.catalog_id'=>'nullable|integer','lines.*.price'=>'nullable|numeric|decimal:0,2|min:0|max:9999999','lines.*.retail_price'=>'nullable|numeric|decimal:0,2|min:0|max:9999999','lines.*.version'=>'required|integer','lines.*.cancel'=>'nullable|boolean']);
  return DB::transaction(function()use($u,$id,$d,$a,$r){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   $order=$this->orders($u)->where('id',$id)->first();abort_unless($order,404);
   $hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
   $old=DB::table('crm_audit_events')->where('user_id',$u)->where('event','supplier_order.receipt')->whereRaw("CAST(details AS jsonb)->>'request_key' = ?",[$d['request_key']])->first();
   if($old){$details=json_decode($old->details,true);abort_unless((int)$details['order_id']===$id && hash_equals($details['hash'],$hash),409);return redirect('/crm/shop/supplier-orders#order-'.$id);}
   if(DB::table('crm_shop_purchases')->where('supplier_order_id',$id)->where('supplier_receipt_key',$d['request_key'])->exists())return redirect('/crm/shop/supplier-orders#order-'.$id);
   abort_unless(DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->where('id',$d['point_id'])->exists(),422);
   abort_unless($order->currency===$a->settings($r->user())['currency'],422,'Валюта заказа отличается от валюты учёта.');
   $items=$this->needs($u)->where('supplier_order_id',$id)->get()->keyBy('id');$lines=[];$updates=[];$total=0;
   foreach($d['lines'] as $key=>$v){
    $n=$items->get($key);abort_unless($n,422);$qty=(int)round(($v['quantity']??0)*1000);$cancel=!empty($v['cancel']);if(!$qty&&!$cancel)continue;
    abort_unless((int)$n->version===(int)$v['version'],409);
    $remaining=(int)round($n->quantity*1000)-(int)round($n->received_quantity*1000)-(int)round($n->cancelled_quantity*1000);
    if($qty>$remaining||$remaining<=0||($qty&&$cancel))throw ValidationException::withMessages(['lines'=>'Недопустимое количество или одновременная отмена и приёмка.']);
    $catalogId=$n->catalog_id;
    if($qty){
     $catalogId=$v['catalog_id']??$catalogId;
     if($n->catalog_id && (int)$catalogId!==(int)$n->catalog_id)throw ValidationException::withMessages(['lines'=>'Нельзя изменить связанный товар.']);
     if($catalogId){$c=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereNull('archived_at')->where('id',$catalogId)->first();abort_unless($c && $c->currency===$order->currency,422);}
     else {if(!isset($v['retail_price']))throw ValidationException::withMessages(['lines'=>'Для нового товара укажите розничную цену.']);$catalogId=DB::table('crm_catalog_items')->insertGetId(['user_id'=>$u,'name'=>$n->name,'kind'=>'product','unit'=>'шт.','price'=>$v['retail_price'],'currency'=>$order->currency,'created_at'=>now(),'updated_at'=>now()]);$c=DB::table('crm_catalog_items')->where('id',$catalogId)->first();}
     $price=$v['price']??$n->price;if($price===null)throw ValidationException::withMessages(['lines'=>'Укажите закупочную цену.']);
     $cost=intdiv($qty*(int)round($price*100)+500,1000);$total+=$cost;
     $lines[]=['supplier_need_id'=>$n->id,'catalog_id'=>$catalogId,'name'=>$c->name,'unit'=>$c->unit,'quantity'=>$qty/1000,'price'=>$price,'discount'=>0,'total'=>$cost/100];
    }
    $updates[$n->id]=['catalog_id'=>$catalogId,'received_quantity'=>((int)round($n->received_quantity*1000)+$qty)/1000,'cancelled_quantity'=>((int)round($n->cancelled_quantity*1000)+($cancel?$remaining:0))/1000,'status'=>($cancel||$qty===$remaining)?($cancel && !(float)$n->received_quantity?'cancelled':'received'):'ordered','version'=>$n->version+1,'updated_at'=>now()];
   }
   if(!$updates)throw ValidationException::withMessages(['lines'=>'Выберите количество или отмену остатка.']);
   if($lines){
    $supplier=$order->supplier_id?DB::table('crm_shop_suppliers')->where('user_id',$u)->where('id',$order->supplier_id)->first():DB::table('crm_shop_suppliers')->where('user_id',$u)->where('name',$order->supplier_name)->first();
    if(!$supplier){if(mb_strlen($order->supplier_name)>160)throw ValidationException::withMessages(['lines'=>'Название поставщика превышает 160 символов.']);$sid=DB::table('crm_shop_suppliers')->insertGetId(['user_id'=>$u,'name'=>$order->supplier_name,'created_at'=>now(),'updated_at'=>now()]);}else $sid=$supplier->id;
    $seq=(int)DB::table('crm_shop_purchases')->where('user_id',$u)->max('sequence')+1;$prefix=DB::table('crm_shop_settings')->where('user_id',$u)->value('purchase_prefix')??'PUR';
    $pid=DB::table('crm_shop_purchases')->insertGetId(['user_id'=>$u,'supplier_id'=>$sid,'point_id'=>$d['point_id'],'sequence'=>$seq,'number'=>$prefix.'-'.str_pad((string)$seq,6,'0',STR_PAD_LEFT),'currency'=>$order->currency,'status'=>'received','extra'=>0,'total'=>$total/100,'supplier_order_id'=>$id,'supplier_receipt_key'=>$d['request_key'],'created_at'=>now(),'updated_at'=>now()]);
    $rid=DB::table('crm_shop_receipts')->insertGetId(['purchase_id'=>$pid,'actor_id'=>$u,'request_key'=>$d['request_key'],'created_at'=>now(),'updated_at'=>now()]);
    foreach($lines as $line){$lid=DB::table('crm_shop_purchase_items')->insertGetId($line+['purchase_id'=>$pid]);DB::table('crm_shop_receipt_items')->insert(['receipt_id'=>$rid,'purchase_item_id'=>$lid,'catalog_id'=>$line['catalog_id'],'quantity'=>$line['quantity'],'cost'=>$line['total']]);}
    $this->orders($u)->where('id',$id)->update(['supplier_id'=>$sid,'updated_at'=>now()]);
    $this->needs($u)->where('supplier_order_id',$id)->update(['supplier_id'=>$sid]);
   }
   foreach($updates as $key=>$values)$this->needs($u)->where('id',$key)->update($values);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'supplier_order.receipt','details'=>json_encode(['order_id'=>$id,'request_key'=>$d['request_key'],'hash'=>$hash]),'created_at'=>now()]);
   return redirect('/crm/shop/supplier-orders#order-'.$id);
  });
 }
}
