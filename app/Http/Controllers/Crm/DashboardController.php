<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DashboardController {
 public function index(Request $r){
  abort_unless(app(Access::class)->enabled($r->user()),404);
  $uid=$r->user()->id;
  $clients=DB::table('crm_clients')->where('user_id',$uid)->whereNull('archived_at');
  $clientCount=(clone $clients)->count();
  $taskCount=DB::table('crm_client_tasks')->whereIn('client_id',(clone $clients)->select('id'))->whereIn('target_id',LinksController::targets($uid,'tasks')->select('id'))->distinct()->count('target_id');
  $pipelines=DB::table('crm_pipelines')->where('user_id',$uid)->orderBy('id')->get();
  $selected=$r->validate(['pipeline'=>'nullable|integer|min:1'])['pipeline']??$pipelines->first()?->id;
  $pipeline=$pipelines->firstWhere('id',$selected);abort_if($selected&&!$pipeline,404);
  $base=DB::table('crm_deals as d')->join('crm_stages as s','s.id','=','d.stage_id')->join('crm_pipelines as p','p.id','=','s.pipeline_id')->where('d.user_id',$uid)->where('p.user_id',$uid);
  $activeCount=(clone $base)->where('s.kind','open')->count();
  $sales=(clone $base)->where('s.kind','won')->groupBy('d.currency')->orderBy('d.currency')->selectRaw('d.currency, SUM(d.amount) as total')->get();
  $stages=DB::table('crm_stages as s')->leftJoin('crm_deals as d',function($j)use($uid){$j->on('d.stage_id','=','s.id')->where('d.user_id',$uid);})->where('s.pipeline_id',$pipeline?->id)->groupBy('s.id','s.name','s.color','s.position')->orderBy('s.position')->selectRaw('s.id,s.name,s.color,COUNT(d.id) as total')->get();
  $total=$stages->sum('total');
  // Creation activity, not historical revenue: no immutable closing amount exists yet.
  $start=now()->startOfDay()->subDays(13);
  $daily=(clone $base)->where('d.created_at','>=',$start)->groupByRaw('DATE(d.created_at)')->selectRaw('DATE(d.created_at) as day, COUNT(*) as total')->pluck('total','day');
  $days=collect(range(0,13))->map(function($i)use($start,$daily){$day=$start->copy()->addDays($i);return ['label'=>$day->format('d.m'),'count'=>(int)($daily[$day->toDateString()]??0)];});
  $events=DB::table('crm_audit_events')->where('user_id',$uid)->orderByDesc('id')->limit(8)->get();
  $clock=\Carbon\CarbonImmutable::now(app(Access::class)->settings($r->user())['timezone']);
  $today=$clock->toDateString();
  $activities=DB::table('crm_activities')->where('user_id',$uid)->whereNull('completed_at');
  $schedule=[];
  foreach(['overdue'=>'<','today'=>'=','upcoming'=>'>'] as $key=>$operator){
   $query=(clone $activities)->where('scheduled_date',$operator,$today);
   $schedule[$key]=['count'=>(clone $query)->count(),'rows'=>$query->orderBy('scheduled_date')->orderBy('scheduled_time')->orderBy('id')->limit(5)->get()];
  }
  $reminders=(clone $activities)->whereNotNull('reminder_minutes')->whereNotNull('scheduled_time')->where('scheduled_date','<=',$clock->addDay()->toDateString())->orderBy('scheduled_date')->orderBy('scheduled_time')->get()->filter(function($row)use($clock){return \Carbon\CarbonImmutable::parse($row->scheduled_date.' '.$row->scheduled_time,$clock->timezone)->subMinutes((int)$row->reminder_minutes)->lte($clock);});
  $schedule['reminders']=['count'=>$reminders->count(),'rows'=>$reminders->take(5)];
  // Cash basis: invoice payments are counted once, separately from manual entries.
  $monthStart=$clock->startOfMonth()->toDateString();
  $monthEnd=$clock->endOfMonth()->toDateString();
  $manual=DB::table('crm_cash_entries')->where('user_id',$uid)->whereBetween('entry_date',[$monthStart,$monthEnd])->where(function($q)use($today){$q->where('status','planned')->orWhere(function($q)use($today){$q->where('status','actual')->where('entry_date','<=',$today);});})->select('currency','kind','amount','status');
  $payments=DB::table('crm_invoice_payments as p')->join('crm_invoices as i','i.id','=','p.invoice_id')->where('i.user_id',$uid)->whereBetween('p.paid_date',[$monthStart,$today])->select('i.currency')->selectRaw("'income' AS kind, p.amount, 'actual' AS status");
  $mp=\App\Services\Crm\MarketplaceFinance::payments($uid,$monthStart,$today,$clock->timezoneName)->select('o.currency')->selectRaw("'income' AS kind, p.amount, 'actual' AS status");
  $marketplaceFinance=\App\Services\Crm\MarketplaceFinance::summary($uid,$monthStart,$today,$clock->timezoneName);
  $finance=DB::query()->fromSub($manual->unionAll($payments)->unionAll($mp),'cash')->select('currency')->selectRaw("SUM(CASE WHEN status='actual' AND kind='income' THEN amount ELSE 0 END) AS income, SUM(CASE WHEN status='actual' AND kind='expense' THEN amount ELSE 0 END) AS expense, SUM(CASE WHEN status='actual' THEN CASE WHEN kind='income' THEN amount ELSE -amount END ELSE 0 END) AS net, SUM(CASE WHEN kind='income' THEN amount ELSE -amount END) AS forecast")->groupBy('currency')->orderBy('currency')->get();
  $balances=DB::table('crm_invoices')->where('user_id',$uid)->whereNull('cancelled_at')->select('currency','due_date')->selectRaw('amount-COALESCE((SELECT SUM(amount) FROM crm_invoice_payments WHERE invoice_id=crm_invoices.id),0) AS balance');
  $financeDebts=DB::query()->fromSub($balances,'balances')->where('balance','>',0)->select('currency')->selectRaw('SUM(balance) AS outstanding, SUM(CASE WHEN due_date < ? THEN balance ELSE 0 END) AS overdue',[$today])->groupBy('currency')->orderBy('currency')->get();
  $financePeriod=$clock->format('Y-m');
  // POS revenue is separate from the cash ledger until source reconciliation exists.
  $shopRevenue=DB::table('crm_shop_sales as s')->join('crm_shop_sale_items as l','l.sale_id','=','s.id')
   ->where('s.user_id',$uid)->whereNull('s.cancelled_at')->whereBetween('s.sale_date',[$monthStart,$today])
   ->select('s.currency')->selectRaw("SUM(l.total) AS revenue, SUM(CASE WHEN l.kind='product' THEN l.total ELSE 0 END) AS products, SUM(CASE WHEN l.kind='service' THEN l.total ELSE 0 END) AS services, SUM(CASE WHEN l.cost_snapshot IS NULL THEN 1 ELSE 0 END) AS missing_count, SUM(CASE WHEN l.cost_snapshot IS NULL THEN l.total ELSE 0 END) AS missing_revenue, SUM(CASE WHEN l.cost_snapshot IS NOT NULL THEN l.total-l.cost_snapshot ELSE 0 END) AS known_profit, SUM(CASE WHEN l.cost_snapshot IS NOT NULL THEN 1 ELSE 0 END) AS known_count")
   ->groupBy('s.currency')->orderBy('s.currency')->get();
  $plannedExpenses=DB::table('crm_cash_entries')->where('user_id',$uid)->where('status','planned')->where('kind','expense')->whereBetween('entry_date',[$monthStart,$monthEnd])->orderBy('entry_date')->orderBy('id')->limit(8)->get();
  return response()->view('crm',compact('clientCount','taskCount','activeCount','sales','pipelines','pipeline','stages','total','days','events','schedule','today','finance','financeDebts','financePeriod','shopRevenue','plannedExpenses','marketplaceFinance'))->header('Cache-Control','private, no-store');
 }
}
