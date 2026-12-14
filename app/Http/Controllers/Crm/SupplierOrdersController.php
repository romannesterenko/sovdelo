<?php
namespace App\Http\Controllers\Crm;
use App\Models\User;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class SupplierOrdersController {
 private function owner(Request $r,Access $a):int {abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);return $r->user()->id;}
 private function orders(int $u){return DB::table('crm_shop_supplier_orders')->where('user_id',$u);}
 private function needs(int $u){return DB::table('crm_shop_needs')->where('user_id',$u);}
 public function index(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['q'=>'nullable|string|max:160']);$q=$this->orders($u);
  if(!empty($d['q'])){$term='%'.$d['q'].'%';$q->where(fn($q)=>$q->whereRaw('LOWER(supplier_name) LIKE LOWER(?)',[$term])->orWhereRaw('LOWER(external_number) LIKE LOWER(?)',[$term]));}
  $orders=$q->orderByDesc('id')->paginate(30)->withQueryString();
  $items=$this->needs($u)->whereIn('supplier_order_id',$orders->pluck('id'))->get()->groupBy('supplier_order_id');
  $available=$this->needs($u)->whereNull('supplier_order_id')->whereIn('status',['needed','ordered'])->orderByDesc('id')->get();
  $suppliers=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->orderBy('name')->get();
  return response()->view('crm-shop-supplier-orders',compact('orders','items','available','suppliers'))->header('Cache-Control','private, no-store');
 }
 public function store(Request $r,Access $a){
  $u=$this->owner($r,$a);$d=$r->validate(['request_key'=>'required|uuid','supplier_id'=>'nullable|integer','supplier_name'=>'nullable|string|max:240','external_number'=>'nullable|string|max:160','ordered_date'=>'required|date_format:Y-m-d','expected_date'=>'nullable|date_format:Y-m-d','delivery_cost'=>'nullable|numeric|decimal:0,2|min:0|max:9999999','notes'=>'nullable|string|max:4000','items'=>'required|array|min:1|max:200','items.*'=>'required|integer|distinct']);
  return DB::transaction(function()use($u,$d){
   User::query()->whereKey($u)->lockForUpdate()->firstOrFail();
   if($this->orders($u)->where('request_key',$d['request_key'])->exists())return redirect('/crm/shop/supplier-orders');
   $supplierId=$d['supplier_id']??null;$name=trim($d['supplier_name']??'');
   if($supplierId){$supplier=DB::table('crm_shop_suppliers')->where('user_id',$u)->where('active',true)->where('id',$supplierId)->first();if(!$supplier)throw ValidationException::withMessages(['supplier_id'=>'Поставщик недоступен.']);$name=$supplier->name;}
   if($name==='')throw ValidationException::withMessages(['supplier_name'=>'Укажите поставщика.']);
   $items=$this->needs($u)->whereIn('id',$d['items'])->whereNull('supplier_order_id')->whereIn('status',['needed','ordered'])->lockForUpdate()->get();
   if($items->count()!==count($d['items']))throw ValidationException::withMessages(['items'=>'Некоторые позиции недоступны или уже включены в заказ.']);
   if($items->pluck('currency')->unique()->count()!==1)throw ValidationException::withMessages(['items'=>'Выберите позиции в одной валюте.']);
   foreach($items as $item){if(($item->supplier_id && $supplierId && (int)$item->supplier_id!==(int)$supplierId)||($item->supplier_name && mb_strtolower(trim($item->supplier_name))!==mb_strtolower($name)))throw ValidationException::withMessages(['items'=>'Выбраны позиции другого поставщика.']);}
   $id=DB::table('crm_shop_supplier_orders')->insertGetId(['user_id'=>$u,'request_key'=>$d['request_key'],'supplier_id'=>$supplierId,'supplier_name'=>$name,'external_number'=>$d['external_number']??null,'currency'=>$items->first()->currency,'ordered_date'=>$d['ordered_date'],'expected_date'=>$d['expected_date']??null,'delivery_cost'=>$d['delivery_cost']??0,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
   foreach($items as $item){$this->needs($u)->where('id',$item->id)->update(['supplier_order_id'=>$id,'supplier_id'=>$supplierId??$item->supplier_id,'supplier_name'=>$name,'status'=>'ordered','ordered_at'=>$item->ordered_at??$d['ordered_date'].' 00:00:00','expected_date'=>$item->expected_date??($d['expected_date']??null),'version'=>$item->version+1,'updated_at'=>now()]);}
   return redirect('/crm/shop/supplier-orders');
  });
 }
}
