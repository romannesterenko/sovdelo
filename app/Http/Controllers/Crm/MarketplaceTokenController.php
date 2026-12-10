<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MarketplaceTokenController {
 public function issue(Request $r,Access $access) {
  $u=$r->user()->fresh(); abort_unless($access->enabled($u)&&$access->settings($u)['marketplace_enabled'],404);
  $token='smp_'.bin2hex(random_bytes(32));
  DB::table('crm_marketplace_tokens')->insert(['user_id'=>$u->id,'token_hash'=>hash('sha256',$token),'auth_version'=>$u->auth_version,'expires_at'=>now()->addDays(90),'created_at'=>now(),'updated_at'=>now()]);
  return response()->json(['token'=>$token,'expires_in_days'=>90])->header('Cache-Control','no-store');
 }
 public function revoke(Request $r) {
  DB::table('crm_marketplace_tokens')->where('user_id',$r->user()->id)->delete();
  return response()->json(['revoked'=>true])->header('Cache-Control','no-store');
 }
}
