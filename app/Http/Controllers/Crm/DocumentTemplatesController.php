<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DocumentTemplatesController {
 private function owner(Request $r): int {abort_unless(app(Access::class)->enabled($r->user()),404);return $r->user()->id;}
 public function index(Request $r){
  $u=$this->owner($r);$r->validate(['edit'=>'nullable|integer','archive'=>'nullable|boolean']);
  $q=DB::table('crm_document_templates')->where('user_id',$u);
  $edit=$r->filled('edit')?(clone $q)->where('id',$r->query('edit'))->first():null;
  if($r->filled('edit'))abort_unless($edit,404);
  return view('crm-document-templates',['rows'=>$q->where('archived',$r->boolean('archive'))->orderBy('title')->paginate(25)->withQueryString(),'edit'=>$edit]);
 }
 public function save(Request $r,?int $id=null){
  $u=$this->owner($r);$d=$r->validate(['title'=>'required|string|max:240','kind'=>'required|in:invoice,offer,contract,act,other','body'=>'required|string|max:50000','archived'=>'required|boolean','version'=>$id?'required|integer|min:1':'nullable']);
  DB::transaction(function()use($u,$id,$d){
   $v=$d['version']??null;unset($d['version']);$d['archived']=(bool)$d['archived'];
   if($id){$row=DB::table('crm_document_templates')->where('user_id',$u)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless((int)$row->version===(int)$v,409);DB::table('crm_document_templates')->where('user_id',$u)->where('id',$id)->update($d+['version'=>$row->version+1,'updated_at'=>now()]);}
   else $id=DB::table('crm_document_templates')->insertGetId($d+['user_id'=>$u,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>'document_template.saved','details'=>json_encode(['template_id'=>$id]),'created_at'=>now()]);
  });return redirect('/crm/documents/templates');
 }
}
