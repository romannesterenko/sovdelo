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
  $filter=$request->query('payment','all');
  $list->leftJoinSub($paidQuery,'p','p.order_id','=','o.id');
  if ($filter==='unpaid') $list->whereRaw('COALESCE(p.paid,0) < o.agreed_total');
  if ($filter==='paid') $list->whereRaw('COALESCE(p.paid,0) >= o.agreed_total');
  $rows=$list->orderByDesc('o.id')->paginate(25)->withQueryString();
  $ids=$rows->pluck('id');
  $positions=DB::table('crm_marketplace_order_items')->whereIn('order_id',$ids)->orderBy('id')->get()->groupBy('order_id');
  $payments=DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->where('kind','customer_payment')->selectRaw('order_id, SUM(amount) as paid')->groupBy('order_id')->pluck('paid','order_id');
  return response()->view('crm-marketplaces',['settings'=>$settings,'orderCount'=>$orders->count(),'counts'=>$counts,'rows'=>$rows,'positions'=>$positions,'payments'=>$payments,'q'=>$q,'summary'=>$summary,'filter'=>$filter,'history'=>DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->where('kind','customer_payment')->orderByDesc('id')->get()->groupBy('order_id')])->header('Cache-Control','private, no-store');
 }
 public function destroy(Request $request, Access $access, int $id) {
  $u=$request->user(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $request->validate(['confirm'=>'accepted']);
  $removed=DB::transaction(function() use ($u,$id) {
   DB::table('users')->where('id',$u->id)->lockForUpdate()->first();
   $order=DB::table('crm_marketplace_orders')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first();
   abort_unless($order,404);
   if ($order->deal_id || DB::table('crm_marketplace_order_items')->where('order_id',$id)->where(function($q){$q->where('arrived_quantity','>',0)->orWhere('received_quantity','>',0)->orWhere('issued_quantity','>',0)->orWhere('cancelled_quantity','>',0);})->exists()) return false;
   DB::table('crm_audit_events')->insert(['user_id'=>$u->id,'event'=>'marketplace.deleted','details'=>json_encode(['order_id'=>$id,'client_id'=>$order->client_id,'agreed_total'=>$order->agreed_total,'payments'=>DB::table('crm_marketplace_order_payments')->where('order_id',$id)->get()],JSON_THROW_ON_ERROR),'created_at'=>now()]);
   DB::table('crm_marketplace_orders')->where('id',$id)->delete();
   return true;
  });
  return redirect('/crm/marketplaces')->with($removed?'mp_success':'mp_error',$removed?'Заказ удалён.':'Удаление запрещено: есть связанная сделка или движение товара.');
 }
 public function payment(Request $request, Access $access, int $id) {
  $u=$request->user(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $data=$request->validate(['amount'=>['required','numeric','min:0.01','max:10000000','decimal:0,2'],'method'=>'required|in:cash,card,transfer','request_key'=>'required|uuid']);
  DB::transaction(function() use ($u,$id,$data) {
   $order=DB::table('crm_marketplace_orders')->where('user_id',$u->id)->where('id',$id)->lockForUpdate()->first(); abort_unless($order,404);
   $existing=DB::table('crm_marketplace_order_payments')->where('order_id',$id)->where('request_key',$data['request_key'])->first();
   if ($existing) { abort_unless($existing->kind==='customer_payment' && (int)round($existing->amount*100)===(int)round($data['amount']*100) && $existing->method===$data['method'],409); return; }
   DB::table('crm_marketplace_order_payments')->insert(['order_id'=>$id,'kind'=>'customer_payment','amount'=>$data['amount'],'method'=>$data['method'],'request_key'=>$data['request_key'],'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect('/crm/marketplaces#order-'.$id)->with('mp_success','Оплата сохранена.');
 }
}
