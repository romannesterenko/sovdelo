<?php
namespace App\Services\Crm;
use Illuminate\Support\Facades\DB;

/** Provisional moving-average valuation; never treats unknown opening stock as free. */
final class StockValuation {
 public function forProduct(int $uid,int $catalog,string $currency):array {
  $receipt=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$uid)->where('i.catalog_id',$catalog)->selectRaw("i.id, r.created_at as occurred, 'receipt' as kind,p.point_id,CAST(NULL AS BIGINT) as destination,i.quantity,i.cost,p.currency");
  $sale=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->where('i.catalog_id',$catalog)->whereNull('s.cancelled_at')->where('i.kind','product')->selectRaw("i.id,s.created_at as occurred,CASE WHEN s.return_of_id IS NULL THEN 'sale' ELSE 'receipt' END as kind,s.point_id,CAST(NULL AS BIGINT) as destination,CASE WHEN s.return_of_id IS NULL THEN i.quantity ELSE -i.quantity END as quantity,CASE WHEN s.return_of_id IS NULL THEN NULL ELSE -i.cost_snapshot END as cost,s.currency");
  $count=DB::table('crm_shop_stock_counts as c')->leftJoin('crm_shop_stock_valuations as v',function($j){$j->on('v.user_id','=','c.user_id')->on('v.request_key','=','c.request_key')->on('v.catalog_id','=','c.catalog_id')->on('v.point_id','=','c.point_id')->where('v.reason','Начальный остаток при продаже');})->where('c.user_id',$uid)->where('c.catalog_id',$catalog)->selectRaw("c.id,c.created_at as occurred,CASE WHEN v.id IS NULL THEN 'count' ELSE 'opening' END as kind,c.point_id,CAST(NULL AS BIGINT) as destination,c.delta as quantity,v.unit_cost as cost,v.currency");
  $move=DB::table('crm_shop_stock_moves')->where('user_id',$uid)->where('catalog_id',$catalog)->selectRaw("id,created_at as occurred,kind,from_point_id as point_id,to_point_id as destination,quantity,NULL as cost,NULL as currency");
  $estimate=DB::table('crm_shop_stock_valuations')->where('user_id',$uid)->where('catalog_id',$catalog)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('crm_shop_stock_counts as c')->whereColumn('c.user_id','crm_shop_stock_valuations.user_id')->whereColumn('c.request_key','crm_shop_stock_valuations.request_key')->whereColumn('c.catalog_id','crm_shop_stock_valuations.catalog_id')->whereColumn('c.point_id','crm_shop_stock_valuations.point_id')->where('crm_shop_stock_valuations.reason','Начальный остаток при продаже'))->selectRaw("id,created_at as occurred,'valuation' as kind,point_id,CAST(NULL AS BIGINT) as destination,quantity,unit_cost as cost,currency");
  $events=DB::query()->fromSub($receipt->unionAll($sale)->unionAll($count)->unionAll($move)->unionAll($estimate),'e')->orderBy('occurred')->orderBy('kind')->orderBy('id')->get();
  return self::replay($events,$currency);
 }
 public static function replay(iterable $events,string $currency):array {
  $states=[];$last=[];
  foreach($events as $e){
   $p=(int)$e->point_id;$q=(float)$e->quantity;
   $s=$states[$p]??['qty'=>0.0,'average'=>null];
   $dest=$e->destination===null?null:(int)$e->destination;
   $affected=[$p];if($dest!==null)$affected[]=$dest;
   // Different operations in the same second have no reliable cross-table ordering.
   $ambiguous=false;foreach($affected as $key){if(isset($last[$key])&&$last[$key][0]===$e->occurred&&$last[$key][1]!==$e->kind&&!($last[$key][1]==='opening'&&$e->kind==='sale'))$ambiguous=true;$last[$key]=[$e->occurred,$e->kind];}
   if($e->kind==='valuation'){
    $s['average']=abs($s['qty']-$q)<0.0005 && $q>0 && $e->currency===$currency && !$ambiguous ? (float)$e->cost : null;
   }elseif($e->kind==='opening'){
    $s=self::add($s,$q,$e->currency===$currency&&$e->cost!==null?(float)$e->cost:null);
   }elseif($e->kind==='receipt'){
    $s=self::add($s,$q,$e->currency===$currency&&$q>0&&$e->cost!==null?(float)$e->cost/$q:null);
   }elseif($e->kind==='count'){
    $s['qty']+=$q;if($q>0||$s['qty']<=0)$s['average']=null;
   }else{
    $unit=$s['qty']>=$q?$s['average']:null;
    $s['qty']-=$q;if($s['qty']<=0)$s['average']=null;
    if($e->kind==='transfer'&&$dest!==null){$states[$dest]=self::add($states[$dest]??['qty'=>0.0,'average'=>null],$q,$ambiguous?null:$unit);}
   }
   $states[$p]=$s;
   foreach($affected as $key){$states[$key]['qty']=round($states[$key]['qty'],3);if($ambiguous||$states[$key]['qty']<=0)$states[$key]['average']=null;}
  }
  return $states;
 }
 private static function add(array $s,float $q,?float $unit):array {
  $before=$s['qty'];$after=$before+$q;
  $avg=null;
  if($q>0&&$unit!==null&&$unit>=0&&$before>=0&&$after>0){if($before==0)$avg=$unit;elseif($s['average']!==null)$avg=($before*$s['average']+$q*$unit)/$after;}
  return ['qty'=>$after,'average'=>$avg];
 }
}
