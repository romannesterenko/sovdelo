<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class LinksController {
 public static function targets(int $user,string $kind){abort_unless(in_array($kind,['tasks','projects'],true),404);$q=DB::table($kind)->where('user_id',$user)->whereNull('archived_at');if($kind==='tasks')$q->whereNull('deleted_at')->where(function($q)use($user){$q->whereNull('project_id')->orWhereIn('project_id',DB::table('projects')->where('user_id',$user)->whereNull('archived_at')->select('id'));});return $q;}
 public function change(Request $r,int $id,string $kind){abort_unless(app(Access::class)->enabled($r->user()),404);$uid=$r->user()->id;$targets=self::targets($uid,$kind);$data=$r->validate(['version'=>'required|integer|min:1','target_id'=>'required|integer|min:1']);$remove=$r->isMethod('DELETE');DB::transaction(function()use($uid,$id,$kind,$data,$targets,$remove){$q=DB::table('crm_clients')->where('user_id',$uid)->where('id',$id);$client=$q->lockForUpdate()->first();abort_unless($client,404);abort_if($client->archived_at||$client->version!=$data['version'],409);$link=['client_id'=>$id,'target_id'=>$data['target_id']];$table=DB::table('crm_client_'.$kind);if($remove){$changed=$table->where($link)->delete();}else{abort_unless($targets->where('id',$data['target_id'])->lockForUpdate()->first(),404);$changed=$table->insertOrIgnore($link);}if($changed){$q->update(['version'=>$client->version+1,'updated_at'=>now()]);DB::table('crm_audit_events')->insert(['user_id'=>$uid,'event'=>$remove?'client.link_removed':'client.link_added','details'=>json_encode($link+['kind'=>$kind],JSON_THROW_ON_ERROR),'created_at'=>now()]);}});return redirect('/crm/clients/'.$id.'?tab=tasks#client-links');}
}
