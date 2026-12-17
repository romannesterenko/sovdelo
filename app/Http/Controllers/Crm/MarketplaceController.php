<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MarketplaceController {
 public function photo(Request $request, Access $access, int $id) {
  $u=$request->user();abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $path=DB::table('crm_marketplace_order_items as i')->join('crm_marketplace_orders as o','o.id','=','i.order_id')->where('o.user_id',$u->id)->where('i.id',$id)->value('i.image_path');
  abort_unless($path&&\Illuminate\Support\Facades\Storage::disk('local')->exists($path),404);
  return \Illuminate\Support\Facades\Storage::disk('local')->response($path,null,['Content-Type'=>'image/webp','Cache-Control'=>'private, max-age=3600']);
 }
 public function index(Request $request, Access $access) {
  $user=$request->user();
  abort_unless($access->enabled($user),404);
  $settings=$access->settings($user);
  abort_unless($settings['marketplace_enabled'],404);
  $orders=DB::table('crm_marketplace_orders')->where('user_id',$user->id);
  $items=DB::table('crm_marketplace_order_items as i')->join('crm_marketplace_orders as o','o.id','=','i.order_id')->where('o.user_id',$user->id);
  $counts=$items->selectRaw('COALESCE(SUM(quantity - cancelled_quantity - arrived_quantity),0) as transit, COALESCE(SUM(arrived_quantity - received_quantity),0) as arrived, COALESCE(SUM(received_quantity - issued_quantity),0) as received, COALESCE(SUM(issued_quantity),0) as issued')->first();
  $q=trim((string)$request->query('q',''));
  $list=DB::table('crm_marketplace_orders as o')->join('crm_clients as c',function($j){$j->on('c.id','=','o.client_id')->on('c.user_id','=','o.user_id');})->where('o.user_id',$user->id)->select('o.*','c.name as client_name');
  if ($q !== '') {
   $needle='%'.mb_strtolower(mb_substr($q,0,200)).'%';
   $list->where(function($w) use ($needle){$w->whereRaw('LOWER(o.number) LIKE ?',[$needle])->orWhereRaw('LOWER(c.name) LIKE ?',[$needle])->orWhereExists(function($i) use ($needle){$i->selectRaw('1')->from('crm_marketplace_order_items as x')->whereColumn('x.order_id','o.id')->where(function($v) use ($needle){$v->whereRaw('LOWER(x.article) LIKE ?',[$needle])->orWhereRaw('LOWER(x.name) LIKE ?',[$needle]);});});});
  }
  $paidQuery=DB::table('crm_marketplace_order_payments')->where('kind','customer_payment')->selectRaw('order_id, SUM(amount) as paid')->groupBy('order_id');
  $summary=(clone $orders)->leftJoinSub($paidQuery,'p','p.order_id','=','crm_marketplace_orders.id')->selectRaw('COALESCE(SUM(agreed_total),0) as total, COALESCE(SUM(COALESCE(p.paid,0)),0) as paid, COALESCE(SUM(CASE WHEN agreed_total > COALESCE(p.paid,0) THEN agreed_total-COALESCE(p.paid,0) ELSE 0 END),0) as debt')->first();
  if ($request->filled('order')) { $request->validate(['order'=>'integer|min:1']); $list->where('o.id',$request->query('order')); }
  $filter=$request->query('payment','all');
  $list->leftJoinSub($paidQuery,'p','p.order_id','=','o.id');
  if ($filter==='unpaid') $list->whereRaw('COALESCE(p.paid,0) < o.agreed_total');
  if ($filter==='paid') $list->whereRaw('COALESCE(p.paid,0) >= o.agreed_total');
  if ($request->query('ready')==='1') $list->whereExists(function($i){$i->selectRaw('1')->from('crm_marketplace_order_items as ready')->whereColumn('ready.order_id','o.id')->whereColumn('ready.received_quantity','>','ready.issued_quantity');});
  $rows=$list->orderByDesc('o.id')->paginate(25)->withQueryString();
  $ids=$rows->pluck('id');
  $positions=DB::table('crm_marketplace_order_items')->whereIn('order_id',$ids)->orderBy('id')->get()->groupBy('order_id');
  $payments=DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->where('kind','customer_payment')->selectRaw('order_id, SUM(amount) as paid')->groupBy('order_id')->pluck('paid','order_id');
  $supplierHistory=DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->whereIn('kind',['supplier_payment','supplier_refund'])->orderByDesc('paid_at')->orderByDesc('id')->get()->groupBy('order_id');
  return response()->view('crm-marketplaces',['settings'=>$settings,'orderCount'=>$orders->count(),'counts'=>$counts,'rows'=>$rows,'positions'=>$positions,'payments'=>$payments,'supplierHistory'=>$supplierHistory,'q'=>$q,'summary'=>$summary,'filter'=>$filter,'movementHistory'=>DB::table('crm_marketplace_item_events')->whereIn('item_id',$positions->flatten()->pluck('id'))->whereIn('kind',['arrived','received','issued'])->orderByDesc('id')->get()->groupBy('item_id'),'history'=>DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->where('kind','customer_payment')->orderByDesc('id')->get()->groupBy('order_id')])->header('Cache-Control','private, no-store');
 }
 public function destroy(Request $request, Access $access, int $id) {
  $u=$request->user(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $request->validate(['confirm'=>'accepted']);
  $removed=DB::transaction(function() use ($u,$id) {
   DB::table('users')->where('id',$u->id)->lockForUpdate()->first();
   $order=DB::table('crm_marketplace_orders')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first();
   abort_unless($order,404);
   if ($order->deal_id || DB::table('crm_marketplace_order_payments')->where('order_id',$id)->exists() || DB::table('crm_marketplace_order_items')->where('order_id',$id)->where(function($q){$q->where('arrived_quantity','>',0)->orWhere('received_quantity','>',0)->orWhere('issued_quantity','>',0)->orWhere('cancelled_quantity','>',0);})->exists()) return false;
   DB::table('crm_audit_events')->insert(['user_id'=>$u->id,'event'=>'marketplace.deleted','details'=>json_encode(['order_id'=>$id,'client_id'=>$order->client_id,'agreed_total'=>$order->agreed_total,'payments'=>DB::table('crm_marketplace_order_payments')->where('order_id',$id)->get()],JSON_THROW_ON_ERROR),'created_at'=>now()]);
   DB::table('crm_marketplace_orders')->where('id',$id)->delete();
   return true;
  });
  return redirect('/crm/marketplaces')->with($removed?'mp_success':'mp_error',$removed?'Заказ удалён.':'Удаление запрещено: есть платежи, связанная сделка или движение товара.');
 }
 public function movement(Request $request, Access $access, int $id) {
  $u=$request->user(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $data=$request->validate(['kind'=>'required|in:arrived,received,issued','quantity'=>'required|integer|min:1|max:1000000','request_key'=>'required|uuid','version'=>'required|integer|min:1','allow_debt'=>'nullable|accepted']);
  $orderId=DB::transaction(function() use ($u,$id,$data) {
   DB::table('users')->where('id',$u->id)->lockForUpdate()->first();
   $order=DB::table('crm_marketplace_orders as o')->join('crm_marketplace_order_items as i','i.order_id','=','o.id')->where('o.user_id',$u->id)->where('i.id',$id)->select('o.id')->first(); abort_unless($order,404);
   DB::table('crm_marketplace_orders')->where('id',$order->id)->lockForUpdate()->first();
   $item=DB::table('crm_marketplace_order_items')->where('id',$id)->lockForUpdate()->first(); abort_unless($item,404);
   $existing=DB::table('crm_marketplace_item_events')->where('item_id',$id)->where('request_key',$data['request_key'])->first();
   if ($existing) { abort_unless($existing->kind===$data['kind'] && (int)$existing->quantity===(int)$data['quantity'],409); return $order->id; }
   if ((int)$item->version!==(int)$data['version']) throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'Позиция изменилась. Обновите страницу.']);
   $issued=(int)$item->issued_quantity; $arrived=(int)$item->arrived_quantity; $received=(int)$item->received_quantity; $active=(int)$item->quantity-(int)$item->cancelled_quantity;
   $available=$data['kind']==='arrived'?$active-$arrived:($data['kind']==='received'?$arrived-$received:$received-$issued);
   if ((int)$data['quantity']>$available) throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'Количество превышает доступный остаток для операции.']);
   if ($data['kind']==='issued') {
    $total=DB::table('crm_marketplace_orders')->where('id',$order->id)->value('agreed_total');
    $paid=DB::table('crm_marketplace_order_payments')->where('order_id',$order->id)->where('kind','customer_payment')->sum('amount');
    if (round(($total-$paid)*100)>0 && empty($data['allow_debt'])) throw \Illuminate\Validation\ValidationException::withMessages(['quantity'=>'Заказ оплачен не полностью. Подтвердите выдачу с задолженностью.']);
    $issued+=(int)$data['quantity'];
   } elseif ($data['kind']==='arrived') $arrived+=(int)$data['quantity']; else $received+=(int)$data['quantity'];
   $status=$issued===$active?'issued':($received===$active?'received':($arrived===$active?'arrived':'in_transit'));
   DB::table('crm_marketplace_order_items')->where('id',$id)->update(['arrived_quantity'=>$arrived,'received_quantity'=>$received,'issued_quantity'=>$issued,'status'=>$status,'version'=>$item->version+1,'updated_at'=>now()]);
   DB::table('crm_marketplace_item_events')->insert(['item_id'=>$id,'actor_id'=>$u->id,'kind'=>$data['kind'],'source'=>'manual','quantity'=>$data['quantity'],'request_key'=>$data['request_key'],'occurred_at'=>now(),'details'=>$data['kind']==='issued'?json_encode(['debt_confirmed'=>!empty($data['allow_debt'])],JSON_THROW_ON_ERROR):null,'created_at'=>now(),'updated_at'=>now()]);
   return $order->id;
  });
  return redirect('/crm/marketplaces?q='.urlencode((string)DB::table('crm_marketplace_orders')->where('id',$orderId)->value('number')).'#order-'.$orderId)->with('mp_success','Движение товара сохранено.')->with('mp_open_order',$orderId);
 }
 public function payment(Request $request, Access $access, int $id) {
  $u=$request->user(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $data=$request->validate(['amount'=>['required','numeric','min:0.01','max:10000000','decimal:0,2'],'method'=>'required|in:cash,card,transfer','request_key'=>'required|uuid']);
  DB::transaction(function() use ($u,$id,$data) {
   $order=DB::table('crm_marketplace_orders')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first(); abort_unless($order,404);
   $existing=DB::table('crm_marketplace_order_payments')->where('order_id',$id)->where('request_key',$data['request_key'])->first();
   if ($existing) { abort_unless($existing->kind==='customer_payment' && (int)round($existing->amount*100)===(int)round($data['amount']*100) && $existing->method===$data['method'],409); return; }
   $allowed=DB::selectOne("SELECT CASE WHEN CAST(? AS numeric)+COALESCE(SUM(amount),0)<=CAST(? AS numeric) THEN 1 ELSE 0 END AS allowed FROM crm_marketplace_order_payments WHERE order_id=? AND kind='customer_payment'",[$data['amount'],$order->agreed_total,$id]);
   if (!(int)$allowed->allowed) throw \Illuminate\Validation\ValidationException::withMessages(['amount'=>'Оплата превышает остаток заказа.']);
   DB::table('crm_marketplace_order_payments')->insert(['order_id'=>$id,'kind'=>'customer_payment','amount'=>$data['amount'],'method'=>$data['method'],'request_key'=>$data['request_key'],'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect('/crm/marketplaces?order='.$id.'#order-'.$id)->with('mp_open_order',$id)->with('mp_success','Оплата сохранена.');
 }
 public function supplierPayment(Request $request, Access $access, int $id) {
  $u=$request->user();$settings=$access->settings($u);
  abort_unless($access->enabled($u)&&$settings['marketplace_enabled'],404);
  $tz=$settings['timezone'];$today=now($tz)->toDateString();
  $d=$request->validate(['kind'=>'required|in:supplier_payment,supplier_refund','amount'=>'required|numeric|decimal:0,2|min:0.01|max:10000000','method'=>'required|in:cash,card,transfer','paid_date'=>'required|date_format:Y-m-d|before_or_equal:'.$today,'request_key'=>'required|uuid','notes'=>'required|string|max:500','confirmed'=>'required|accepted']);
  $at=\Carbon\CarbonImmutable::parse($d['paid_date'],$tz)->startOfDay()->utc();
  DB::transaction(function()use($u,$id,$d,$at){
   $order=DB::table('crm_marketplace_orders')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first();abort_unless($order,404);
   $q=DB::table('crm_marketplace_order_payments')->where('order_id',$id);
   $old=(clone $q)->where('request_key',$d['request_key'])->first();
   if($old){
    abort_unless($old->kind===$d['kind'] && (int)round($old->amount*100)===(int)round($d['amount']*100) && $old->method===$d['method'] && $old->notes===$d['notes'] && \Carbon\CarbonImmutable::parse($old->paid_at,'UTC')->equalTo($at),409);
    return;
   }
   if($d['kind']==='supplier_refund'){
    $net=fn($query)=>(int)round((clone $query)->where('kind','supplier_payment')->sum('amount')*100)-(int)round((clone $query)->where('kind','supplier_refund')->sum('amount')*100);
    $amount=(int)round($d['amount']*100);
    // A refund cannot exceed recorded payments, including at the date of the refund.
    if($amount>min($net($q),$net((clone $q)->where('paid_at','<=',$at))))throw \Illuminate\Validation\ValidationException::withMessages(['amount'=>'Возврат превышает зарегистрированные оплаты выкупа на указанную дату.']);
   }
   $paymentId=(clone $q)->insertGetId(['order_id'=>$id,'kind'=>$d['kind'],'amount'=>$d['amount'],'method'=>$d['method'],'request_key'=>$d['request_key'],'paid_at'=>$at,'notes'=>$d['notes'],'created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u->id,'event'=>'marketplace.supplier_payment','details'=>json_encode(['order_id'=>$id,'payment_id'=>$paymentId,'kind'=>$d['kind'],'amount'=>$d['amount'],'paid_date'=>$d['paid_date'],'currency'=>$order->currency],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });
  return redirect('/crm/marketplaces?order='.$id.'#order-'.$id)->with('mp_success','Фактическое движение денег записано.')->with('mp_open_order',$id);
 }

}
