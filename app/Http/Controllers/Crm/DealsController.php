<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class DealsController {
 private function owner(Request $r): int {abort_unless(app(Access::class)->enabled($r->user()),404);return $r->user()->id;}
 private function stage(int $uid,int $id){return DB::table('crm_stages as s')->join('crm_pipelines as p','p.id','=','s.pipeline_id')->where('p.user_id',$uid)->where('s.id',$id)->select('s.*')->first();}
 private function audit(int $uid,string $event,array $details):void {DB::table('crm_audit_events')->insert(['user_id'=>$uid,'event'=>$event,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now()]);}
 public function store(Request $r){$uid=$this->owner($r);$d=$r->validate(['title'=>'required|string|max:240','stage_id'=>'required|integer|min:1','client_id'=>['nullable','integer',Rule::exists('crm_clients','id')->where(fn($q)=>$q->where('user_id',$uid)->whereNull('archived_at'))],'amount'=>'required|numeric|min:0|max:99999999999999.99|decimal:0,2','currency'=>['required',Rule::in(['RUB','USD','EUR','CNY','KZT','UAH','BYN'])]]);$pipeline=DB::transaction(function()use($uid,$d){$s=$this->stage($uid,$d['stage_id']);abort_unless($s,404);$id=DB::table('crm_deals')->insertGetId(array_merge($d,['user_id'=>$uid,'created_at'=>now(),'updated_at'=>now()]));$this->audit($uid,'deal.created',['deal_id'=>$id,'stage_id'=>$s->id]);return $s->pipeline_id;});return redirect('/crm/deals?pipeline='.$pipeline);}
 public function move(Request $r,int $id){$uid=$this->owner($r);$d=$r->validate(['stage_id'=>'required|integer|min:1','version'=>'required|integer|min:1']);$pipeline=DB::transaction(function()use($uid,$id,$d){$deal=DB::table('crm_deals')->where('user_id',$uid)->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);abort_unless((int)$deal->version===(int)$d['version'],409);$from=$this->stage($uid,$deal->stage_id);$to=$this->stage($uid,$d['stage_id']);abort_unless($from&&$to,404);abort_unless($from->pipeline_id===$to->pipeline_id,422);if($from->id!==$to->id){DB::table('crm_deals')->where('id',$id)->update(['stage_id'=>$to->id,'version'=>$deal->version+1,'updated_at'=>now()]);$this->audit($uid,'deal.stage_changed',['deal_id'=>$id,'from_stage_id'=>$from->id,'to_stage_id'=>$to->id]);}return $to->pipeline_id;});return $r->expectsJson()?response()->json(['ok'=>true]):redirect('/crm/deals?pipeline='.$pipeline);}
}
