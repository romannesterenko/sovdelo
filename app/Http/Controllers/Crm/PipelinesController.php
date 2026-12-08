<?php
namespace App\Http\Controllers\Crm;
use App\Models\User;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class PipelinesController {
 private function owner(Request $r): int {abort_unless(app(Access::class)->enabled($r->user()),404);return $r->user()->id;}
 public function index(Request $r){$uid=$this->owner($r);$pipelines=DB::table('crm_pipelines')->where('user_id',$uid)->orderBy('id')->get();$stages=DB::table('crm_stages')->whereIn('pipeline_id',$pipelines->pluck('id'))->orderBy('position')->get()->groupBy('pipeline_id');$selected=$r->validate(['pipeline'=>'nullable|integer|min:1'])['pipeline']??$pipelines->first()?->id;$pipeline=$pipelines->firstWhere('id',$selected);abort_if($selected&&!$pipeline,404);$deals=DB::table('crm_deals as d')->leftJoin('crm_clients as c',function($j){$j->on('c.id','=','d.client_id')->on('c.user_id','=','d.user_id');})->where('d.user_id',$uid)->whereIn('d.stage_id',collect($stages->get($selected,[]))->pluck('id'))->select('d.*','c.name as client_name')->orderByDesc('d.id')->get()->groupBy('stage_id');$clients=DB::table('crm_clients')->where('user_id',$uid)->whereNull('archived_at')->orderBy('name')->get(['id','name']);$currency=app(Access::class)->settings($r->user())['currency'];return response()->view('crm-pipelines',compact('pipelines','stages','pipeline','deals','clients','currency'))->header('Cache-Control','private, no-store');}
 private const TEMPLATES = [
 'sales'=>['Новая','Переговоры','Предложение','Согласование'],
 'services'=>['Заявка','Оценка','Согласование','Выполнение','Приёмка'],
 'orders'=>['Новый заказ','Подтверждён','Комплектация','Отправлен','Готов к выдаче'],
 'repeat'=>['Контакт','Предложение','Согласование'],
 'support'=>['Обращение','Диагностика','В работе','Ожидание клиента'],
 'purchase'=>['Потребность','Поиск поставщика','Согласование','Заказ'],
 'custom'=>['Новый этап'],
 ];
 public function store(Request $r){$uid=$this->owner($r);$d=$r->validate(['template'=>['nullable',Rule::in(array_keys(self::TEMPLATES))],'name'=>['required','string','max:120',Rule::unique('crm_pipelines')->where('user_id',$uid)]]);DB::transaction(function()use($uid,$d){User::query()->whereKey($uid)->lockForUpdate()->firstOrFail();$id=DB::table('crm_pipelines')->insertGetId(['user_id'=>$uid,'name'=>$d['name'],'created_at'=>now(),'updated_at'=>now()]);foreach(array_merge(array_map(fn($name)=>[$name,'open'],self::TEMPLATES[$d['template']??'sales']),[['Успешно','won'],['Отказ','lost']]) as $i=>$s)DB::table('crm_stages')->insert(['pipeline_id'=>$id,'name'=>$s[0],'kind'=>$s[1],'probability'=>$s[1]==='won'?100:0,'color'=>$s[1]==='lost'?'#e98181':'#65e6ad','position'=>$i,'created_at'=>now(),'updated_at'=>now()]);$this->audit($uid,'pipeline.created',$id);});return redirect('/crm/deals');}
 public function update(Request $r,int $id){$uid=$this->owner($r);abort_unless(DB::table('crm_pipelines')->where('user_id',$uid)->where('id',$id)->exists(),404);$d=$r->validate(['version'=>'required|integer|min:1','name'=>['required','string','max:120',Rule::unique('crm_pipelines')->where('user_id',$uid)->ignore($id)],'stages'=>'required|array','stages.*'=>'required|string|max:120','colors'=>'sometimes|array','colors.*'=>'required|regex:/^#[0-9a-fA-F]{6}$/','probabilities'=>'sometimes|array','probabilities.*'=>'required|integer|min:0|max:100','positions'=>'sometimes|array','positions.*'=>'required|integer|min:0|max:1000','new_stage'=>'nullable|string|max:120']);DB::transaction(function()use($uid,$id,$d){$p=DB::table('crm_pipelines')->where('user_id',$uid)->where('id',$id)->lockForUpdate()->first();abort_unless($p,404);abort_unless((int)$p->version===(int)$d['version'],409);$ids=DB::table('crm_stages')->where('pipeline_id',$id)->pluck('id')->map(fn($v)=>(string)$v)->sort()->values()->all();$submitted=collect(array_keys($d['stages']))->map(fn($v)=>(string)$v)->sort()->values()->all();abort_unless($ids===$submitted,422);$ordered=DB::table('crm_stages')->where('pipeline_id',$id)->orderBy('position')->get();
foreach(['colors','probabilities','positions'] as $field)if(isset($d[$field])){ $keys=collect(array_keys($d[$field]))->map(fn($v)=>(string)$v)->sort()->values()->all();abort_unless($keys===$ids,422); }
if(isset($d['positions']))$ordered=$ordered->sortBy(fn($stage)=>$d['positions'][$stage->id])->values();
$offset=(int)$ordered->max('position')+$ordered->count()+1;
DB::table('crm_stages')->where('pipeline_id',$id)->increment('position',$offset);
foreach($ordered as $i=>$stage){$sid=$stage->id;$values=['name'=>$d['stages'][$sid],'position'=>$i,'updated_at'=>now()];if(isset($d['colors']))$values['color']=$d['colors'][$sid];if(isset($d['probabilities']))$values['probability']=$stage->kind==='won'?100:($stage->kind==='lost'?0:$d['probabilities'][$sid]);DB::table('crm_stages')->where('pipeline_id',$id)->where('id',$sid)->update($values);}
if(!empty($d['new_stage']))DB::table('crm_stages')->insert(['pipeline_id'=>$id,'name'=>$d['new_stage'],'kind'=>'open','position'=>$ordered->count(),'created_at'=>now(),'updated_at'=>now()]);
DB::table('crm_pipelines')->where('id',$id)->update(['name'=>$d['name'],'version'=>$p->version+1,'updated_at'=>now()]);$this->audit($uid,'pipeline.updated',$id);});return redirect('/crm/deals');}
 private function audit(int $uid,string $event,int $id):void{DB::table('crm_audit_events')->insert(['user_id'=>$uid,'event'=>$event,'details'=>json_encode(['pipeline_id'=>$id],JSON_THROW_ON_ERROR),'created_at'=>now()]);}
}
