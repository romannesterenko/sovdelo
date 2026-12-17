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
  $d=$r->validate(['period'=>'nullable|in:today,yesterday,week,month,custom,all','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','q'=>'nullable|string|max:120','payment'=>'nullable|in:cash,card,transfer,debt,partial']);
  $period=$d['period']??'today';$from=$to=null;
  if($period==='today')$from=$to=$today->toDateString();
  if($period==='yesterday')$from=$to=$today->copy()->subDay()->toDateString();
  if($period==='week'){$from=$today->copy()->subDays(6)->toDateString();$to=$today->toDateString();}
  if($period==='month'){$from=$today->copy()->startOfMonth()->toDateString();$to=$today->toDateString();}
  if($period==='custom'){$from=$d['from']??null;$to=$d['to']??null;if(!$from||!$to||$from>$to)throw ValidationException::withMessages(['from'=>'Укажите корректный период.']);}
  $base=$this->sales($u);if($from)$base->where('sale_date','>=',$from);if($to)$base->where('sale_date','<=',$to);
  if(!empty($d['payment']))$base->where('payment',$d['payment']);
  if(!empty($d['q'])){
   $term='%'.mb_strtolower(trim($d['q'])).'%';
   $base->where(function($q)use($term,$u){
    $q->whereRaw('LOWER(number) LIKE ?',[$term])->orWhereExists(function($sub)use($term,$u){
     $sub->selectRaw('1')->from('crm_shop_sale_items as i')->whereColumn('i.sale_id','crm_shop_sales.id')->where(function($x)use($term,$u){
      $x->whereRaw('LOWER(i.name) LIKE ?',[$term])->orWhereRaw('LOWER(i.sku) LIKE ?',[$term])->orWhereIn('i.catalog_id',DB::table('crm_catalog_items')->where('user_id',$u)->whereRaw('LOWER(barcode) LIKE ?',[$term])->select('id'))->orWhereIn('i.catalog_id',DB::table('crm_catalog_barcodes')->where('user_id',$u)->whereRaw('LOWER(barcode) LIKE ?',[$term])->select('item_id'));
     });
    })->orWhereIn('invoice_id',DB::table('crm_invoices as inv')->join('crm_clients as c','c.id','=','inv.client_id')->where('inv.user_id',$u)->where('c.user_id',$u)->where(fn($x)=>$x->whereRaw('LOWER(c.name) LIKE ?',[$term])->orWhereRaw('LOWER(c.phone) LIKE ?',[$term]))->select('inv.id'));
   });
  }
  $kindStats=DB::table('crm_shop_sale_items as i')->joinSub((clone $base)->whereNull('cancelled_at')->select('id','currency'),'s',fn($join)=>$join->on('s.id','=','i.sale_id'))->selectRaw('s.currency, i.kind, SUM(i.total) as revenue')->groupBy('s.currency','i.kind')->get()->groupBy('currency');
  $stats=(clone $base)->whereNull('cancelled_at')->selectRaw('currency, payment, SUM(CASE WHEN return_of_id IS NULL THEN 1 ELSE 0 END) as count, SUM(total) as revenue')->groupBy('currency','payment')->get()->groupBy('currency');
  $rows=$base->orderByDesc('sale_date')->orderByDesc('id')->paginate(30)->withQueryString();
  $contents=DB::table('crm_shop_sale_items')->whereIn('sale_id',$rows->pluck('id'))->orderBy('id')->get()->groupBy('sale_id');
  $clients=DB::table('crm_invoices as inv')->join('crm_clients as c','c.id','=','inv.client_id')->where('inv.user_id',$u)->where('c.user_id',$u)->whereIn('inv.id',$rows->pluck('invoice_id')->filter())->pluck('c.name','inv.id');
  return response()->view('crm-shop-sales',compact('rows','stats','kindStats','period','from','to','d','contents','clients'))->header('Cache-Control','private, no-store');
 }
 public function missingCosts(Request $r,Access $a){
  $u=$this->owner($r,$a);$today=now($a->settings($r->user())['timezone']);
  $d=$r->validate(['period'=>'nullable|in:month,all','q'=>'nullable|string|max:120']);$period=$d['period']??'month';
  $base=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->whereNull('s.cancelled_at')->whereNull('i.cost_snapshot');
  if($period==='month')$base->whereBetween('s.sale_date',[$today->copy()->startOfMonth()->toDateString(),$today->toDateString()]);
  if(!empty($d['q'])){$term='%'.mb_strtolower(trim($d['q'])).'%';$base->where(fn($q)=>$q->whereRaw('LOWER(i.name) LIKE ?',[$term])->orWhereRaw('LOWER(i.sku) LIKE ?',[$term])->orWhereRaw('LOWER(s.number) LIKE ?',[$term]));}
  $totals=(clone $base)->selectRaw('s.currency, COUNT(*) as missing_count, SUM(i.total) as revenue')->groupBy('s.currency')->get();
  $groups=(clone $base)->selectRaw('i.catalog_id,i.name,i.sku,i.kind,i.unit,s.currency,COUNT(*) as lines,SUM(i.quantity) as quantity,SUM(i.total) as revenue')->groupBy('i.catalog_id','i.name','i.sku','i.kind','i.unit','s.currency')->orderByDesc('revenue')->limit(100)->get();
  $rows=$base->select('i.*','s.number','s.sale_date','s.currency','s.point_id')->orderByDesc('s.sale_date')->orderByDesc('i.id')->paginate(50)->withQueryString();
  $matchBalances=DB::query()->fromSub((new StockController())->totals($u),'b')->whereIn('point_id',$rows->pluck('point_id')->unique())->whereIn('catalog_id',$rows->pluck('catalog_id')->filter()->unique())->get()->groupBy('point_id');
  return response()->view('crm-shop-missing-costs',compact('rows','totals','period','d','groups','matchBalances'))->header('Cache-Control','private, no-store');
 }
 public function matchCandidates(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['q'=>'required|string|max:120']);
  $term=mb_strtolower(trim($d['q']));
  $line=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->whereNull('s.cancelled_at')->where('i.id',$id)->select('i.*','s.currency','s.point_id')->first();
  abort_unless($line,404);
  abort_unless($line->kind==='product'&&!$line->return_of_item_id&&$line->cost_snapshot===null&&$line->quantity>0,409);
  $base=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereNull('archived_at')->where('currency',$line->currency)->where('unit',$line->unit);
  if($line->catalog_id)$base->where('id','!=',$line->catalog_id);
  foreach(preg_split('/\s+/u',$term,-1,PREG_SPLIT_NO_EMPTY) as $word){
   $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$word).'%';
   $base->where(fn($q)=>$q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("LOWER(sku) LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("LOWER(barcode) LIKE ? ESCAPE '!'",[$pattern])->orWhereIn('id',DB::table('crm_catalog_barcodes')->where('user_id',$u)->whereRaw("LOWER(barcode) LIKE ? ESCAPE '!'",[$pattern])->select('item_id')));
  }
  $items=$base->orderByRaw('CASE WHEN LOWER(barcode) = ? OR LOWER(sku) = ? OR LOWER(name) = ? OR EXISTS (SELECT 1 FROM crm_catalog_barcodes cb WHERE cb.user_id = ? AND cb.item_id = crm_catalog_items.id AND LOWER(cb.barcode) = ?) THEN 0 ELSE 1 END',[$term,$term,$term,$u,$term])->orderBy('name')->orderBy('id')->limit(26)->get(['id','name','sku','barcode','unit']);
  $more=$items->count()>25;$items=$items->take(25);
  $balances=DB::query()->fromSub((new StockController())->totals($u),'b')->where('point_id',$line->point_id)->whereIn('catalog_id',$items->pluck('id'))->pluck('balance','catalog_id');
  foreach($items as $item){
   $item->balance=(float)($balances[$item->id]??0);
   $item->after=round($item->balance-(float)$line->quantity,3);
   $item->available=$item->after>=0;
  }
  return response()->json(['items'=>$items->values(),'more'=>$more])->header('Cache-Control','private, no-store');
 }
 public function matchMissingCost(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['catalog_id'=>'required|integer|min:1','unit_cost'=>'required|numeric|decimal:0,6|min:0|max:9999999','reason'=>'required|string|max:500','confirmed'=>'required|accepted','period'=>'nullable|in:month,all','q'=>'nullable|string|max:120']);
  DB::transaction(function()use($u,$id,$d){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   $line=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->whereNull('s.cancelled_at')->where('i.id',$id)->select('i.*','s.currency','s.point_id')->first();
   abort_unless($line,404);
   abort_unless($line->kind==='product'&&!$line->return_of_item_id&&$line->cost_snapshot===null&&$line->quantity>0,409,'Позиция уже обработана или требует отдельного объединения.');
   $target=DB::table('crm_catalog_items')->where('user_id',$u)->where('id',$d['catalog_id'])->where('kind','product')->whereNull('archived_at')->first();
   abort_unless($target&&$target->currency===$line->currency&&$target->unit===$line->unit,422,'Проверьте валюту и единицу измерения товара.');
   abort_if((int)$line->catalog_id===(int)$target->id,422,'Для текущего товара используйте обычное заполнение себестоимости.');
   $sourceBalance=$line->catalog_id ? (float)(DB::query()->fromSub((new StockController())->totals($u),'b')->where('catalog_id',$line->catalog_id)->where('point_id',$line->point_id)->value('balance')??0) : null;
   abort_if(DB::table('crm_shop_sale_items')->where('return_of_item_id',$id)->exists(),422,'Позиции с возвратами требуют отдельной проверки.');
   abort_if(DB::table('crm_shop_stock_counts')->where('user_id',$u)->whereIn('catalog_id',array_filter([$target->id,$line->catalog_id]))->where('point_id',$line->point_id)->exists(),422,'По исходному или выбранному товару были инвентаризации. Требуется отдельная сверка остатка.');
   abort_if(DB::table('crm_shop_stock_valuations')->where('user_id',$u)->whereIn('catalog_id',array_filter([$target->id,$line->catalog_id]))->where('point_id',$line->point_id)->exists(),422,'По товару была оценка запасов. Требуется отдельная сверка.');
   $balance=(float)(DB::query()->fromSub((new StockController())->totals($u),'b')->where('catalog_id',$target->id)->where('point_id',$line->point_id)->value('balance')??0);
   abort_if($balance<(float)$line->quantity,422,'Недостаточно остатка для сопоставления.');
   $unit=round((float)$d['unit_cost'],6);$cost=round($unit*(float)$line->quantity,2);
   DB::table('crm_shop_sale_items')->where('id',$id)->update(['catalog_id'=>$target->id,'unit_cost_snapshot'=>$unit,'cost_snapshot'=>$cost]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'shop.sale.catalog_matched','details'=>json_encode(['item_id'=>$id,'catalog_id'=>$target->id,'old_name'=>$line->name,'old_catalog_id'=>$line->catalog_id,'source_balance_before'=>$sourceBalance,'source_balance_after'=>$sourceBalance===null?null:$sourceBalance+(float)$line->quantity,'balance_before'=>$balance,'balance_after'=>$balance-(float)$line->quantity,'cost'=>$cost,'reason'=>$d['reason']],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });
  return redirect('/crm/shop/sales/missing-costs?'.http_build_query(['period'=>$d['period']??'month','q'=>$d['q']??'']))->with('cost_notice','Продажа сопоставлена, остаток и себестоимость обновлены.');
 }
 public function fillMissingCost(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['unit_cost'=>'required|numeric|decimal:0,6|min:0|max:9999999','reason'=>'required|string|max:500','confirmed'=>'required|accepted','period'=>'nullable|in:month,all','q'=>'nullable|string|max:120']);
  DB::transaction(function()use($u,$id,$d){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   $line=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->where('i.id',$id)->whereNull('s.cancelled_at')->select('i.*','s.currency')->first();
   abort_unless($line,404);
   abort_unless(!$line->return_of_item_id,422,'Укажите себестоимость в исходной продаже.');
   abort_unless($line->cost_snapshot===null,409,'Себестоимость уже заполнена. Обновите страницу.');
   $unit=round((float)$d['unit_cost'],6);$cost=round($unit*(float)$line->quantity,2);
   $changed=DB::table('crm_shop_sale_items')->where('id',$id)->whereNull('cost_snapshot')->update(['unit_cost_snapshot'=>$unit,'cost_snapshot'=>$cost]);
   abort_unless($changed===1,409);
   $used=0;$allocated=0;foreach(DB::table('crm_shop_sale_items')->where('return_of_item_id',$id)->orderBy('id')->get() as $ret){$used+=(int)round(-$ret->quantity*1000);$next=(int)round($cost*100*$used/(int)round($line->quantity*1000));DB::table('crm_shop_sale_items')->where('id',$ret->id)->update(['unit_cost_snapshot'=>$unit,'cost_snapshot'=>-($next-$allocated)/100]);$allocated=$next;}
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'shop.sale.cost_filled','details'=>json_encode(['sale_id'=>$line->sale_id,'item_id'=>$id,'unit_cost'=>$unit,'cost'=>$cost,'currency'=>$line->currency,'reason'=>$d['reason']],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });
  return redirect('/crm/shop/sales/missing-costs?'.http_build_query(['period'=>$d['period']??'month','q'=>$d['q']??'']))->with('cost_notice','Себестоимость сохранена.');
 }
 public function returnItems(Request $r,Access $a,int $id){
  $u=$this->owner($r,$a);
  $d=$r->validate(['request_key'=>'required|uuid','reason'=>'required|string|max:500','confirmed'=>'required|accepted','refund_amount'=>'required|numeric|decimal:0,2|min:0','quantities'=>'required|array|max:100','quantities.*'=>'nullable|numeric|decimal:0,3|min:0|max:99999']);
  $hash=hash('sha256',json_encode([$id,$d],JSON_THROW_ON_ERROR));
  DB::transaction(function()use($u,$id,$d,$hash,$r,$a){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   $sale=$this->sales($u)->where('id',$id)->lockForUpdate()->first();abort_unless($sale,404);
   $old=$this->sales($u)->where('request_key',$d['request_key'])->first();if($old){abort_unless($old->return_of_id==$id&&hash_equals($old->request_hash,$hash),409);return;}
   abort_unless(!$sale->cancelled_at&&!$sale->return_of_id&&in_array($sale->payment,['cash','card','transfer','debt','partial'],true),422,'Возврат недоступен для этой операции.');
   $lines=[];$total=0;
   foreach($d['quantities'] as $itemId=>$quantity){
    $q=(int)round((float)$quantity*1000);if(!$q)continue;
    $item=DB::table('crm_shop_sale_items')->where('sale_id',$id)->where('id',$itemId)->first();abort_unless($item&&$item->kind==='product'&&$item->catalog_id,422,'Выберите товар, связанный с каталогом.');
    $previous=DB::table('crm_shop_sale_items')->where('return_of_item_id',$item->id)->selectRaw('COALESCE(SUM(-quantity),0) as qty,COALESCE(SUM(-total),0) as total,COALESCE(SUM(-cost_snapshot),0) as cost')->first();
    $original=(int)round($item->quantity*1000);$used=(int)round($previous->qty*1000);
    if($q>$original-$used)throw ValidationException::withMessages(['quantities'=>'Количество превышает остаток для возврата.']);
    $amount=(int)round((int)round($item->total*100)*($used+$q)/$original)-(int)round($previous->total*100);
    $cost=$item->cost_snapshot===null?null:((int)round((int)round($item->cost_snapshot*100)*($used+$q)/$original)-(int)round($previous->cost*100));
    $lines[]=['return_of_item_id'=>$item->id,'catalog_id'=>$item->catalog_id,'kind'=>'product','name'=>$item->name,'sku'=>$item->sku,'unit'=>$item->unit,'quantity'=>-$q/1000,'price'=>$item->price,'total'=>-$amount/100,'unit_cost_snapshot'=>$item->unit_cost_snapshot,'cost_snapshot'=>$cost===null?null:-$cost/100];$total+=$amount;
   }
   if(!$lines)throw ValidationException::withMessages(['quantities'=>'Укажите количество для возврата.']);
   $invoice=null;$cashRefund=$total;$debtReduction=0;
   if($sale->invoice_id){
    $invoice=DB::table('crm_invoices')->where('user_id',$u)->where('id',$sale->invoice_id)->lockForUpdate()->first();
    abort_unless($invoice&&!$invoice->cancelled_at&&$invoice->currency===$sale->currency,409);
    $paid=(int)round(DB::table('crm_invoice_payments')->where('invoice_id',$invoice->id)->sum('amount')*100);
    $before=(int)round($invoice->amount*100);$after=$before-$total;
    if($after<0||$after<$paid)throw ValidationException::withMessages(['refund_amount'=>'Возврат превышает неоплаченный остаток. Возврат уже полученных денег по счету пока не поддерживается.']);
    $cashRefund=0;$debtReduction=$total;
   }else{abort_unless(in_array($sale->payment,['cash','card','transfer'],true),409);}
   if((int)round($d['refund_amount']*100)!==$cashRefund)throw ValidationException::withMessages(['refund_amount'=>'Сумма возврата по выбранным позициям: '.self::money($cashRefund).'. Проверьте и подтвердите сумму.']);
   $seq=(int)$this->sales($u)->max('sequence')+1;
   $rid=DB::table('crm_shop_sales')->insertGetId(['user_id'=>$u,'return_of_id'=>$id,'sale_date'=>now($a->settings($r->user())['timezone'])->toDateString(),'point_id'=>$sale->point_id,'point_name'=>$sale->point_name,'sequence'=>$seq,'number'=>'RET-'.str_pad((string)$seq,6,'0',STR_PAD_LEFT),'request_key'=>$d['request_key'],'request_hash'=>$hash,'currency'=>$sale->currency,'payment'=>$sale->payment,'total'=>-$total/100,'created_at'=>now(),'updated_at'=>now()]);
   foreach($lines as $line)DB::table('crm_shop_sale_items')->insert($line+['sale_id'=>$rid]);
   if($invoice)DB::table('crm_invoices')->where('id',$invoice->id)->update(['amount'=>$after/100,'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'shop.sale.returned','details'=>json_encode(['sale_id'=>$id,'return_id'=>$rid,'reason'=>$d['reason'],'amount'=>$total/100,'invoice_id'=>$invoice?->id,'debt_reduction'=>$debtReduction/100,'cash_refund'=>$cashRefund/100],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });return redirect('/crm/shop/sales/'.$id)->with('return_notice','Возврат зарегистрирован.');
 }
 public function cancel(Request $r,Access $a,int $id){$u=$this->owner($r,$a);$d=$r->validate(['reason'=>'required|string|max:500']);DB::transaction(function()use($u,$id,$d,$r,$a){User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$sale=$this->sales($u)->where('id',$id)->lockForUpdate()->first();abort_unless($sale,404);if($sale->cancelled_at)return;abort_if($sale->return_of_id||$this->sales($u)->where('return_of_id',$id)->exists(),422,'Продажа связана с возвратом; отмена недоступна.');
 $today=now($a->settings($r->user())['timezone'])->toDateString();
 if($sale->sale_date!==$today)throw ValidationException::withMessages(['reason'=>'Продажи прошлых дней требуют оформления возврата, а не отмены.']);
 $cashRefundDate=null;$cashVoidConfirmed=false;
 if(!$sale->invoice_id && in_array($sale->payment,['cash','card','transfer'],true) && (float)$sale->total>0){
  $r->validate(['cash_resolution'=>'required|in:refund,void']);
  if($r->input('cash_resolution')==='refund'){
   $r->validate(['refund_amount'=>'required|numeric|decimal:0,2']);
   if((int)round($sale->total*100)!==(int)round($r->input('refund_amount')*100))throw ValidationException::withMessages(['refund_amount'=>'Проверьте фактическую сумму возврата.']);
   $cashRefundDate=$today;
  }else{$cashVoidConfirmed=true;}
  DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>$cashVoidConfirmed?'shop.sale.cash_void_confirmed':'shop.sale.cash_refund_confirmed','details'=>json_encode(['sale_id'=>$id,'amount'=>$sale->total,'currency'=>$sale->currency,'reason'=>$d['reason']],JSON_THROW_ON_ERROR),'created_at'=>now()]);
 }
 if($sale->invoice_id){
  $invoice=DB::table('crm_invoices')->where('user_id',$u)->where('id',$sale->invoice_id)->lockForUpdate()->first();abort_unless($invoice&&!$invoice->cancelled_at,409);
  $paid=DB::table('crm_invoice_payments')->where('invoice_id',$invoice->id)->sum('amount');
  if($paid>0){
   $r->validate(['refund_confirmed'=>'required|accepted','refund_amount'=>'required|numeric|decimal:0,2']);
   if((int)round($paid*100)!==(int)round($r->input('refund_amount')*100))throw ValidationException::withMessages(['refund_amount'=>'Сумма оплаты изменилась. Обновите страницу.']);
   DB::table('crm_cash_entries')->insert(['user_id'=>$u,'title'=>'Возврат по продаже '.$sale->number,'kind'=>'expense','amount'=>$paid,'currency'=>$sale->currency,'entry_date'=>$today,'request_key'=>(string)\Illuminate\Support\Str::uuid(),'status'=>'actual','expense_category'=>'sale_refund','created_at'=>now(),'updated_at'=>now()]);
  }
  DB::table('crm_invoices')->where('id',$invoice->id)->update(['cancelled_at'=>now(),'updated_at'=>now()]);
  DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'shop.sale.cancelled','details'=>json_encode(['sale_id'=>$id,'invoice_id'=>$invoice->id,'refund'=>$paid,'reason'=>$d['reason']]),'created_at'=>now()]);
 }if(!$sale->cancelled_at)$this->sales($u)->where('id',$id)->update(['cancelled_at'=>now(),'cancel_reason'=>$d['reason'],'cash_refund_date'=>$cashRefundDate,'cash_void_confirmed'=>$cashVoidConfirmed,'updated_at'=>now()]);});return redirect('/crm/shop/sales/'.$id);}
 public function form(Request $r,Access $a){$u=$this->owner($r,$a);$currency=$a->settings($r->user())['currency'];$points=DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->orderBy('name')->get(['id','name']);return response()->view('crm-shop-sale',['clientDebts'=>\App\Services\Crm\DebtRegistry::balances($u)->whereNotNull('client_id')->groupBy('client_id'),'clients'=>DB::table('crm_clients')->where('user_id',$u)->whereNull('archived_at')->orderBy('name')->get(['id','name','phone']),'points'=>$points,'currency'=>$currency,'today'=>now($a->settings($r->user())['timezone'])->toDateString()])->header('Cache-Control','private, no-store');}
 public function search(Request $r,Access $a){$u=$this->owner($r,$a);$d=$r->validate(['q'=>'required|string|max:120']);$term=mb_strtolower(trim($d['q']));$currency=$a->settings($r->user())['currency'];$base=DB::table('crm_catalog_items')->where('user_id',$u)->whereIn('kind',['product','service'])->whereNull('archived_at')->where('currency',$currency);$exact=(clone $base)->where(fn($q)=>$q->where('barcode',$term)->orWhereIn('id',DB::table('crm_catalog_barcodes')->where('user_id',$u)->where('barcode',$term)->select('item_id')))->get(['id','name','sku','unit','price','kind','barcode']);if($exact->isNotEmpty()){foreach($exact as $item)$item->barcode=$term;return response()->json($exact)->header('Cache-Control','private, no-store');}$rows=$base->where(fn($q)=>$q->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(sku) LIKE ?', ['%'.$term.'%']))->orderByRaw('CASE WHEN LOWER(sku) = ? THEN 0 ELSE 1 END',[$term])->orderBy('name')->limit(30)->get(['id','name','sku','unit','price','kind','barcode']);return response()->json($rows)->header('Cache-Control','private, no-store');}
 public function replenishment(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['point_id'=>'required|integer','ids'=>'required|array|min:1|max:100','ids.*'=>'required|integer']);$currency=$a->settings($r->user())['currency'];
  abort_unless(DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->where('id',$d['point_id'])->exists(),422);
  $ids=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereNull('archived_at')->where('currency',$currency)->whereIn('id',$d['ids'])->pluck('id');
  $stock=DB::query()->fromSub((new StockController())->totals($u),'s')->where('point_id',$d['point_id'])->whereIn('catalog_id',$ids)->groupBy('catalog_id')->selectRaw('catalog_id,sum(balance) as balance')->pluck('balance','catalog_id');
  $suppliers=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->orderBy('name')->get(['id','name']);
  $history=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$u)->where('p.currency',$currency)->whereIn('i.catalog_id',$ids)->whereIn('p.supplier_id',$suppliers->pluck('id'))->where('i.quantity','>',0)->selectRaw('i.catalog_id,p.supplier_id,i.cost,i.quantity,ROW_NUMBER() OVER (PARTITION BY i.catalog_id ORDER BY r.created_at DESC,i.id DESC) as rn');
  $last=DB::query()->fromSub($history,'h')->where('rn',1)->get()->keyBy('catalog_id');
  $needs=DB::table('crm_shop_needs')->where('user_id',$u)->whereIn('catalog_id',$ids)->whereIn('status',['needed','ordered'])->whereRaw('quantity > received_quantity + cancelled_quantity')->get(['catalog_id','status','expected_date','quantity','received_quantity','cancelled_quantity'])->groupBy('catalog_id');
  $out=[];foreach($ids as $id){$h=$last->get($id);$out[$id]=['balance'=>(float)($stock[$id]??0),'supplier_id'=>$h?->supplier_id,'price'=>$h?round((float)$h->cost/(float)$h->quantity,2):null,'needs'=>$needs->get($id,collect())->map(fn($n)=>['status'=>$n->status,'quantity'=>(float)$n->quantity-(float)$n->received_quantity-(float)$n->cancelled_quantity,'expected_date'=>$n->expected_date])->values()];}
  return response()->json(['items'=>(object)$out,'suppliers'=>$suppliers])->header('Cache-Control','private, no-store');
 }
 public function expected(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['q'=>'required|string|max:120','point_id'=>'nullable|integer']);$term=mb_strtolower(trim($d['q']));
  $point=$d['point_id']??null;
  if($point)abort_unless(DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('id',$point)->exists(),422);
  $catalog=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereNull('archived_at');
  $ids=(clone $catalog)->where(fn($q)=>$q->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(sku) LIKE ?', ['%'.$term.'%'])->orWhere('barcode',$term)->orWhereIn('id',DB::table('crm_catalog_barcodes')->where('user_id',$u)->where('barcode',$term)->select('item_id')))->limit(100)->pluck('id');
  $rows=DB::table('crm_shop_needs')->where('user_id',$u)->where('status','ordered')->where(fn($q)=>$q->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereIn('catalog_id',$ids))->orderBy('expected_date')->orderBy('id')->limit(50)->select(['id','catalog_id','name','supplier_name','supplier_order_id','expected_date'])->selectRaw('quantity-received_quantity-cancelled_quantity as quantity')->get();
  foreach($rows as $row)$row->quantity=(float)$row->quantity;
  $ids=$ids->merge($rows->pluck('catalog_id')->filter())->unique()->values();
  $stock=DB::query()->fromSub((new StockController())->totals($u),'s')->whereIn('catalog_id',$ids)->when($point,fn($q)=>$q->where('point_id',$point))->groupBy('catalog_id')->selectRaw('catalog_id,sum(balance) as balance')->pluck('balance','catalog_id');
  $balances=[];foreach((clone $catalog)->whereIn('id',$ids)->pluck('id') as $id)$balances[$id]=(float)($stock[$id]??0);
  return response()->json(['expected'=>$rows,'balances'=>(object)$balances])->header('Cache-Control','private, no-store');
 }
 public function show(Request $r,Access $a,int $id){$u=$this->owner($r,$a);$sale=$this->sales($u)->where('id',$id)->first();abort_unless($sale,404);$items=DB::table('crm_shop_sale_items')->where('sale_id',$id)->orderBy('id')->get();return response()->view('crm-shop-sale-detail',['sale'=>$sale,'invoice'=>$sale->invoice_id?DB::table('crm_invoices')->where('user_id',$u)->where('id',$sale->invoice_id)->first():null,'invoicePaid'=>$sale->invoice_id?DB::table('crm_invoice_payments')->where('invoice_id',$sale->invoice_id)->sum('amount'):0,'items'=>$items,'returns'=>$this->sales($u)->where('return_of_id',$id)->get(),'returned'=>DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$u)->where('s.return_of_id',$id)->groupBy('i.return_of_item_id')->selectRaw('i.return_of_item_id,SUM(-i.quantity) as qty')->pluck('qty','i.return_of_item_id'),'timezone'=>$a->settings($r->user())['timezone']])->header('Cache-Control','private, no-store');}
 public function save(Request $r,Access $a){$u=$this->owner($r,$a);$d=$r->validate(['sale_date'=>'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.now($a->settings($r->user())['timezone'])->toDateString(),'request_key'=>'required|uuid','point_id'=>'required|integer','payment'=>'required|in:cash,card,transfer,debt,partial','client_id'=>'nullable|integer','client_name'=>'nullable|string|max:160','client_phone'=>'nullable|string|max:80','due_date'=>'nullable|date_format:Y-m-d','partial_method'=>'nullable|in:cash,card,transfer','received'=>'nullable|numeric|decimal:0,2|min:0|max:999999999999','items'=>'required|array|min:1|max:100','items.*.catalog_id'=>'nullable|integer','items.*.kind'=>'nullable|in:product,service','items.*.name'=>'nullable|string|max:240','items.*.remember'=>'nullable|boolean','items.*.update_price'=>'nullable|boolean','items.*.quantity'=>'required|numeric|decimal:0,3|min:0.001|max:99999','items.*.service_cost'=>'nullable|numeric|decimal:0,2|min:0|max:999999999','items.*.opening_qty'=>'nullable|numeric|decimal:0,3|min:0.001|max:999999','items.*.opening_cost'=>'nullable|numeric|decimal:0,4|min:0|max:9999999','items.*.price'=>'required|numeric|decimal:0,2|min:0|max:9999999']);$hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));return DB::transaction(function()use($r,$a,$u,$d,$hash){User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$old=$this->sales($u)->where('request_key',$d['request_key'])->first();if($old){abort_unless(hash_equals($old->request_hash,$hash),409);return response()->json(['id'=>$old->id,'number'=>$old->number]);}$point=DB::table('crm_shop_directories')->where('user_id',$u)->where('kind','point')->where('active',true)->where('id',$d['point_id'])->first();abort_unless($point,422);$currency=$a->settings($r->user())['currency'];$total=0;$lines=[];foreach($d['items'] as $i=>$l){$c=null;if(!empty($l['catalog_id'])){$c=DB::table('crm_catalog_items')->where('user_id',$u)->whereIn('kind',['product','service'])->whereNull('archived_at')->where('currency',$currency)->where('id',$l['catalog_id'])->first();abort_unless($c,422);}$kind=$c->kind??($l['kind']??'product');$name=$c->name??trim($l['name']??'');if($name==='')throw ValidationException::withMessages(["items.$i.name"=>'Укажите название товара.']);$opening=isset($l['opening_qty'])||isset($l['opening_cost']);if($opening){
 if($c||$kind!=='product'||!($l['remember']??false)||!isset($l['opening_qty'],$l['opening_cost'])||$l['opening_qty']<$l['quantity']||$d['sale_date']!==now($a->settings($r->user())['timezone'])->toDateString())throw ValidationException::withMessages(["items.$i.opening_qty"=>'Начальный остаток и себестоимость обязательны для нового товара; остаток не меньше продажи, дата — сегодня.']);
 if(DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->whereRaw('LOWER(name) = ?',[mb_strtolower($name)])->exists())throw ValidationException::withMessages(["items.$i.name"=>'Товар уже существует. Выберите его из каталога.']);
 }if(!$c&&($l['remember']??false)){$c=$this->remember($u,$name,$currency,$l['price'],$kind);if(!$c)throw ValidationException::withMessages(["items.$i.name"=>'Конфликт названия в каталоге. Выберите существующий товар или отключите сохранение.']);}if($opening){$openingKey=(string)\Illuminate\Support\Str::uuid();$at=now()->format('Y-m-d H:i:s');
 DB::table('crm_shop_stock_counts')->insert(['user_id'=>$u,'point_id'=>$point->id,'catalog_id'=>$c->id,'quantity'=>$l['opening_qty'],'balance_before'=>0,'delta'=>$l['opening_qty'],'request_key'=>$openingKey,'created_at'=>$at]);
 DB::table('crm_shop_stock_valuations')->insert(['user_id'=>$u,'point_id'=>$point->id,'catalog_id'=>$c->id,'quantity'=>$l['opening_qty'],'unit_cost'=>$l['opening_cost'],'currency'=>$currency,'reason'=>'Начальный остаток при продаже','request_key'=>$openingKey,'created_at'=>$at]);
 }if($c&&!empty($l['catalog_id'])&&($l['update_price']??false)&&(int)round($c->price*100)!==(int)round($l['price']*100)){DB::table('crm_catalog_items')->where('id',$c->id)->where('user_id',$u)->update(['price'=>$l['price'],'version'=>DB::raw('version+1'),'updated_at'=>now()]);DB::table('crm_catalog_price_history')->insert(['user_id'=>$u,'item_id'=>$c->id,'old_price'=>$c->price,'old_currency'=>$currency,'new_price'=>$l['price'],'new_currency'=>$currency,'created_at'=>now()]);DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'catalog.saved','details'=>json_encode(['item_id'=>$c->id]),'created_at'=>now()]);}$net=intdiv((int)round($l['quantity']*1000)*(int)round($l['price']*100)+500,1000);$total+=$net;$lines[]=['catalog_id'=>$c->id??null,'kind'=>$kind,'name'=>$name,'sku'=>$c->sku??null,'unit'=>$c->unit??($kind==='service'?'усл.':'шт.'),'quantity'=>$l['quantity'],'price'=>$l['price'],'total'=>self::money($net)];} $received=$d['payment']==='cash'?(int)round(($d['received']??0)*100):null;if($received!==null&&($received<$total||!isset($d['received'])))throw ValidationException::withMessages(['received'=>'Недостаточно наличных.']);// Snapshot before inserting the sale; repeated catalog lines share available stock.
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
$invoiceId=null;$clientId=null;$initial=0;
if(in_array($d['payment'],['debt','partial'],true)){
 $initial=$d['payment']==='partial'?(int)round(($d['received']??0)*100):0;
 if($total<=0||($d['payment']==='partial'&&($initial<=0||$initial>=$total||empty($d['partial_method'])))||($d['payment']==='debt'&&!empty($d['received'])))throw ValidationException::withMessages(['received'=>'Укажите корректную частичную оплату или продажу без оплаты.']);
 if(!empty($d['due_date'])&&$d['due_date']<$d['sale_date'])throw ValidationException::withMessages(['due_date'=>'Срок не может быть раньше продажи.']);
 $clients=DB::table('crm_clients')->where('user_id',$u);
 if(!empty($d['client_id'])){$client=(clone $clients)->whereNull('archived_at')->where('id',$d['client_id'])->first();abort_unless($client,422);$clientId=$client->id;}
 else{$name=trim($d['client_name']??'');$phone=trim($d['client_phone']??'');if($name==='')throw ValidationException::withMessages(['client_name'=>'Выберите или создайте клиента.']);
 $digits=preg_replace('/\D/','',$phone);if($phone!==''&&strlen($digits)<5)throw ValidationException::withMessages(['client_phone'=>'Проверьте телефон.']);
 if($digits!==''&&(clone $clients)->get(['phone','extra_phone'])->contains(fn($c)=>in_array($digits,[preg_replace('/\D/','',$c->phone??''),preg_replace('/\D/','',$c->extra_phone??'')],true)))throw ValidationException::withMessages(['client_phone'=>'Клиент с таким телефоном уже существует.']);
 $clientId=$clients->insertGetId(['user_id'=>$u,'name'=>$name,'phone'=>$phone?:null,'type'=>'person','created_at'=>now(),'updated_at'=>now()]);}
 $received=$initial;
}
$seq=(int)$this->sales($u)->max('sequence')+1;$prefix=DB::table('crm_shop_settings')->where('user_id',$u)->value('sale_prefix')??'SALE';$number=$prefix.'-'.str_pad((string)$seq,6,'0',STR_PAD_LEFT);if($clientId){$invoiceId=DB::table('crm_invoices')->insertGetId(['user_id'=>$u,'client_id'=>$clientId,'title'=>'Продажа '.$number,'amount'=>self::money($total),'currency'=>$currency,'due_date'=>$d['due_date']??null,'created_at'=>now(),'updated_at'=>now()]);if($initial>0)DB::table('crm_invoice_payments')->insert(['invoice_id'=>$invoiceId,'amount'=>self::money($initial),'paid_date'=>$d['sale_date'],'request_key'=>$d['request_key'],'method'=>$d['partial_method'],'created_at'=>now(),'updated_at'=>now()]);}
$id=DB::table('crm_shop_sales')->insertGetId(['user_id'=>$u,'sale_date'=>$d['sale_date'],'point_id'=>$point->id,'point_name'=>$point->name,'sequence'=>$seq,'number'=>$number,'request_key'=>$d['request_key'],'request_hash'=>$hash,'currency'=>$currency,'payment'=>$d['payment'],'invoice_id'=>$invoiceId,'total'=>self::money($total),'received'=>$received===null?null:self::money($received),'created_at'=>now(),'updated_at'=>now()]);foreach($lines as $l)DB::table('crm_shop_sale_items')->insert($l+['sale_id'=>$id]);return response()->json(['id'=>$id,'number'=>$number],201);});}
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
