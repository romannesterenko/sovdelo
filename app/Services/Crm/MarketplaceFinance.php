<?php
namespace App\Services\Crm;
use Illuminate\Support\Facades\DB;
final class MarketplaceFinance {
 public static function payments(int $uid,string $start,string $end,string $timezone,array $kinds=['customer_payment']) {
  $from=\Carbon\CarbonImmutable::parse($start,$timezone)->startOfDay()->utc();
  $until=\Carbon\CarbonImmutable::parse($end,$timezone)->addDay()->startOfDay()->utc();
  return DB::table('crm_marketplace_order_payments as p')->join('crm_marketplace_orders as o','o.id','=','p.order_id')->where('o.user_id',$uid)->whereIn('p.kind',$kinds)->where('p.paid_at','>=',$from)->where('p.paid_at','<',$until);
 }
 public static function summary(int $uid,string $start,string $end,string $timezone) {
  $cost=DB::table('crm_marketplace_order_items')->groupBy('order_id')->selectRaw('order_id, SUM(actual_unit_price * quantity) AS cost, SUM(CASE WHEN actual_unit_price IS NULL OR cancelled_quantity > 0 THEN 1 ELSE 0 END) AS uncertain, SUM(quantity-issued_quantity) AS remaining');
  $paid=DB::table('crm_marketplace_order_payments')->where('kind','customer_payment')->groupBy('order_id')->selectRaw('order_id, SUM(amount) AS paid');
  $from=\Carbon\CarbonImmutable::parse($start,$timezone)->startOfDay()->utc();
  $until=\Carbon\CarbonImmutable::parse($end,$timezone)->addDay()->startOfDay()->utc();
  return DB::table('crm_marketplace_orders as o')->joinSub($cost,'c','c.order_id','=','o.id')->leftJoinSub($paid,'p','p.order_id','=','o.id')->where('o.user_id',$uid)->where('o.created_at','>=',$from)->where('o.created_at','<',$until)->groupBy('o.currency')->selectRaw('o.currency, SUM(o.agreed_total) AS revenue, SUM(COALESCE(p.paid,0)) AS paid, SUM(CASE WHEN o.agreed_total>COALESCE(p.paid,0) THEN o.agreed_total-COALESCE(p.paid,0) ELSE 0 END) AS debt, SUM(CASE WHEN c.uncertain=0 AND c.remaining>0 THEN o.agreed_total-c.cost-o.extra_cost ELSE 0 END) AS expected, SUM(CASE WHEN c.uncertain>0 OR c.remaining=0 THEN 1 ELSE 0 END) AS excluded')->get();
 }
 public static function realized(int $uid,string $start,string $end,string $timezone) {
  $from=\Carbon\CarbonImmutable::parse($start,$timezone)->startOfDay()->utc();
  $until=\Carbon\CarbonImmutable::parse($end,$timezone)->addDay()->startOfDay()->utc();
  $weights=DB::table('crm_marketplace_order_items')->groupBy('order_id')->selectRaw('order_id, SUM(regular_unit_price * quantity) AS weight, SUM(CASE WHEN regular_unit_price IS NULL OR actual_unit_price IS NULL OR cancelled_quantity > 0 THEN 1 ELSE 0 END) AS uncertain');
  $valid='w.uncertain=0 AND w.weight>0';
  $share='i.regular_unit_price * e.quantity / NULLIF(w.weight,0)';
  return DB::table('crm_marketplace_item_events as e')->join('crm_marketplace_order_items as i','i.id','=','e.item_id')->join('crm_marketplace_orders as o','o.id','=','i.order_id')->joinSub($weights,'w','w.order_id','=','o.id')->where('o.user_id',$uid)->where('e.kind','issued')->where('e.occurred_at','>=',$from)->where('e.occurred_at','<',$until)->groupBy('o.currency')->selectRaw("o.currency, SUM(e.quantity) AS issued, SUM(CASE WHEN $valid THEN o.agreed_total * ($share) ELSE 0 END) AS revenue, SUM(CASE WHEN $valid THEN i.actual_unit_price * e.quantity + o.extra_cost * ($share) ELSE 0 END) AS cost, SUM(CASE WHEN $valid THEN 0 ELSE e.quantity END) AS unknown_quantity")->get();
 }

}
