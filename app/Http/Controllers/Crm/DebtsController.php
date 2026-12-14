<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DebtsController {
 public function index(Request $r, Access $access) {
  abort_unless($access->enabled($r->user()),404);
  $u=$r->user()->id; $settings=$access->settings($r->user());
  $d=$r->validate(['q'=>'nullable|string|max:160','source'=>'nullable|in:invoice,shop,marketplace','state'=>'nullable|in:open,closed,all']);
  $paid=DB::table('crm_invoice_payments')->selectRaw('invoice_id,SUM(amount) AS paid')->groupBy('invoice_id');
  $invoices=DB::table('crm_invoices as i')->where('i.user_id',$u)->leftJoinSub($paid,'p','p.invoice_id','=','i.id')->leftJoin('crm_deals as d',fn($j)=>$j->on('d.id','=','i.deal_id')->on('d.user_id','=','i.user_id'))->leftJoin('crm_shop_sales as s',fn($j)=>$j->on('s.invoice_id','=','i.id')->on('s.user_id','=','i.user_id'))->leftJoin('crm_clients as c',fn($j)=>$j->on('c.id','=',DB::raw('COALESCE(i.client_id,d.client_id)'))->on('c.user_id','=','i.user_id'))->selectRaw("i.id,i.title,i.currency,i.amount,COALESCE(p.paid,0) AS paid,i.due_date,c.id AS client_id,c.name AS client_name,c.phone,CASE WHEN s.id IS NULL THEN 'invoice' ELSE 'shop' END AS source,'invoice' AS stage");
  $mpPaid=DB::table('crm_marketplace_order_payments')->where('kind','customer_payment')->selectRaw('order_id,SUM(amount) AS paid')->groupBy('order_id');
  $mp=DB::table('crm_marketplace_orders as o')->where('o.user_id',$u)->leftJoinSub($mpPaid,'p','p.order_id','=','o.id')->leftJoin('crm_clients as c',fn($j)=>$j->on('c.id','=','o.client_id')->on('c.user_id','=','o.user_id'))->selectRaw("o.id,CONCAT('Заказ MP-',o.id) AS title,o.currency,o.agreed_total AS amount,COALESCE(p.paid,0) AS paid,CAST(NULL AS date) AS due_date,c.id AS client_id,c.name AS client_name,c.phone,'marketplace' AS source,CASE WHEN EXISTS (SELECT 1 FROM crm_marketplace_order_items x WHERE x.order_id=o.id AND x.issued_quantity>0) THEN CASE WHEN EXISTS (SELECT 1 FROM crm_marketplace_order_items x WHERE x.order_id=o.id AND x.issued_quantity<x.quantity-x.cancelled_quantity) THEN 'partial' ELSE 'issued' END ELSE 'pending' END AS stage");
  $base=DB::query()->fromSub($invoices->unionAll($mp),'debts');
  $today=now($settings['timezone'])->toDateString();
  $totals=(clone $base)->whereRaw('amount>paid')->selectRaw("currency,SUM(amount-paid) AS balance,SUM(CASE WHEN due_date < ? THEN amount-paid ELSE 0 END) AS overdue,SUM(CASE WHEN stage IN ('pending','partial') THEN amount-paid ELSE 0 END) AS pending",[$today])->groupBy('currency')->get();
  $q=trim($d['q']??''); if($q!=='')$base->where(fn($w)=>$w->whereRaw('LOWER(client_name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhere('phone','like','%'.$q.'%')->orWhereRaw('LOWER(title) LIKE ?',['%'.mb_strtolower($q).'%']));
  if(!empty($d['source']))$base->where('source',$d['source']);
  $state=$d['state']??'open'; if($state==='open')$base->whereRaw('amount>paid'); elseif($state==='closed')$base->whereRaw('amount<=paid');
  $rows=$base->orderBy('client_name')->orderBy('source')->orderByDesc('id')->paginate(30)->withQueryString();
  return view('crm-debts',compact('rows','totals','today','q','state','settings'));
 }
}
