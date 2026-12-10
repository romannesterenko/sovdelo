<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class CatalogController {
 private function owner(Request $r): int {abort_unless(app(Access::class)->enabled($r->user()),404);return $r->user()->id;}
 private function items(int $u){return DB::table('crm_catalog_items')->where('user_id',$u);}
 public function index(Request $r){
  $u=$this->owner($r);$r->validate(['q'=>'nullable|string|max:120','kind'=>'nullable|in:product,service','archive'=>'nullable|in:0,1','edit'=>'nullable|integer|min:1']);
  $q=$this->items($u);$r->boolean('archive')?$q->whereNotNull('archived_at'):$q->whereNull('archived_at');
  if($r->filled('kind'))$q->where('kind',$r->query('kind'));
  if($r->filled('q')){$term='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],mb_strtolower($r->query('q'))).'%';$q->where(function($q)use($term){$q->whereRaw('LOWER(name) LIKE ?',[$term])->orWhereRaw('LOWER(sku) LIKE ?',[$term])->orWhereRaw('LOWER(category) LIKE ?',[$term])->orWhereRaw('barcode LIKE ?',[$term]);});}
  $edit=$r->filled('edit')?$this->items($u)->where('id',$r->query('edit'))->first():null;if($r->filled('edit'))abort_unless($edit,404);
  return view('crm-catalog',['items'=>$q->orderBy('name')->orderBy('id')->paginate(25)->withQueryString(),'edit'=>$edit,'priceHistory'=>$edit?DB::table('crm_catalog_price_history')->where('user_id',$u)->where('item_id',$edit->id)->orderByDesc('id')->limit(50)->get():collect(),'currency'=>app(Access::class)->settings($r->user())['currency']]);
 }
 public function save(Request $r,?int $id=null){
  $u=$this->owner($r);$data=$r->validate(['name'=>'required|string|max:240','kind'=>'required|in:product,service','sku'=>'nullable|string|max:80','barcode'=>'nullable|string|max:64|regex:/^[0-9]+$/','category'=>'nullable|string|max:120','unit'=>'required|string|max:40','price'=>'required|numeric|min:0|max:999999999999.99|decimal:0,2','currency'=>'required|in:RUB,USD,EUR,CNY,KZT,UAH,BYN','description'=>'nullable|string|max:20000','version'=>$id?'required|integer|min:1':'nullable']);
  $id=DB::transaction(function()use($u,$id,$data){\App\Models\User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$v=$data['version']??null;unset($data['version']);if(array_key_exists('barcode',$data)&&$data['barcode']!==null){$duplicate=$this->items($u)->where('barcode',$data['barcode']);if($id)$duplicate->where('id','!=',$id);if($duplicate->exists())throw \Illuminate\Validation\ValidationException::withMessages(['barcode'=>'Этот штрихкод уже используется в каталоге (включая архив).']);}if($id){$row=$this->items($u)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless((int)$row->version===(int)$v&&!$row->archived_at,409);$this->items($u)->where('id',$id)->update($data+['version'=>$row->version+1,'updated_at'=>now()]);if((int)round((float)$row->price*100)!==(int)round((float)$data['price']*100)||$row->currency!==$data['currency']){$this->recordPrice($u,$id,$row->price,$row->currency,$data['price'],$data['currency']);}}else{$id=$this->items($u)->insertGetId($data+['user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]);$this->recordPrice($u,$id,null,null,$data['price'],$data['currency']);}$this->audit($u,'catalog.saved',$id);return $id;});
  return redirect('/crm/catalog?edit='.$id);
 }
 public function archive(Request $r,int $id){$u=$this->owner($r);$d=$r->validate(['version'=>'required|integer|min:1','archive'=>'required|boolean']);DB::transaction(function()use($u,$id,$d){\App\Models\User::query()->whereKey($u)->lockForUpdate()->firstOrFail();$row=$this->items($u)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless((int)$row->version===(int)$d['version'],409);$this->items($u)->where('id',$id)->update(['archived_at'=>$d['archive']?now():null,'version'=>$row->version+1,'updated_at'=>now()]);$this->audit($u,$d['archive']?'catalog.archived':'catalog.restored',$id);});return redirect('/crm/catalog?archive='.(int)$d['archive']);}
 private function recordPrice(int $u,int $id,$oldPrice,?string $oldCurrency,$price,string $currency):void {
  DB::table('crm_catalog_price_history')->insert(['user_id'=>$u,'item_id'=>$id,'old_price'=>$oldPrice,'old_currency'=>$oldCurrency,'new_price'=>$price,'new_currency'=>$currency,'created_at'=>now()]);
 }
 private function audit(int $u,string $event,int $id):void{DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>$event,'details'=>json_encode(['item_id'=>$id]),'created_at'=>now()]);}
}
