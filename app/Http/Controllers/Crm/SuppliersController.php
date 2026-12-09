<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class SuppliersController {
 private function scope(Request $r,Access $a) {
 abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
 return DB::table('crm_shop_suppliers')->where('user_id',$r->user()->id);
 }
 public function index(Request $r,Access $a) {
 $q=$this->scope($r,$a); $filters=$r->validate(['q'=>'nullable|string|max:160','status'=>'nullable|in:active,archived,all']);
 $search=$filters['q']??''; $status=$filters['status']??'active';
 if($status!=='all') $q->where('active',$status==='active');
 if($search!=='') $q->where(function($q) use($search){foreach(['name','contact','phone','email'] as $field) $q->orWhereRaw('LOWER('.$field.') LIKE LOWER(?)',['%'.$search.'%']);});
 $rows=$q->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();
 return response()->view('crm-shop-suppliers',compact('rows','search','status'))->header('Cache-Control','private, no-store');
 }
 public function show(Request $r,Access $a, int $id) {
 $supplier=$this->scope($r,$a)->where('id',$id)->first(); abort_unless($supplier,404);
 return response()->view('crm-shop-supplier',compact('supplier'))->header('Cache-Control','private, no-store');
 }
 public function save(Request $r,Access $a,?int $id=null) {
 $q=$this->scope($r,$a); $uid=$r->user()->id;
 return DB::transaction(function() use($r,$q,$uid,$id){
 User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();
 $row=$id===null?null:(clone $q)->where('id',$id)->first(); abort_if($id!==null&&!$row,404);
 $unique=Rule::unique('crm_shop_suppliers','name')->where('user_id',$uid); if($row) $unique->ignore($id);
 $rules=['name'=>['required','string','max:160',$unique],'email'=>'nullable|email|max:255','website'=>'nullable|url:http,https|max:255','notes'=>'nullable|string|max:5000','active'=>'required|boolean','version'=>$row?'required|integer|min:1':'prohibited'];
 foreach(['contact','phone','address','requisites','payment_terms','delivery_terms'] as $field) $rules[$field]='nullable|string|max:255';
 $data=$r->validate($rules); if($row) abort_unless((int)$data['version']===(int)$row->version,409); unset($data['version']);
 $data['updated_at']=now(); $data['active']=(bool)$data['active'];
 if($row) (clone $q)->where('id',$id)->update($data+['version'=>$row->version+1]);
 else $id=DB::table('crm_shop_suppliers')->insertGetId($data+['user_id'=>$uid,'created_at'=>now()]);
 return $r->expectsJson()?response()->json((clone $q)->where('id',$id)->first(),$row?200:201):redirect('/crm/shop/suppliers/'.$id)->with('shop_saved',true);
 });
 }
}
