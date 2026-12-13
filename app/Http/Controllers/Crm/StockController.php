<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class StockController {
 private function totals(int $uid) {
  $incoming=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$uid)->selectRaw('i.catalog_id, p.point_id, i.quantity as incoming, 0 as outgoing, i.cost as receipt_cost, 0 as adjustment, 0 as counted');
  $outgoing=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->whereNull('s.cancelled_at')->where('i.kind','product')->whereNotNull('i.catalog_id')->selectRaw('i.catalog_id, s.point_id, 0 as incoming, i.quantity as outgoing, 0 as receipt_cost, 0 as adjustment, 0 as counted');
  $adjustments=DB::table('crm_shop_stock_counts')->where('user_id',$uid)->selectRaw('catalog_id, point_id, 0 as incoming, 0 as outgoing, 0 as receipt_cost, delta as adjustment, 1 as counted');
  $manual=DB::table('crm_shop_stock_moves')->where('user_id',$uid)->selectRaw('catalog_id, from_point_id as point_id, 0 as incoming, 0 as outgoing, 0 as receipt_cost, -quantity as adjustment, 0 as counted');
  $transfers=DB::table('crm_shop_stock_moves')->where('user_id',$uid)->whereNotNull('to_point_id')->selectRaw('catalog_id, to_point_id as point_id, 0 as incoming, 0 as outgoing, 0 as receipt_cost, quantity as adjustment, 0 as counted');
  $movements=$incoming->unionAll($outgoing)->unionAll($adjustments)->unionAll($manual)->unionAll($transfers);
  return DB::query()->fromSub($movements,'m')->selectRaw('catalog_id, point_id, SUM(incoming) as incoming, SUM(outgoing) as outgoing, SUM(incoming)-SUM(outgoing)+SUM(adjustment) as balance, SUM(adjustment) as adjustment, SUM(counted) as counted, SUM(receipt_cost) as receipt_cost')->groupBy('catalog_id','point_id');
 }
 private function costSnapshot(int $uid,int $catalog,int $point,float $quantity,float $balance,bool $counted):array {
  $currency=DB::table('crm_catalog_items')->where('user_id',$uid)->where('id',$catalog)->value('currency');
  $unit=null;
  if($currency && $counted && $quantity>0 && $balance>=$quantity){
   $state=(new \App\Services\Crm\StockValuation())->forProduct($uid,$catalog,$currency)[$point]??null;
   if($state && abs($state['qty']-$balance)<0.0005 && $state['average']!==null)$unit=round($state['average'],6);
  }
  return ['unit_cost_snapshot'=>$unit,'cost_snapshot'=>$unit===null?null:round($unit*$quantity,2),'cost_currency'=>$currency];
 }
 public function countForm(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['point'=>'nullable|integer','q'=>'nullable|string|max:160','filter'=>'nullable|in:all,counted,uncounted,negative']);
  $points=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->where('active',true)->orderBy('name')->get();
  $point=(int)($d['point']??0); abort_if($point&&!$points->contains('id',$point),404);
  $q=trim($d['q']??'');$filter=$d['filter']??'all';
  $rows=DB::table('crm_catalog_items as c')->leftJoinSub($this->totals($uid)->where('point_id',$point),'m','m.catalog_id','=','c.id')->where('c.user_id',$uid)->where('c.kind','product')->whereNull('c.archived_at')->when($q!=='',fn($b)=>$b->where(fn($x)=>$x->whereRaw('LOWER(c.name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhereRaw('LOWER(c.sku) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhere('c.barcode',$q)->orWhereIn('c.id',DB::table('crm_catalog_barcodes')->where('user_id',$uid)->where('barcode',$q)->select('item_id'))))->when($filter==='counted',fn($b)=>$b->where('m.counted','>',0))->when($filter==='uncounted',fn($b)=>$b->whereRaw('COALESCE(m.counted,0)=0'))->when($filter==='negative',fn($b)=>$b->where('m.balance','<',0))->select('c.id','c.name','c.sku','c.barcode','c.unit','m.balance','m.counted')->orderBy('c.name')->orderBy('c.id')->paginate(30)->withQueryString();
  $history=DB::table('crm_shop_stock_counts as h')->join('crm_catalog_items as c','c.id','=','h.catalog_id')->where('h.user_id',$uid)->when($point,fn($b)=>$b->where('h.point_id',$point))->select('h.*','c.name')->orderByDesc('h.id')->limit(30)->get();
  return response()->view('crm-shop-stock-count',compact('points','point','q','filter','rows','history'))->header('Cache-Control','private, no-store');
 }
 public function saveCount(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['point'=>'required|integer','catalog_id'=>'required|integer','quantity'=>'required|numeric|decimal:0,3|min:0|max:999999999','expected'=>'required|numeric|decimal:0,3','request_key'=>'required|uuid']);
  $this->persistCounts($uid,(int)$d['point'],[$d]);
  return redirect('/crm/shop/stock/count?point='.$d['point'])->with('stock_saved','Фактический остаток сохранён.');
 }
 public function saveBatch(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $d=$r->validate(['point'=>'required|integer','q'=>'nullable|string|max:160','filter'=>'nullable|in:all,counted,uncounted,negative','page'=>'nullable|integer|min:1','rows'=>'required|array|max:30','rows.*.catalog_id'=>'required|integer|distinct','rows.*.quantity'=>'nullable|numeric|decimal:0,3|min:0|max:999999999','rows.*.expected'=>'required|numeric|decimal:0,3','rows.*.request_key'=>'required|uuid|distinct']);
  $rows=array_values(array_filter($d['rows'],fn($row)=>isset($row['quantity'])&&$row['quantity']!==''));
  if(!$rows)throw \Illuminate\Validation\ValidationException::withMessages(['rows'=>'Введите хотя бы одно количество.']);
  $this->persistCounts($r->user()->id,(int)$d['point'],$rows);
  return redirect('/crm/shop/stock/count?'.http_build_query(['point'=>$d['point'],'q'=>$d['q']??'','filter'=>$d['filter']??'all','page'=>$d['page']??1]))->with('stock_saved','Сохранено позиций: '.count($rows));
 }
 private function persistCounts(int $uid,int $point,array $rows):void {
  DB::transaction(function()use($uid,$point,$rows){
   \App\Models\User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();
   foreach($rows as $d){$d['point']=$point;
   $old=DB::table('crm_shop_stock_counts')->where('user_id',$uid)->where('request_key',$d['request_key'])->first();
   if($old){abort_unless((int)$old->point_id===(int)$d['point']&&(int)$old->catalog_id===(int)$d['catalog_id']&&(float)$old->quantity===(float)$d['quantity'],409);continue;}
   abort_unless(DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->where('active',true)->where('id',$d['point'])->exists(),404);
   abort_unless(DB::table('crm_catalog_items')->where('user_id',$uid)->where('kind','product')->whereNull('archived_at')->where('id',$d['catalog_id'])->exists(),404);
   $stock=$this->totals($uid)->where('point_id',$d['point'])->where('catalog_id',$d['catalog_id'])->first();$balance=$stock->balance??0;
   $before=(int)round($balance*1000);$actual=(int)round($d['quantity']*1000);
   if($before!==(int)round($d['expected']*1000))throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'Остаток изменился. Обновите страницу и пересчитайте товар.']);
   DB::table('crm_shop_stock_counts')->insert(['user_id'=>$uid,'point_id'=>$d['point'],'catalog_id'=>$d['catalog_id'],'quantity'=>$actual/1000,'balance_before'=>$before/1000,'delta'=>($actual-$before)/1000,'request_key'=>$d['request_key'],'created_at'=>now()]+$this->costSnapshot($uid,(int)$d['catalog_id'],$point,max(0,($before-$actual)/1000),(float)$balance,(bool)($stock->counted??false)));
   }
  });
 }

 public function moves(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['point'=>'nullable|integer','q'=>'nullable|string|max:160','kind'=>'nullable|in:receipt,sale,count,writeoff,transfer','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
  $points=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->orderBy('name')->get();
  $point=(int)($d['point']??0);abort_if($point&&!$points->contains('id',$point),404);
  $q=trim($d['q']??'');$kind=$d['kind']??'';$from=$d['from']??'';$to=$d['to']??'';
  $products=DB::table('crm_catalog_items')->where('user_id',$uid)->where('kind','product')->whereNull('archived_at')->when($q!=='',fn($b)=>$b->where(fn($x)=>$x->whereRaw('LOWER(name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhere('sku',$q)->orWhere('barcode',$q)))->orderBy('name')->limit(100)->get();
  $receipt=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$uid)->selectRaw("i.catalog_id,p.point_id, CAST(NULL AS BIGINT) as to_point_id,i.quantity, r.created_at as occurred, 'receipt' as kind, NULL as reason, i.id as source_id, CAST(NULL AS DECIMAL(24,2)) as cost_snapshot, CAST(NULL AS VARCHAR(8)) as cost_currency");
  $sale=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->whereNull('s.cancelled_at')->where('i.kind','product')->whereNotNull('i.catalog_id')->selectRaw("i.catalog_id,s.point_id,CAST(NULL AS BIGINT) as to_point_id,-i.quantity as quantity,s.created_at as occurred,'sale' as kind,NULL as reason,i.id as source_id,i.cost_snapshot,s.currency as cost_currency");
  $count=DB::table('crm_shop_stock_counts')->where('user_id',$uid)->selectRaw("catalog_id,point_id,CAST(NULL AS BIGINT) as to_point_id,delta as quantity,created_at as occurred,'count' as kind,NULL as reason,id as source_id,cost_snapshot,cost_currency");
  $manual=DB::table('crm_shop_stock_moves')->where('user_id',$uid)->selectRaw("catalog_id,from_point_id as point_id,to_point_id,-quantity as quantity,created_at as occurred,kind,reason,id as source_id,cost_snapshot,cost_currency");
  $rows=DB::query()->fromSub($receipt->unionAll($sale)->unionAll($count)->unionAll($manual),'m')->join('crm_catalog_items as c','c.id','=','m.catalog_id')->where('c.user_id',$uid)->when($point,fn($b)=>$b->where(fn($x)=>$x->where('m.point_id',$point)->orWhere('m.to_point_id',$point)))->when($kind!=='',fn($b)=>$b->where('m.kind',$kind))->when($q!=='',fn($b)=>$b->where(fn($x)=>$x->whereRaw('LOWER(c.name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhere('c.sku',$q)->orWhere('c.barcode',$q)))->when($from!=='',fn($b)=>$b->whereDate('m.occurred','>=',$from))->when($to!=='',fn($b)=>$b->whereDate('m.occurred','<=',$to))->select('m.*','c.name','c.unit')->orderByDesc('m.occurred')->orderBy('m.kind')->orderByDesc('m.source_id')->paginate(50)->withQueryString();
  return response()->view('crm-shop-stock-moves',compact('points','point','q','kind','from','to','products','rows'))->header('Cache-Control','private, no-store');
 }
 public function saveMove(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['kind'=>'required|in:writeoff,transfer','catalog_id'=>'required|integer','from_point_id'=>'required|integer','to_point_id'=>'exclude_unless:kind,transfer|required|integer|different:from_point_id','quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999999','reason'=>'required|string|max:500','request_key'=>'required|uuid']);
  DB::transaction(function()use($uid,$d){
   \App\Models\User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();
   $data=['kind'=>$d['kind'],'catalog_id'=>(int)$d['catalog_id'],'from_point_id'=>(int)$d['from_point_id'],'to_point_id'=>isset($d['to_point_id'])?(int)$d['to_point_id']:null,'quantity'=>(int)round($d['quantity']*1000)/1000,'reason'=>$d['reason']];
   $old=DB::table('crm_shop_stock_moves')->where('user_id',$uid)->where('request_key',$d['request_key'])->first();
   if($old){foreach($data as $key=>$value)abort_unless($value===null?$old->$key===null:(string)$value===(string)($key==='quantity'?(float)$old->$key:$old->$key),409);return;}
   foreach(array_filter([$data['from_point_id'],$data['to_point_id']]) as $id)abort_unless(DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->where('active',true)->where('id',$id)->exists(),404);
   abort_unless(DB::table('crm_catalog_items')->where('user_id',$uid)->where('kind','product')->whereNull('archived_at')->where('id',$data['catalog_id'])->exists(),404);
   $stock=$this->totals($uid)->where('point_id',$data['from_point_id'])->where('catalog_id',$data['catalog_id'])->first();$balance=$stock->balance??0;
   if(round($balance*1000)<round($data['quantity']*1000))throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'Недостаточно расчётного остатка. Сначала проведите инвентаризацию.']);
   DB::table('crm_shop_stock_moves')->insert($data+['user_id'=>$uid,'request_key'=>$d['request_key'],'created_at'=>now()]+$this->costSnapshot($uid,$data['catalog_id'],$data['from_point_id'],$data['quantity'],(float)$balance,(bool)($stock->counted??false)));
  });
  return redirect('/crm/shop/stock/moves')->with('stock_saved','Движение проведено.');
 }
 public function saveValuation(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['reason'=>'required|string|max:500','rows'=>'required|array|max:50','rows.*.point'=>'required|integer','rows.*.catalog'=>'required|integer','rows.*.expected'=>'required|numeric|decimal:0,3','rows.*.cost'=>'nullable|numeric|decimal:0,4|min:0|max:999999999','rows.*.request_key'=>'required|uuid|distinct']);
  $rows=array_filter($d['rows'],fn($x)=>isset($x['cost']));
  if(!$rows)throw \Illuminate\Validation\ValidationException::withMessages(['rows'=>'Введите себестоимость.']);
  DB::transaction(function()use($uid,$d,$rows){
   \App\Models\User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();$seen=[];
   foreach($rows as $x){
    $key=$x['point'].':'.$x['catalog'];abort_if(isset($seen[$key]),422);$seen[$key]=true;
    $c=DB::table('crm_catalog_items')->where('user_id',$uid)->where('kind','product')->whereNull('archived_at')->where('id',$x['catalog'])->first();abort_unless($c,404);
    abort_unless(DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->where('active',true)->where('id',$x['point'])->exists(),404);
    $old=DB::table('crm_shop_stock_valuations')->where('user_id',$uid)->where('request_key',$x['request_key'])->first();
    if($old){abort_unless((int)$old->point_id===(int)$x['point']&&(int)$old->catalog_id===(int)$x['catalog']&&(float)$old->unit_cost===(float)$x['cost']&&(float)$old->quantity===(float)$x['expected']&&$old->reason===$d['reason'],409);continue;}
    $m=$this->totals($uid)->where('point_id',$x['point'])->where('catalog_id',$x['catalog'])->first();
    if(!$m||!$m->counted||$m->balance<=0||abs($m->balance-$x['expected'])>=0.0005)throw \Illuminate\Validation\ValidationException::withMessages(['rows'=>'Нужен положительный пересчитанный остаток. Обновите страницу.']);
    DB::table('crm_shop_stock_valuations')->insert(['user_id'=>$uid,'point_id'=>$x['point'],'catalog_id'=>$x['catalog'],'quantity'=>$m->balance,'unit_cost'=>$x['cost'],'currency'=>$c->currency,'reason'=>$d['reason'],'request_key'=>$x['request_key'],'created_at'=>now()->format('Y-m-d H:i:s.u')]);
   }
  });
  return redirect('/crm/shop/stock')->with('stock_saved','Оценка запасов сохранена.');
 }
 public function index(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['point'=>'nullable|integer|min:1','q'=>'nullable|string|max:160','unknown'=>'nullable|boolean']);
  $points=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->orderBy('name')->get();
  $point=(int)($d['point']??0);
  abort_if($point && !$points->contains('id',$point),404);
  $totals=$this->totals($uid);
  $query=DB::table('crm_catalog_items as c')->joinSub($totals,'m','m.catalog_id','=','c.id')->where('c.user_id',$uid)->where('c.kind','product')->select('c.id','c.name','c.sku','c.unit','c.currency','m.point_id','m.incoming','m.outgoing','m.balance','m.receipt_cost','m.adjustment','m.counted');
  if($point) $query->where('m.point_id',$point);
  $q=trim($d['q']??'');
  if($q!=='') $query->where(fn($b)=>$b->whereRaw('LOWER(c.name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhereRaw('LOWER(c.sku) LIKE ?',['%'.mb_strtolower($q).'%']));
  $rows=$query->orderBy('c.name')->orderBy('c.id')->orderBy('m.point_id')->paginate(50)->withQueryString();
  $valuation=new \App\Services\Crm\StockValuation();$cache=[];
  foreach($rows as $row){
   $cache[$row->id]??=$valuation->forProduct($uid,$row->id,$row->currency);
   $v=$cache[$row->id][$row->point_id]??null;
   $row->average_cost=$v&&abs($v['qty']-(float)$row->balance)<0.0005&&$row->counted&&$row->balance>0?$v['average']:null;
  }
  $unknown=(bool)($d['unknown']??false);
  $history=DB::table('crm_shop_stock_valuations as v')->join('crm_catalog_items as c','c.id','=','v.catalog_id')->where('v.user_id',$uid)->where('c.user_id',$uid)->when($point,fn($b)=>$b->where('v.point_id',$point))->select('v.*','c.name')->orderByDesc('v.id')->limit(30)->get();
  $unmapped=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->whereNull('s.cancelled_at')->where('i.kind','product')->whereNull('i.catalog_id')->when($point,fn($b)=>$b->where('s.point_id',$point))->count();
  return response()->view('crm-shop-stock',compact('rows','points','point','q','unmapped','unknown','history'))->header('Cache-Control','private, no-store');
 }
}
