<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class DeliveryController {
 private function settings(Request $r,bool $delivery=false):array {
  abort_unless(app(Access::class)->enabled($r->user()),404);
  $s=app(Access::class)->settings($r->user());abort_if($delivery&&!$s['delivery_enabled'],404);return $s;
 }
 public function index(Request $r){
  $s=$this->settings($r,true);$u=$r->user()->id;$today=now($s['timezone'])->toDateString();
  $d=$r->validate(['date'=>'nullable|date_format:Y-m-d','q'=>'nullable|string|max:160']);$date=$d['date']??$today;$q=trim($d['q']??'');
  $base=DB::table('crm_deliveries as d')->join('crm_cash_entries as e','e.id','=','d.cash_entry_id')->join('crm_clients as c','c.id','=','d.client_id')->where('d.user_id',$u)->where('e.user_id',$u)->where('e.status','actual')->where('e.entry_date',$date);
  $totals=(clone $base)->groupBy('e.currency')->selectRaw('e.currency, COUNT(*) AS count, SUM(e.amount) AS total')->get();
  $rows=(clone $base)->orderByDesc('d.id')->select('d.created_at','c.name','e.amount','e.currency')->paginate(30)->withQueryString();
  $clients=DB::table('crm_clients')->where('user_id',$u)->whereNull('archived_at')->when($q!=='',fn($b)=>$b->where(fn($x)=>$x->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($q).'%'])->orWhere('phone','like','%'.$q.'%')))->orderBy('name')->limit(50)->get(['id','name','phone']);
  if($r->expectsJson())return response()->json(['clients'=>$clients])->header('Cache-Control','no-store');
  return view('crm-deliveries',compact('s','today','date','q','rows','totals','clients'));
 }
 private function phone($value):string {
  $p=preg_replace('/[^0-9]/','',(string)$value);return strlen($p)===11&&$p[0]==='8'?'7'.substr($p,1):$p;
 }
 public function createClient(Request $r){
  $this->settings($r,true);$u=$r->user()->id;
  $d=$r->validate(['name'=>'required|string|max:160','phone'=>'nullable|string|max:80']);$name=trim($d['name']);$phone=$this->phone($d['phone']??'');
  if($name==='')throw ValidationException::withMessages(['name'=>'Введите имя клиента.']);
  if(!empty($d['phone'])&&(strlen($phone)<10||strlen($phone)>15))throw ValidationException::withMessages(['phone'=>'Проверьте номер телефона.']);
  return DB::transaction(function()use($u,$name,$phone){
   DB::table('users')->where('id',$u)->lockForUpdate()->first();$matches=[];
   if($phone!=='')foreach(DB::table('crm_clients')->where('user_id',$u)->cursor() as $c)if(in_array($phone,[$this->phone($c->phone),$this->phone($c->extra_phone)],true))$matches[]=$c;
   if(count($matches)>1||(count($matches)===1&&$matches[0]->archived_at))throw ValidationException::withMessages(['phone'=>'Номер уже есть в базе. Проверьте карточки клиентов.']);
   if($matches){$c=$matches[0];return response()->json(['id'=>$c->id,'name'=>$c->name,'phone'=>$c->phone,'existing'=>true]);}
   $stored=$phone===''?null:'+'.$phone;
   $id=DB::table('crm_clients')->insertGetId(['user_id'=>$u,'name'=>$name,'phone'=>$stored,'type'=>'person','created_at'=>now(),'updated_at'=>now()]);
   $this->audit($u,'client.created',['client_id'=>$id,'source'=>'delivery']);
   return response()->json(['id'=>$id,'name'=>$name,'phone'=>$stored,'existing'=>false],201);
  });
 }
 public function save(Request $r){
  if($r->expectsJson()&&$r->input('action')==='create_client')return $this->createClient($r);
  $s=$this->settings($r,true);$u=$r->user()->id;
  $d=$r->validate(['client_id'=>'required|integer|min:1','amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999999.99','request_key'=>'required|uuid']);
  DB::transaction(function()use($s,$u,$d){
   DB::table('users')->where('id',$u)->lockForUpdate()->first();
   if(DB::table('crm_cash_entries')->where('user_id',$u)->where('request_key',$d['request_key'])->exists())return;
   $c=DB::table('crm_clients')->where('user_id',$u)->where('id',$d['client_id'])->whereNull('archived_at')->lockForUpdate()->first();abort_unless($c,404);
   $id=DB::table('crm_cash_entries')->insertGetId(['user_id'=>$u,'title'=>'Доставка: '.mb_substr($c->name,0,220),'kind'=>'income','amount'=>$d['amount'],'currency'=>$s['currency'],'entry_date'=>now($s['timezone'])->toDateString(),'request_key'=>$d['request_key'],'status'=>'actual','created_at'=>now(),'updated_at'=>now()]);
   $delivery=DB::table('crm_deliveries')->insertGetId(['user_id'=>$u,'client_id'=>$c->id,'cash_entry_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
   $this->audit($u,'delivery.created',['delivery_id'=>$delivery,'cash_entry_id'=>$id]);
  });return redirect('/crm/deliveries')->with('delivery_saved',true);
 }
 public function trip(Request $r){
  $s=$this->settings($r);$u=$r->user()->id;
  $d=$r->validate(['date'=>'required|date_format:Y-m-d|before_or_equal:'.now($s['timezone'])->toDateString(),'driver'=>'required|numeric|decimal:0,2|min:0|max:999999999999.99','fuel'=>'required|numeric|decimal:0,2|min:0|max:999999999999.99','other'=>'required|numeric|decimal:0,2|min:0|max:999999999999.99','note'=>'nullable|string|max:140','request_key'=>'required|uuid']);
  if($d['driver']+$d['fuel']+$d['other']<=0)throw ValidationException::withMessages(['driver'=>'Укажите хотя бы один расход.']);
  DB::transaction(function()use($s,$u,$d){
   DB::table('users')->where('id',$u)->lockForUpdate()->first();
   $keys=[];foreach(['driver'=>'Водитель','fuel'=>'Топливо','other'=>'Прочее'] as $k=>$label)$keys[$k]=\Ramsey\Uuid\Uuid::uuid5($d['request_key'],$k)->toString();
   if(DB::table('crm_cash_entries')->where('user_id',$u)->whereIn('request_key',array_values($keys))->exists())return;
   $ids=[];foreach(['driver'=>'Водитель','fuel'=>'Топливо','other'=>'Прочее'] as $k=>$label){if($d[$k]<=0)continue;$ids[]=DB::table('crm_cash_entries')->insertGetId(['user_id'=>$u,'title'=>'Поездка: '.$label.(!empty($d['note'])?' — '.$d['note']:''),'kind'=>'expense','amount'=>$d[$k],'currency'=>$s['currency'],'entry_date'=>$d['date'],'request_key'=>$keys[$k],'status'=>'actual','created_at'=>now(),'updated_at'=>now()]);}
   $this->audit($u,'trip.created',['trip_key'=>$d['request_key'],'cash_entry_ids'=>$ids]);
  });return redirect('/crm/finance?period='.substr($d['date'],0,7).'#cash');
 }
 private function audit(int $u,string $event,array $details):void{DB::table('crm_audit_events')->insert(['user_id'=>$u,'event'=>$event,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now()]);}
}
