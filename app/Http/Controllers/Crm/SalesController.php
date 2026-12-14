<?php
namespace App\Http\Controllers\Crm;
use App\Models\User;
use App\Services\Crm\Access;
use App\Services\Crm\StockValuation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class SalesController {
 private function owner(Request $r,Access $a):int {abort_unless($a->enabled($r->user())&&$a->settings($r->user())['shop_enabled'],404);return $r->user()->id;}
 private function sales(int $u){return DB::table('crm_shop_sales')->where('user_id',$u);}
 public function index(Request $r,Access $a){
  $u=$this->owner($r,$a);$today=now($a->settings($r->user())['timezone'])->startOfDay();
  $d=$r->validate(['period'=>'nullable|in:today,yesterday,week,month,custom,all','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','q'=>'nullable|string|max:120','payment'=>'nullable|in:cash,card,transfer']);
  $period=$d['period']??'today';$from=$to=null;
  if($period==='today')$from=$to=$today->toDateString();
  if($period==='yesterday')$from=$to=$today->copy()->subDay()->toDateString();
  if($period==='week'){$from=$today->copy()->subDays(6)->toDateString();$to=$today->toDateString();}
  if($period==='month'){$from=$today->copy()->startOfMonth()->toDateString();$to=$today->toDateString();}
  if($period==='custom'){$from=$d['from']??null;$to=$d['to']??null;if(!$from||!$to||$from>$to)throw ValidationException::withMessages(['from'=>'Укажите корректный период.']);}
  $base=$this->sales($u);if($from)$base->where('sale_date','>=',$from);if($to)$base->where('sale_date','<=',$to);
  if(!empty($d['payment']))$base->where('payment',$d['payment']);
  if(!empty($d['q'])){$term='%'.mb_strtolower(trim($d['q'])).'%';$base->where(fn($q)=>$q->whereRaw('LOWER(number) LIKE ?',[$term])->orWhereExists(fn($sub)=>$sub->selectRaw('1')->from('crm_shop_sale_items')->whereColumn('sale_id','crm_shop_sales.id')->where(fn($x)=>$x->whereRaw('LOWER(name) LIKE ?',[$term])->orWhereRaw('LOWER(sku) LIKE ?',[$term]))));}
  $kindStats=DB::table('crm_shop_sale_items as i')->joinSub((clone $base)->whereNull('cancelled_at')->select('id','currency'),'s',fn($join)=>$join->on('s.id','=','i.sale_id'))->selectRaw('s.currency, i.kind, SUM(i.total) as revenue')->groupBy('s.currency','i.kind')->get()->groupBy('currency');
  $stats=(clone $base)->whereNull('cancelled_at')->selectRaw('currency, payment, COUNT(*) as count, SUM(total) as revenue')->groupBy('currency','payment')->get()->groupBy('currency');
  $rows=$base->orderByDesc('sale_date')->orderByDesc('id')->paginate(30)->withQueryString();
  return response()->view('crm-shop-sales',compact('rows','stats','kindStats','period','from','to','d'))->header('Cache-Control','private, no-store');
 }
 public function cancel(Request $r,Access $a,int $id){$u=$this->owner($r,$a);$d=$r->validate(['reason'=>'required|string|max:500']);DB::transaction(function()use($u,$id,$d){User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$sale=$this->sales($u)->where('id',$id)->lockForUpdate()->first();abort_unless($sale,404);if(!$sale->cancelled_at)$this->sales($u)->where('id',$id)->update(['cancelled_at'=>now(),'cancel_reason'=>$d['reason'],'updated_at'=>now()]);});return redirect('/crm/shop/sales/'.$id);}
 public function form(Request $r,Access $a){$u=$this->owner($r,$a);$currency=$a->settings($r->user())['currency'];$points=DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->orderBy('name')->get(['id','name']);return response()->view('crm-shop-sale',['points'=>$points,'currency'=>$currency,'today'=>now($a->settings($r->user())['timezone'])->toDateString()])->header('Cache-Control','private, no-store');}
 public function search(Request $r,Access $a){$u=$this->owner($r,$a);$d=$r->validate(['q'=>'required|string|max:120']);$term=mb_strtolower(trim($d['q']));$currency=$a->settings($r->user())['currency'];$base=DB::table('crm_catalog_items')->where('user_id',$u)->whereIn('kind',['product','service'])->whereNull('archived_at')->where('currency',$currency);$exact=(clone $base)->where(fn($q)=>$q->where('barcode',$term)->orWhereIn('id',DB::table('crm_catalog_barcodes')->where('user_id',$u)->where('barcode',$term)->select('item_id')))->get(['id','name','sku','unit','price','kind','barcode']);if($exact->isNotEmpty()){foreach($exact as $item)$item->barcode=$term;return response()->json($exact)->header('Cache-Control','private, no-store');}$rows=$base->where(fn($q)=>$q->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(sku) LIKE ?', ['%'.$term.'%']))->orderByRaw('CASE WHEN LOWER(sku) = ? THEN 0 ELSE 1 END',[$term])->orderBy('name')->limit(30)->get(['id','name','sku','unit','price','kind','barcode']);return response()->json($rows)->header('Cache-Control','private, no-store');}
 public function show(Request $r,Access $a,int $id){$u=$this->owner($r,$a);$sale=$this->sales($u)->where('id',$id)->first();abort_unless($sale,404);$items=DB::table('crm_shop_sale_items')->where('sale_id',$id)->orderBy('id')->get();return response()->view('crm-shop-sale-detail',['sale'=>$sale,'items'=>$items,'timezone'=>$a->settings($r->user())['timezone']])->header('Cache-Control','private, no-store');}
 public function save(Request $r,Access $a){$u=$this->owner($r,$a);$d=$r->validate(['sale_date'=>'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.now($a->settings($r->user())['timezone'])->toDateString(),'request_key'=>'required|uuid','point_id'=>'required|integer','payment'=>'required|in:cash,card,transfer','received'=>'nullable|numeric|decimal:0,2|min:0|max:999999999999','items'=>'required|array|min:1|max:100','items.*.catalog_id'=>'nullable|integer','items.*.kind'=>'nullable|in:product,service','items.*.name'=>'nullable|string|max:240','items.*.remember'=>'nullable|boolean','items.*.update_price'=>'nullable|boolean','items.*.quantity'=>'required|numeric|decimal:0,3|min:0.001|max:99999','items.*.service_cost'=>'nullable|numeric|decimal:0,2|min:0|max:999999999','items.*.price'=>'required|numeric|decimal:0,2|min:0|max:9999999']);$hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));return DB::transaction(function()use($r,$a,$u,$d,$hash){User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$old=$this->sales($u)->where('request_key',$d['request_key'])->first();if($old){abort_unless(hash_equals($old->request_hash,$hash),409);return response()->json(['id'=>$old->id,'number'=>$old->number]);}$point=DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->where('id',$d['point_id'])->first();abort_unless($point,422);$currency=$a->settings($r->user())['currency'];$total=0;$lines=[];foreach($d['items'] as $i=>$l){$c=null;if(!empty($l['catalog_id'])){$c=DB::table('crm_catalog_items')->where('user_id',$u)->whereIn('kind',['product','service'])->whereNull('archived_at')->where('currency',$currency)->where('id',$l['catalog_id'])->first();abort_unless($c,422);}$kind=$c->kind??($l['kind']??'product');$name=$c->name??trim($l['name']??'');if($name==='')throw ValidationException::withMessages(["items.$i.name"=>'Укажите название товара.']);if(!$c&&($l['remember']??false)){$c=$this->remember($u,$name,$currency,$l['price'],$kind);if(!$c)throw ValidationException::withMessages(["items.$i.name"=>'Конфликт названия в каталоге. Выберите существующий товар или отключите сохранение.']);}if($c&&!empty($l['catalog_id'])&&($l['update_price']??false)&&(int)round($c->price*100)!==(int)round($l['price']*100)){DB::table('crm_catalog_items')->where('id',$c->id)->where('user_id',$u)->update(['price'=>$l['price'],'version'=>DB::raw('version+1'),'updated_at'=>now()]);DB::table('crm_catalog_price_history')->insert(['user_id'=>$u,'item_id'=>$c->id,'old_price'=>$c->price,'old_currency'=>$currency,'new_price'=>$l['price'],'new_currency'=>$currency,'created_at'=>now()]);DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'catalog.saved','details'=>json_encode(['item_id'=>$c->id]),'created_at'=>now()]);}$net=intdiv((int)round($l['quantity']*1000)*(int)round($l['price']*100)+500,1000);$total+=$net;$lines[]=['catalog_id'=>$c->id??null,'kind'=>$kind,'name'=>$name,'sku'=>$c->sku??null,'unit'=>$c->unit??($kind==='service'?'усл.':'шт.'),'quantity'=>$l['quantity'],'price'=>$l['price'],'total'=>self::money($net)];} $received=$d['payment']==='cash'?(int)round(($d['received']??0)*100):null;if($received!==null&&($received<$total||!isset($d['received'])))throw ValidationException::withMessages(['received'=>'Недостаточно наличных.']);// Snapshot before inserting the sale; repeated catalog lines share available stock.
$states=[];$today=now($a->settings($r->user())['timezone'])->toDateString();
foreach($lines as $index=>&$line){
 $line['unit_cost_snapshot']=null;$line['cost_snapshot']=null;
 if($line['kind']==='service'){
  $cost=$d['items'][$index]['service_cost']??null;
  if($cost!==null){$line['cost_snapshot']=$cost;$line['unit_cost_snapshot']=round((float)$cost/(float)$line['quantity'],6);}
  continue;
 }
 if(isset($d['items'][$index]['service_cost']))throw ValidationException::withMessages(["items.$index.service_cost"=>'Прямые затраты доступны только для услуг.']);
 if($line['kind']!=='product'||!$line['catalog_id']||$d['sale_date']!==$today)continue;
 $catalog=(int)$line['catalog_id'];
 if(!array_key_exists($catalog,$states))$states[$catalog]=(new StockValuation())->forProduct($u,$catalog,$currency)[(int)$point->id]??['qty'=>0,'average'=>null];
 $state=&$states[$catalog];$qty=(float)$line['quantity'];
 if($state['average']!==null && $state['qty']+0.0000001 >= $qty){
  $unit=round($state['average'],6);$line['unit_cost_snapshot']=$unit;$line['cost_snapshot']=round($unit*$qty,2);
 }
 $state['qty']=round($state['qty']-$qty,3);unset($state);
}unset($line);
$seq=(int)$this->sales($u)->max('sequence')+1;$prefix=DB::table('crm_shop_settings')->where('user_id',$u)->value('sale_prefix')??'SALE';$number=$prefix.'-'.str_pad((string)$seq,6,'0',STR_PAD_LEFT);$id=DB::table('crm_shop_sales')->insertGetId(['user_id'=>$u,'sale_date'=>$d['sale_date'],'point_id'=>$point->id,'point_name'=>$point->name,'sequence'=>$seq,'number'=>$number,'request_key'=>$d['request_key'],'request_hash'=>$hash,'currency'=>$currency,'payment'=>$d['payment'],'total'=>self::money($total),'received'=>$received===null?null:self::money($received),'created_at'=>now(),'updated_at'=>now()]);foreach($lines as $l)DB::table('crm_shop_sale_items')->insert($l+['sale_id'=>$id]);return response()->json(['id'=>$id,'number'=>$number],201);});}
 private function remember(int $u,string $name,string $currency,$price,string $kind='product'){
  $matches=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind',$kind)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->get();
  if($matches->count()){ $active=$matches->filter(fn($x)=>!$x->archived_at&&$x->currency===$currency);return $matches->count()===1&&$active->count()===1?$active->first():null; }
  $id=DB::table('crm_catalog_items')->insertGetId(['user_id'=>$u,'name'=>trim($name),'kind'=>$kind,'unit'=>$kind==='service'?'усл.':'шт.','price'=>$price,'currency'=>$currency,'created_at'=>now(),'updated_at'=>now()]);
  DB::table('crm_catalog_price_history')->insert(['user_id'=>$u,'item_id'=>$id,'old_price'=>null,'old_currency'=>null,'new_price'=>$price,'new_currency'=>$currency,'created_at'=>now()]);
  DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'catalog.saved','details'=>json_encode(['item_id'=>$id]),'created_at'=>now()]);
  return DB::table('crm_catalog_items')->where('id',$id)->first();
 }
 public function recover(Request $r,Access $a){$u=$this->owner($r,$a);$count=DB::transaction(function()use($u){User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$count=0;$rows=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->whereNull('s.cancelled_at')->whereNull('i.catalog_id')->orderByDesc('s.sale_date')->orderByDesc('i.id')->select('i.*','s.currency')->get();foreach($rows as $l){$c=$this->remember($u,$l->name,$l->currency,$l->price,$l->kind);if($c){DB::table('crm_shop_sale_items')->where('id',$l->id)->update(['catalog_id'=>$c->id]);$count++;}}return $count;});return redirect('/crm/shop/sales/new')->with('pos_notice','Связано с каталогом позиций: '.$count.'. Конфликтующие названия пропущены.');}
 private static function money(int $n):string{return sprintf('%d.%02d',intdiv($n,100),$n%100);}
}
