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
 public function show(Request $r,int $id){
  $uid=$this->owner($r);$deal=DB::table('crm_deals')->where('user_id',$uid)->where('id',$id)->first();abort_unless($deal,404);
  $stage=$this->stage($uid,$deal->stage_id);abort_unless($stage,404);
  $pipeline=DB::table('crm_pipelines')->where('user_id',$uid)->where('id',$stage->pipeline_id)->first();
  $clients=DB::table('crm_clients')->where('user_id',$uid)->where(fn($q)=>$q->whereNull('archived_at')->orWhere('id',$deal->client_id))->orderBy('name')->get();
  $names=DB::table('crm_stages')->where('pipeline_id',$pipeline->id)->pluck('name','id');
  $history=DB::table('crm_audit_events')->where('user_id',$uid)->whereIn('event',['deal.created','deal.stage_changed','deal.updated','deal.items_changed'])->whereRaw("details->>'deal_id' = ?",[(string)$id])->orderByDesc('id')->paginate(30);
   $projects=LinksController::targets($uid,'projects')->orderBy('name')->get(['id','name']);
  $activities=DB::table('crm_activities')->where('user_id',$deal->user_id)->where('deal_id',$deal->id)->orderByDesc('scheduled_date')->orderByDesc('id')->limit(30)->get();
  $items=DB::table('crm_deal_items')->where('deal_id',$id)->orderBy('id')->get();
  $catalog=DB::table('crm_catalog_items')->where('user_id',$uid)->whereNull('archived_at')->where('currency',$deal->currency)->orderBy('name')->get();
  return response()->view('crm-deal',compact('items','catalog','activities','deal','stage','pipeline','clients','names','history','projects'))->header('Cache-Control','private, no-store');
 }
 public function update(Request $r,int $id){
  $uid=$this->owner($r);$d=$r->validate(['version'=>'required|integer|min:1','title'=>'required|string|max:240','client_id'=>['nullable','integer',Rule::exists('crm_clients','id')->where(fn($q)=>$q->where('user_id',$uid))],'amount'=>'required|numeric|min:0|max:99999999999999.99|decimal:0,2','currency'=>['required',Rule::in(['RUB','USD','EUR','CNY','KZT','UAH','BYN'])],'project_id'=>'nullable|integer|min:1','responsible_name'=>'nullable|string|max:160','notes'=>'nullable|string|max:20000','close_date'=>'nullable|date_format:Y-m-d']);
  DB::transaction(function()use($uid,$id,$d){$deal=DB::table('crm_deals')->where('user_id',$uid)->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);abort_unless((int)$deal->version===(int)$d['version'],409);unset($d['version']);if(DB::table('crm_deal_items')->where('deal_id',$id)->exists()){abort_unless($d['currency']===$deal->currency,422,'Валюта фиксирована позициями сделки.');$d['amount']=$deal->amount;}if(!empty($d['project_id']) && (int)$d['project_id']!==(int)$deal->project_id){abort_unless(LinksController::targets($uid,'projects')->where('id',$d['project_id'])->exists(),422);}if(!empty($d['client_id'])&&(int)$d['client_id']!==(int)$deal->client_id){abort_unless(DB::table('crm_clients')->where('user_id',$uid)->where('id',$d['client_id'])->whereNull('archived_at')->exists(),422);}DB::table('crm_deals')->where('id',$id)->update(array_merge($d,['version'=>$deal->version+1,'updated_at'=>now()]));$this->audit($uid,'deal.updated',['deal_id'=>$id]);});
  return redirect('/crm/deals/'.$id)->with('saved',true);
 }
}
