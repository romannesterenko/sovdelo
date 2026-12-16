<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class ShopController {
 private const KINDS=['point'=>'Торговые точки','payment'=>'Способы оплаты','channel'=>'Каналы продаж','delivery'=>'Способы доставки'];
 private function owner(Request $request, Access $access): int {
  abort_unless($access->enabled($request->user()) && $access->settings($request->user())['shop_enabled'],404);
  return $request->user()->id;
 }
 public function index(Request $request, Access $access) {
  $uid=$this->owner($request,$access);
  $settings=$access->settings($request->user());
  $today=now($settings['timezone'])->toDateString();
  $base=DB::table('crm_shop_sales')->where('user_id',$uid)->where('sale_date',$today)->whereNull('cancelled_at');
  $kindStats=DB::table('crm_shop_sale_items as i')->joinSub((clone $base)->whereNull('cancelled_at')->select('id','currency'),'s',fn($join)=>$join->on('s.id','=','i.sale_id'))->selectRaw('s.currency, i.kind, SUM(i.total) as revenue')->groupBy('s.currency','i.kind')->get()->groupBy('currency');
  $stats=(clone $base)->selectRaw('currency, payment, SUM(CASE WHEN return_of_id IS NULL THEN 1 ELSE 0 END) as count, SUM(total) as revenue')->groupBy('currency','payment')->get()->groupBy('currency');
  $recent=(clone $base)->orderByDesc('id')->limit(5)->get();
  $contents=DB::table('crm_shop_sale_items')->whereIn('sale_id',$recent->pluck('id'))->orderBy('id')->get()->groupBy('sale_id');
  $hasPoint=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind','point')->where('active',true)->exists();
  return response()->view('crm-shop',compact('today','stats','kindStats','recent','hasPoint','contents'))->header('Cache-Control','private, no-store');
 }
 public function settings(Request $request, Access $access) {
  $uid=$this->owner($request,$access);
  $kind=$request->query('section','point');
  abort_unless(is_string($kind) && (isset(self::KINDS[$kind]) || $kind==='numbering'),404);
  $rows=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind',$kind)->orderByDesc('active')->orderBy('name')->get();
  $prefixes=DB::table('crm_shop_settings')->where('user_id',$uid)->first() ?? (object)['sale_prefix'=>'SALE','order_prefix'=>'ORD','purchase_prefix'=>'PUR'];
  return response()->view('crm-shop-settings',['kinds'=>self::KINDS,'kind'=>$kind,'rows'=>$rows,'prefixes'=>$prefixes,'currency'=>$access->settings($request->user())['currency']])->header('Cache-Control','private, no-store');
 }
 public function save(Request $request, Access $access, string $kind, ?int $id=null) {
  $uid=$this->owner($request,$access); abort_unless(isset(self::KINDS[$kind]),404);
  return DB::transaction(function() use($request,$uid,$kind,$id){
   User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();
   $query=DB::table('crm_shop_directories')->where('user_id',$uid)->where('kind',$kind);
   $row=$id===null?null:(clone $query)->where('id',$id)->first(); abort_if($id!==null && !$row,404);
   $unique=Rule::unique('crm_shop_directories','name')->where(fn($q)=>$q->where('user_id',$uid)->where('kind',$kind));
   if($row) $unique->ignore($row->id);
   $data=$request->validate(['name'=>['required','string','max:120',$unique],'address'=>'nullable|string|max:255','contact'=>'nullable|string|max:160','active'=>'required|boolean','version'=>$row?'required|integer|min:1':'prohibited']);
   if($row) abort_unless((int)$data['version']===(int)$row->version,409);
   $values=['name'=>$data['name'],'address'=>$kind==='point'?($data['address']??null):null,'contact'=>$kind==='point'?($data['contact']??null):null,'active'=>(bool)$data['active'],'updated_at'=>now()];
   if($row) (clone $query)->where('id',$id)->update($values+['version'=>$row->version+1]);
   else $id=DB::table('crm_shop_directories')->insertGetId($values+['user_id'=>$uid,'kind'=>$kind,'created_at'=>now()]);
   return $request->expectsJson()?response()->json((clone $query)->where('id',$id)->first(),$row?200:201):redirect('/crm/shop/settings?section='.$kind)->with('shop_saved',true);
  });
 }
 public function numbering(Request $request, Access $access) {
  $uid=$this->owner($request,$access);
  $data=$request->validate(['sale_prefix'=>'required|alpha_dash:ascii|max:12','order_prefix'=>'required|alpha_dash:ascii|max:12','purchase_prefix'=>'required|alpha_dash:ascii|max:12']);
  DB::table('crm_shop_settings')->upsert([$data+['user_id'=>$uid,'created_at'=>now(),'updated_at'=>now()]],['user_id'],array_merge(array_keys($data),['updated_at']));
  return $request->expectsJson()?response()->json($data):redirect('/crm/shop/settings?section=numbering')->with('shop_saved',true);
 }
}
