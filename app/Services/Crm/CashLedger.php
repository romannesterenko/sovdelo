<?php
namespace App\Services\Crm;

use Illuminate\Support\Facades\DB;

/** Read-only projection of registered cash movements; no copying or double posting. */
final class CashLedger {
 public const LABELS=['manual'=>'Прочие операции','delivery'=>'Доставки','supplier'=>'Оплаты поставщикам','invoice'=>'Оплаты счетов','marketplace'=>'Оплаты клиентов маркетплейсов','marketplace_supplier'=>'Оплаты и возвраты от маркетплейсов','shop'=>'Прямые продажи и возвраты','shop_cancel'=>'Возвраты при отмене чека'];
 public static function query(int $uid,string $start,string $end,string $tz) {
  $manual=DB::table('crm_cash_entries as e')->where('e.user_id',$uid)->whereBetween('e.entry_date',[$start,$end])
   ->select('e.entry_date','e.title','e.currency','e.kind','e.amount','e.id','e.status')
   ->selectRaw("CASE WHEN e.expense_category='sale_refund' THEN 'shop_cancel' WHEN e.supplier_order_id IS NOT NULL THEN 'supplier' WHEN EXISTS (SELECT 1 FROM crm_deliveries d WHERE d.cash_entry_id=e.id AND d.user_id=e.user_id) THEN 'delivery' ELSE 'manual' END AS source,COALESCE(e.supplier_order_id,e.id) AS reference_id,CAST(NULL AS varchar) AS method");
  $paid=DB::table('crm_invoice_payments as p')->join('crm_invoices as i','i.id','=','p.invoice_id')->where('i.user_id',$uid)->whereBetween('p.paid_date',[$start,$end])
   ->selectRaw("p.paid_date AS entry_date,i.title,i.currency,'income' AS kind,p.amount,p.id,'actual' AS status,'invoice' AS source,i.id AS reference_id,p.method AS method");
  $mp=MarketplaceFinance::payments($uid,$start,$end,$tz,['customer_payment','supplier_payment','supplier_refund'])
   ->selectRaw("CAST(p.paid_at AT TIME ZONE 'UTC' AT TIME ZONE ? AS date) AS entry_date, CONCAT(CASE p.kind WHEN 'supplier_payment' THEN 'Выкуп MP-' WHEN 'supplier_refund' THEN 'Возврат от MP-' ELSE 'Оплата MP-' END,o.id) AS title,o.currency,CASE WHEN p.kind='supplier_payment' THEN 'expense' ELSE 'income' END AS kind,p.amount,p.id,'actual' AS status,CASE WHEN p.kind='customer_payment' THEN 'marketplace' ELSE 'marketplace_supplier' END AS source,o.id AS reference_id,p.method AS method",[$tz]);
  // Invoiced sales are counted via actual invoice payments, never via sale totals.
  $direct=DB::table('crm_shop_sales')->where('user_id',$uid)->whereNull('invoice_id')->whereIn('payment',['cash','card','transfer']);
  $sales=(clone $direct)->whereBetween('sale_date',[$start,$end])->where(fn($q)=>$q->whereNull('cancelled_at')->orWhereNotNull('cash_refund_date'))
   ->selectRaw("sale_date AS entry_date,CONCAT(CASE WHEN return_of_id IS NULL THEN 'Продажа ' ELSE 'Возврат ' END,number) AS title,currency,CASE WHEN return_of_id IS NULL THEN 'income' ELSE 'expense' END AS kind,ABS(total) AS amount,id,'actual' AS status,'shop' AS source,id AS reference_id,CASE WHEN return_of_id IS NULL THEN payment ELSE NULL END AS method");
  $cancel=(clone $direct)->whereNotNull('cancelled_at')->whereNull('return_of_id')->whereBetween('cash_refund_date',[$start,$end])
   ->selectRaw("cash_refund_date AS entry_date,CONCAT('Возврат при отмене ',number) AS title,currency,'expense' AS kind,ABS(total) AS amount,id,'actual' AS status,'shop_cancel' AS source,id AS reference_id,CAST(NULL AS varchar) AS method");
  return DB::query()->fromSub($manual->unionAll($paid)->unionAll($mp)->unionAll($sales)->unionAll($cancel),'cash');
 }
 public static function summary($query,string $today) {
  return (clone $query)->where(fn($q)=>$q->where('status','planned')->orWhere(fn($a)=>$a->where('status','actual')->where('entry_date','<=',$today)))
   ->select('currency')->selectRaw("SUM(CASE WHEN status='actual' AND kind='income' THEN amount ELSE 0 END) AS income, SUM(CASE WHEN status='actual' AND kind='expense' THEN amount ELSE 0 END) AS expense, SUM(CASE WHEN status='actual' THEN CASE WHEN kind='income' THEN amount ELSE -amount END ELSE 0 END) AS net, SUM(CASE WHEN kind='income' THEN amount ELSE -amount END) AS forecast")
   ->groupBy('currency')->orderBy('currency')->get();
 }
 public static function bySource($query,string $today) {
  return (clone $query)->where('status','actual')->where('entry_date','<=',$today)->select('currency','source')
   ->selectRaw("SUM(CASE WHEN kind='income' THEN amount ELSE 0 END) AS income, SUM(CASE WHEN kind='expense' THEN amount ELSE 0 END) AS expense")
   ->groupBy('currency','source')->orderBy('currency')->orderBy('source')->get();
 }
 public static function unverifiedCancellations(int $uid,string $start,string $end):int {
  return DB::table('crm_shop_sales')->where('user_id',$uid)->whereNull('invoice_id')->whereIn('payment',['cash','card','transfer'])
   ->whereNotNull('cancelled_at')->whereNull('cash_refund_date')->where('cash_void_confirmed',false)->where('total','>',0)->whereBetween('sale_date',[$start,$end])->count();
 }
}
