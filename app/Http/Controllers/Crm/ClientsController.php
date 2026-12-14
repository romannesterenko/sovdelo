<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ClientsController {
 private function query(Request $r) { abort_unless(app(Access::class)->enabled($r->user()),404); return DB::table('crm_clients')->where('user_id',$r->user()->id); }
 private function tags(Request $r) {return DB::table('crm_tags')->where('user_id',$r->user()->id);}
 private function page($view,$data) { return response()->view($view,$data)->header('Cache-Control','private, no-store'); }
 public function index(Request $r) { $q=$this->query($r); $stats=['total'=>(clone $q)->count(),'person'=>(clone $q)->where('type','person')->count(),'company'=>(clone $q)->where('type','company')->count(),'active'=>(clone $q)->whereNull('archived_at')->count()]; $filters=$r->validate(['q'=>'nullable|string|max:160','type'=>'nullable|in:person,company','archive'=>'nullable|in:0,1','tag'=>'nullable|integer|min:1']); $archive=($filters['archive']??'0')==='1'; $archive?$q->whereNotNull('archived_at'):$q->whereNull('archived_at'); if(!empty($filters['type'])) $q->where('type',$filters['type']); if(!empty($filters['q'])) { $term='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$filters['q']).'%'; $q->where(function($q)use($term){foreach(['name','phone','email','extra_phone','tax_id','registration_id','contact_name','address','tags'] as $field) $q->orWhereRaw("LOWER($field) LIKE LOWER(?)",[$term]);}); } if(!empty($filters['tag'])) {$tag=$this->tags($r)->where('id',$filters['tag'])->first();abort_unless($tag,404);$q->whereIn('id',DB::table('crm_client_tags')->where('tag_id',$tag->id)->select('client_id'));} $clients=$q->orderByDesc('id')->paginate(25)->withQueryString();$tags=$this->tags($r)->orderBy('name')->get();$assigned=DB::table('crm_client_tags')->join('crm_tags','crm_tags.id','=','crm_client_tags.tag_id')->where('crm_tags.user_id',$r->user()->id)->whereIn('client_id',$clients->pluck('id'))->select('client_id','crm_tags.name','color')->get()->groupBy('client_id');return $this->page('crm-clients',compact('clients','filters','stats','tags','assigned')); }
 public function create(Request $r) { $this->query($r); return $this->page('crm-client',['client'=>null]); }
 public function show(Request $r,int $id) { $client=$this->query($r)->where('id',$id)->first(); abort_unless($client,404); $contacts=DB::table('crm_contacts')->where('client_id',$id)->orderByDesc('is_primary')->orderBy('id')->get();  $tags=$this->tags($r)->orderBy('name')->get();$selected=DB::table('crm_client_tags')->where('client_id',$id)->whereIn('tag_id',$tags->pluck('id'))->pluck('tag_id')->all();$links=[];$options=[];foreach(['tasks','projects'] as $kind){$ids=DB::table('crm_client_'.$kind)->where('client_id',$id)->pluck('target_id');$base=LinksController::targets($r->user()->id,$kind);$links[$kind]=(clone $base)->whereIn('id',$ids)->get();$options[$kind]=(clone $base)->whereNotIn('id',$ids)->orderBy($kind==='tasks'?'title':'name')->get();}$activities=DB::table('crm_activities')->where('user_id',$r->user()->id)->where('client_id',$id)->orderByDesc('scheduled_date')->orderByDesc('id')->limit(30)->get();$debts=\App\Services\Crm\DebtRegistry::balances($r->user()->id,$id);return $this->page('crm-client',compact('debts','activities','client','contacts','tags','selected','links','options')); }
 private function fields(Request $r): array { return $r->validate(['name'=>'required|string|max:160','type'=>'required|in:person,company','phone'=>'nullable|string|max:80','email'=>'nullable|email|max:254','notes'=>'nullable|string|max:10000','tax_id'=>'nullable|string|max:32','registration_id'=>'nullable|string|max:32','contact_name'=>'nullable|string|max:160','extra_phone'=>'nullable|string|max:80','address'=>'nullable|string|max:500','tags'=>'nullable|string|max:500']); }
 private function duplicates(Request $r,array $data,?int $id=null): array {
  $phone=fn($v)=>preg_replace('/[^0-9]/','',(string)$v);
  $norm=fn($v)=>mb_strtolower(trim((string)$v));
  $phones=array_filter(array_map($phone,[$data['phone']??null,$data['extra_phone']??null]));
  $email=$norm($data['email']??null); $tax=$norm($data['tax_id']??null);
  $q=$this->query($r); if($id!==null) $q->where('id','!=',$id);
  $matches=[];
  foreach($q->select('id','name','phone','extra_phone','email','tax_id','archived_at')->orderBy('id')->cursor() as $row){
   $other=array_filter(array_map($phone,[$row->phone,$row->extra_phone]));
   if(array_intersect($phones,$other)||($email!==''&&$email===$norm($row->email))||($tax!==''&&$tax===$norm($row->tax_id))){
    $matches[]=['id'=>$row->id,'name'=>$row->name,'archived'=>(bool)$row->archived_at];
    if(count($matches)>=10) break;
   }
  }
  return $matches;
 }
 private function warning(Request $r,array $data,?int $id=null) {
  $matches=$this->duplicates($r,$data,$id);
  if($matches && !$r->boolean('confirm_duplicate')) return redirect($id?'/crm/clients/'.$id:'/crm/clients/create')->withInput($r->except('confirm_duplicate'))->with('crm_duplicates',$matches);
  return null;
 }
 private function audit(Request $r,string $event,int $id): void { DB::table('crm_audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'client.'.$event,'details'=>json_encode(['client_id'=>$id],JSON_THROW_ON_ERROR),'created_at'=>now()]); }
 public function store(Request $r) { $this->query($r); $data=$this->fields($r); if($warning=$this->warning($r,$data)) return $warning; $id=DB::transaction(function()use($r,$data){$id=DB::table('crm_clients')->insertGetId($data+['user_id'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]); $this->audit($r,'created',$id); return $id;}); return redirect('/crm/clients/'.$id); }
 public function update(Request $r,int $id) { $q=$this->query($r)->where('id',$id); $data=$this->fields($r); $version=$r->validate(['version'=>'required|integer|min:1'])['version']; $row=(clone $q)->first(); abort_unless($row,404); abort_if($row->archived_at || $row->version!=$version,409); if($warning=$this->warning($r,$data,$id)) return $warning; DB::transaction(function()use($r,$q,$id,$data,$version){$row=$q->lockForUpdate()->first(); abort_unless($row,404); abort_if($row->archived_at || $row->version!=$version,409); $q->update($data+['version'=>$row->version+1,'updated_at'=>now()]); $this->audit($r,'updated',$id);}); return redirect('/crm/clients/'.$id); }
 public function destroy(Request $r,int $id) {
  $q=$this->query($r)->where('id',$id);
  $data=$r->validate(['confirm'=>'accepted','version'=>'required|integer|min:1']);
  $removed=DB::transaction(function()use($r,$q,$id,$data){
   DB::table('users')->where('id',$r->user()->id)->lockForUpdate()->first();
   $row=(clone $q)->lockForUpdate()->first(); abort_unless($row,404); abort_if($row->version!=$data['version'],409);
   foreach(['crm_invoices','crm_deliveries','crm_marketplace_orders','crm_deals','crm_activities','crm_documents','crm_client_tasks','crm_client_projects'] as $table) {
    if(DB::table($table)->where('client_id',$id)->exists()) return false;
   }
   $this->audit($r,'deleted',$id); $q->delete(); return true;
  });
  return $removed?redirect('/crm/clients')->with('client_success','Клиент удалён.'):redirect('/crm/clients/'.$id)->with('client_error','Удаление запрещено: у клиента есть связанные записи. Удалите тестовые заказы или архивируйте клиента.');
 }
 public function archive(Request $r,int $id) { $q=$this->query($r)->where('id',$id); $data=$r->validate(['version'=>'required|integer|min:1','archived'=>'required|boolean']); DB::transaction(function()use($r,$q,$id,$data){$row=$q->lockForUpdate()->first(); abort_unless($row,404); abort_if($row->version!=$data['version'],409); if((bool)$row->archived_at===(bool)$data['archived']) return; $q->update(['archived_at'=>$data['archived']?now():null,'version'=>$row->version+1,'updated_at'=>now()]); $this->audit($r,$data['archived']?'archived':'restored',$id);}); return redirect('/crm/clients/'.$id); }
}
