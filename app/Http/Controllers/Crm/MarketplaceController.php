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
  return response()->view('crm-marketplaces',['settings'=>$settings,'orderCount'=>$orders->count(),'counts'=>$counts])->header('Cache-Control','private, no-store');
 }
}
