<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ClientsController {
 private function query(Request $r) { abort_unless(app(Access::class)->enabled($r->user()),404); return DB::table('crm_clients')->where('user_id',$r->user()->id); }
 private function page($view,$data) { return response()->view($view,$data)->header('Cache-Control','private, no-store'); }
 public function index(Request $r) { $q=$this->query($r); $filters=$r->validate(['q'=>'nullable|string|max:160','type'=>'nullable|in:person,company','archive'=>'nullable|in:0,1']); $archive=($filters['archive']??'0')==='1'; $archive?$q->whereNotNull('archived_at'):$q->whereNull('archived_at'); if(!empty($filters['type'])) $q->where('type',$filters['type']); if(!empty($filters['q'])) { $term='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$filters['q']).'%'; $q->where(function($q)use($term){foreach(['name','phone','email'] as $field) $q->orWhereRaw("LOWER($field) LIKE LOWER(?)",[$term]);}); } return $this->page('crm-clients',['clients'=>$q->orderByDesc('id')->paginate(25)->withQueryString(),'filters'=>$filters]); }
 public function create(Request $r) { $this->query($r); return $this->page('crm-client',['client'=>null]); }
 public function show(Request $r,int $id) { $client=$this->query($r)->where('id',$id)->first(); abort_unless($client,404); return $this->page('crm-client',compact('client')); }
 private function fields(Request $r): array { return $r->validate(['name'=>'required|string|max:160','type'=>'required|in:person,company','phone'=>'nullable|string|max:80','email'=>'nullable|email|max:254','notes'=>'nullable|string|max:10000']); }
 private function audit(Request $r,string $event,int $id): void { DB::table('crm_audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'client.'.$event,'details'=>json_encode(['client_id'=>$id],JSON_THROW_ON_ERROR),'created_at'=>now()]); }
 public function store(Request $r) { $this->query($r); $data=$this->fields($r); $id=DB::transaction(function()use($r,$data){$id=DB::table('crm_clients')->insertGetId($data+['user_id'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]); $this->audit($r,'created',$id); return $id;}); return redirect('/crm/clients/'.$id); }
 public function update(Request $r,int $id) { $q=$this->query($r)->where('id',$id); $data=$this->fields($r); $version=$r->validate(['version'=>'required|integer|min:1'])['version']; DB::transaction(function()use($r,$q,$id,$data,$version){$row=$q->lockForUpdate()->first(); abort_unless($row,404); abort_if($row->archived_at || $row->version!=$version,409); $q->update($data+['version'=>$row->version+1,'updated_at'=>now()]); $this->audit($r,'updated',$id);}); return redirect('/crm/clients/'.$id); }
 public function archive(Request $r,int $id) { $q=$this->query($r)->where('id',$id); $data=$r->validate(['version'=>'required|integer|min:1','archived'=>'required|boolean']); DB::transaction(function()use($r,$q,$id,$data){$row=$q->lockForUpdate()->first(); abort_unless($row,404); abort_if($row->version!=$data['version'],409); if((bool)$row->archived_at===(bool)$data['archived']) return; $q->update(['archived_at'=>$data['archived']?now():null,'version'=>$row->version+1,'updated_at'=>now()]); $this->audit($r,$data['archived']?'archived':'restored',$id);}); return redirect('/crm/clients/'.$id); }
}
