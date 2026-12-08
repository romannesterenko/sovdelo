<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ContactsController {
 public function save(Request $r,int $id,?int $contact=null) {
  abort_unless(app(Access::class)->enabled($r->user()),404);
  $client=DB::table('crm_clients')->where('user_id',$r->user()->id)->where('id',$id);
  abort_unless((clone $client)->exists(),404);
  $data=$r->validateWithBag('contact',['name'=>'required|string|max:160','position'=>'nullable|string|max:160','phone'=>'nullable|string|max:80','email'=>'nullable|email|max:254','extra_phone'=>'nullable|string|max:80','extra_email'=>'nullable|email|max:254','notes'=>'nullable|string|max:10000','is_primary'=>'nullable|boolean','version'=>$contact?'required|integer|min:1':'nullable|integer|min:1']);
  $version=$data['version']??null; unset($data['version']); $data['is_primary']=$r->boolean('is_primary');
  DB::transaction(function()use($r,$client,$id,$contact,$data,$version){
   $parent=$client->lockForUpdate()->first(); abort_unless($parent,404); abort_if($parent->archived_at,409);
   $q=DB::table('crm_contacts')->where('client_id',$id);
   if($contact){$row=(clone $q)->where('id',$contact)->first();abort_unless($row,404);abort_if($row->version!=$version,409);}
   if($data['is_primary']){ $others=(clone $q)->where('is_primary',true);if($contact)$others->where('id','!=',$contact);$others->update(['is_primary'=>false,'version'=>DB::raw('version + 1'),'updated_at'=>now()]); }
   if($contact){(clone $q)->where('id',$contact)->update($data+['version'=>$row->version+1,'updated_at'=>now()]);$cid=$contact;}else{$cid=DB::table('crm_contacts')->insertGetId($data+['client_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);}
   DB::table('crm_audit_events')->insert(['user_id'=>$r->user()->id,'event'=>$contact?'contact.updated':'contact.created','details'=>json_encode(['client_id'=>$id,'contact_id'=>$cid],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });
  return redirect('/crm/clients/'.$id.'#client-contacts');
 }
 public function importLegacy(Request $r,int $id) {
  abort_unless(app(Access::class)->enabled($r->user()),404);
  $data=$r->validate(['version'=>'required|integer|min:1','confirm_import'=>'accepted','copy_phone'=>'nullable|boolean','copy_extra_phone'=>'nullable|boolean','copy_email'=>'nullable|boolean']);
  $created=DB::transaction(function()use($r,$id,$data){
   $parent=DB::table('crm_clients')->where('user_id',$r->user()->id)->where('id',$id)->lockForUpdate()->first();
   abort_unless($parent,404); abort_if($parent->archived_at || $parent->version!=$data['version'],409);
   $name=trim((string)$parent->contact_name); abort_if($name==='',422);
   $q=DB::table('crm_contacts')->where('client_id',$id);
   foreach((clone $q)->get() as $row) {
    if(mb_strtolower(trim($row->name))===mb_strtolower($name)) return false;
   }
   $cid=DB::table('crm_contacts')->insertGetId(['client_id'=>$id,'name'=>$name,'phone'=>$r->boolean('copy_phone')?$parent->phone:null,'extra_phone'=>$r->boolean('copy_extra_phone')?$parent->extra_phone:null,'email'=>$r->boolean('copy_email')?$parent->email:null,'is_primary'=>!(clone $q)->where('is_primary',true)->exists(),'created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'contact.legacy_imported','details'=>json_encode(['client_id'=>$id,'contact_id'=>$cid],JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return true;
  });
  return redirect('/crm/clients/'.$id.'#client-contacts')->with('crm_contact_import',$created?'Контакт скопирован. Исходные данные сохранены.':'Контакт с таким именем уже существует. Изменений нет.');
 }
 public function delete(Request $r,int $id,int $contact) {
  abort_unless(app(Access::class)->enabled($r->user()),404);
  $data=$r->validate(['version'=>'required|integer|min:1','confirm_delete'=>'accepted']);
  DB::transaction(function()use($r,$id,$contact,$data){
   $parent=DB::table('crm_clients')->where('user_id',$r->user()->id)->where('id',$id)->lockForUpdate()->first();
   abort_unless($parent,404); abort_if($parent->archived_at,409);
   $q=DB::table('crm_contacts')->where('client_id',$id)->where('id',$contact);
   $row=$q->first(); abort_unless($row,404); abort_if($row->version!=$data['version'],409);
   $q->delete();
   DB::table('crm_audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'contact.deleted','details'=>json_encode(['client_id'=>$id,'contact_id'=>$contact],JSON_THROW_ON_ERROR),'created_at'=>now()]);
  });
  return redirect('/crm/clients/'.$id.'#client-contacts');
 }
}
