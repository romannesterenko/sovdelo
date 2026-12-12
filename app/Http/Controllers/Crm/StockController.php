<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class StockController {
 public function index(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $uid=$r->user()->id;
  $d=$r->validate(['point'=>'nullable|integer|min:1','q'=>'nullable|string|max:160']);
  $points=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->orderBy('name')->get();
  $point=(int)($d['point']??0);
  abort_if($point && !$points->contains('id',$point),404);
  $incoming=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$uid)->selectRaw('i.catalog_id, p.point_id, i.quantity as incoming, 0 as outgoing, i.cost as receipt_cost');
  $outgoing=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->whereNull('s.cancelled_at')->where('i.kind','product')->whereNotNull('i.catalog_id')->selectRaw('i.catalog_id, s.point_id, 0 as incoming, i.quantity as outgoing, 0 as receipt_cost');
  $movements=$incoming->unionAll($outgoing);
  $totals=DB::query()->fromSub($movements,'m')->selectRaw('catalog_id, point_id, SUM(incoming) as incoming, SUM(outgoing) as outgoing, SUM(incoming)-SUM(outgoing) as balance, SUM(receipt_cost) as receipt_cost')->groupBy('catalog_id','point_id');
  $query=DB::table('crm_catalog_items as c')->joinSub($totals,'m','m.catalog_id','=','c.id')->where('c.user_id',$uid)->where('c.kind','product')->select('c.id','c.name','c.sku','c.unit','c.currency','m.point_id','m.incoming','m.outgoing','m.balance','m.receipt_cost');
  if($point) $query->where('m.point_id',$point);
  $q=trim($d['q']??'');
  if($q!=='') $query->where(fn($b)=>$b->whereRaw('LOWER(c.name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhereRaw('LOWER(c.sku) LIKE ?',['%'.mb_strtolower($q).'%']));
  $rows=$query->orderBy('c.name')->orderBy('c.id')->orderBy('m.point_id')->paginate(50)->withQueryString();
  $unmapped=DB::table('crm_shop_sale_items as i')->join('crm_shop_sales as s','s.id','=','i.sale_id')->where('s.user_id',$uid)->whereNull('s.cancelled_at')->where('i.kind','product')->whereNull('i.catalog_id')->when($point,fn($b)=>$b->where('s.point_id',$point))->count();
  return response()->view('crm-shop-stock',compact('rows','points','point','q','unmapped'))->header('Cache-Control','private, no-store');
 }
}
