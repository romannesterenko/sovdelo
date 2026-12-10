<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MarketplaceController {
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
  $rows=$list->orderByDesc('o.id')->paginate(25)->withQueryString();
  $ids=$rows->pluck('id');
  $positions=DB::table('crm_marketplace_order_items')->whereIn('order_id',$ids)->orderBy('id')->get()->groupBy('order_id');
  $payments=DB::table('crm_marketplace_order_payments')->whereIn('order_id',$ids)->where('kind','customer_payment')->selectRaw('order_id, SUM(amount) as paid')->groupBy('order_id')->pluck('paid','order_id');
  return response()->view('crm-marketplaces',['settings'=>$settings,'orderCount'=>$orders->count(),'counts'=>$counts,'rows'=>$rows,'positions'=>$positions,'payments'=>$payments,'q'=>$q])->header('Cache-Control','private, no-store');
 }
}
