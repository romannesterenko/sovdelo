<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DebtsController {
 public function index(Request $r, Access $access) {
  abort_unless($access->enabled($r->user()),404);
  $u=$r->user()->id; $settings=$access->settings($r->user());
  $d=$r->validate(['client'=>'nullable|integer|min:1','q'=>'nullable|string|max:160','source'=>'nullable|in:invoice,shop,marketplace','state'=>'nullable|in:open,closed,all']);
  $base=\App\Services\Crm\DebtRegistry::query($u);
  $today=now($settings['timezone'])->toDateString();
  $totals=(clone $base)->whereRaw('amount>paid')->selectRaw("currency,SUM(amount-paid) AS balance,SUM(CASE WHEN due_date < ? THEN amount-paid ELSE 0 END) AS overdue,SUM(CASE WHEN stage IN ('pending','partial') THEN amount-paid ELSE 0 END) AS pending",[$today])->groupBy('currency')->get();
  if(!empty($d['client'])){abort_unless(DB::table('crm_clients')->where('user_id',$u)->where('id',$d['client'])->exists(),404);$base->where('client_id',$d['client']);}
  $q=trim($d['q']??''); if($q!=='')$base->where(fn($w)=>$w->whereRaw('LOWER(client_name) LIKE ?',['%'.mb_strtolower($q).'%'])->orWhere('phone','like','%'.$q.'%')->orWhereRaw('LOWER(title) LIKE ?',['%'.mb_strtolower($q).'%']));
  if(!empty($d['source']))$base->where('source',$d['source']);
  $state=$d['state']??'open'; if($state==='open')$base->whereRaw('amount>paid'); elseif($state==='closed')$base->whereRaw('amount<=paid');
  $groups=(clone $base)->whereRaw('amount>paid')->selectRaw('client_id,client_name,phone,currency,SUM(amount-paid) AS balance,COUNT(*) AS documents')->groupBy('client_id','client_name','phone','currency')->orderBy('client_name')->paginate(30,['*'],'clients_page')->withQueryString();
  $rows=$base->orderBy('client_name')->orderBy('source')->orderByDesc('id')->paginate(30)->withQueryString();
  $overlap=DB::table('crm_invoices as i')->where('i.user_id',$u)->whereNull('i.cancelled_at')->whereExists(fn($q)=>$q->selectRaw('1')->from('crm_marketplace_orders as o')->whereColumn('o.user_id','i.user_id')->whereColumn('o.deal_id','i.deal_id'))->count();
  return view('crm-debts',compact('overlap','groups','rows','totals','today','q','state','settings'));
 }
}
