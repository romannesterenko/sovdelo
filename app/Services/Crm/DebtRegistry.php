<?php
namespace App\Services\Crm;
use Illuminate\Support\Facades\DB;
final class DebtRegistry {
 public static function query(int $u) {
  $paid=DB::table('crm_invoice_payments')->selectRaw('invoice_id,SUM(amount) AS paid')->groupBy('invoice_id');
  $invoices=DB::table('crm_invoices as i')->where('i.user_id',$u)->whereNull('i.cancelled_at')->leftJoinSub($paid,'p','p.invoice_id','=','i.id')->leftJoin('crm_deals as d',fn($j)=>$j->on('d.id','=','i.deal_id')->on('d.user_id','=','i.user_id'))->leftJoin('crm_shop_sales as s',fn($j)=>$j->on('s.invoice_id','=','i.id')->on('s.user_id','=','i.user_id'))->leftJoin('crm_clients as c',fn($j)=>$j->on('c.id','=',DB::raw('COALESCE(i.client_id,d.client_id)'))->on('c.user_id','=','i.user_id'))->whereNull('s.cancelled_at')->selectRaw("i.id,i.title,i.currency,i.amount,COALESCE(p.paid,0) AS paid,i.due_date,c.id AS client_id,c.name AS client_name,c.phone,CASE WHEN s.id IS NULL THEN 'invoice' ELSE 'shop' END AS source,'invoice' AS stage");
  $mpPaid=DB::table('crm_marketplace_order_payments')->where('kind','customer_payment')->selectRaw('order_id,SUM(amount) AS paid')->groupBy('order_id');
  $mp=DB::table('crm_marketplace_orders as o')->where('o.user_id',$u)->leftJoinSub($mpPaid,'p','p.order_id','=','o.id')->leftJoin('crm_clients as c',fn($j)=>$j->on('c.id','=','o.client_id')->on('c.user_id','=','o.user_id'))->selectRaw("o.id,CONCAT('Заказ MP-',o.id) AS title,o.currency,o.agreed_total AS amount,COALESCE(p.paid,0) AS paid,CAST(NULL AS date) AS due_date,c.id AS client_id,c.name AS client_name,c.phone,'marketplace' AS source,CASE WHEN EXISTS (SELECT 1 FROM crm_marketplace_order_items x WHERE x.order_id=o.id AND x.issued_quantity>0) THEN CASE WHEN EXISTS (SELECT 1 FROM crm_marketplace_order_items x WHERE x.order_id=o.id AND x.issued_quantity<x.quantity-x.cancelled_quantity) THEN 'partial' ELSE 'issued' END ELSE 'pending' END AS stage");
  return DB::query()->fromSub($invoices->unionAll($mp),'debts');
 }
 public static function balances(int $u, ?int $client=null) {
 $q=self::query($u)->whereRaw('amount>paid'); if($client!==null)$q->where('client_id',$client);
 return $q->selectRaw("client_id,currency,source,SUM(amount-paid) AS balance,COUNT(*) AS documents")->groupBy('client_id','currency','source')->get();
 }
}
