<?php
namespace App\Http\Controllers;
use App\Models\{User,Project};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
use App\Services\RecurringTasks;
class ManagerOAuthController {
 const CLIENT='sovdelo-chatgpt';
 const CALLBACK='https://chatgpt.com/connector/oauth/oX8ScbebUcZY';
 const BASE='https://xn--b1aedylep.xn--p1ai';
 public function metadata(){return response()->json(['issuer'=>self::BASE,'authorization_endpoint'=>self::BASE.'/manager/oauth/authorize','token_endpoint'=>self::BASE.'/api/v1/manager/oauth/token','response_types_supported'=>['code'],'grant_types_supported'=>['authorization_code','refresh_token'],'code_challenge_methods_supported'=>['S256'],'token_endpoint_auth_methods_supported'=>['none'],'scopes_supported'=>['manager:tasks']]);}
 public function resource(){return response()->json(['resource'=>self::BASE.'/api/v1/manager/mcp','authorization_servers'=>[self::BASE],'scopes_supported'=>['manager:tasks'],'bearer_methods_supported'=>['header']]);}
 private function parameters(Request $r){$d=$r->validate(['client_id'=>'required|in:'.self::CLIENT,'redirect_uri'=>'required|in:'.self::CALLBACK,'response_type'=>'required|in:code','code_challenge'=>'required|regex:/^[A-Za-z0-9_-]{43}$/D','code_challenge_method'=>'required|in:S256','state'=>'required|string|max:2048','scope'=>'nullable|in:manager:tasks','resource'=>'nullable|in:'.self::BASE.'/api/v1/manager/mcp']);return $d;}
 public function authorize(Request $r){if(app()->environment("production"))abort_unless($r->isSecure(),403);$d=$this->parameters($r);$r->session()->put('manager_oauth',$d);return response()->view('manager-oauth',['projects'=>$r->user()?Project::where('user_id',$r->user()->id)->whereNull('archived_at')->get():null])->header('Cache-Control','no-store')->header('X-Frame-Options','DENY')->header('Referrer-Policy','no-referrer');}
 public function consent(Request $r){if(app()->environment("production"))abort_unless($r->isSecure(),403);$d=$r->session()->get('manager_oauth');abort_unless($d,400);if(!$r->user()){$v=$r->validate(['email'=>'required|email','password'=>'required|string|max:128']);$v['email']=strtolower($v['email']);if(!\Illuminate\Support\Facades\Auth::attempt($v))return back()->withErrors(['email'=>'Неверные данные входа.']);$r->session()->regenerate();$r->session()->put('account_auth_version_'.$r->user()->id,(int)$r->user()->auth_version);return redirect()->to('/manager/oauth/authorize?'.http_build_query($d));}
 $v=$r->validate(['projects'=>'required_without:project_write|array|max:100','project_write'=>'sometimes|accepted','projects.*'=>'required|integer|distinct']);$u=$r->user();$ids=array_map('intval',$v['projects']??[]);abort_if(!$ids&&!isset($v['project_write']),422);abort_unless(Project::where('user_id',$u->id)->whereNull('archived_at')->whereIn('id',$ids)->count()===count($ids),403);$code=bin2hex(random_bytes(32));DB::table('manager_oauth_codes')->insert(['digest'=>hash('sha256',$code),'user_id'=>$u->id,'auth_version'=>$u->auth_version,'challenge'=>$d['code_challenge'],'projects'=>json_encode($ids),'project_write'=>isset($v['project_write']),'expires_at'=>now()->addMinutes(3)]);$r->session()->forget('manager_oauth');return redirect()->away(self::CALLBACK.'?'.http_build_query(['code'=>$code,'state'=>$d['state']]));}
 public function token(Request $r){if(app()->environment("production"))abort_unless($r->isSecure(),403);if($r->input('grant_type')==='refresh_token')return $this->refresh($r);$v=$r->validate(['grant_type'=>'required|in:authorization_code','client_id'=>'required|in:'.self::CLIENT,'redirect_uri'=>'required|in:'.self::CALLBACK,'code'=>'required|regex:/^[a-f0-9]{64}$/D','code_verifier'=>'required|regex:/^[A-Za-z0-9._~-]{43,128}$/D','resource'=>'nullable|in:'.self::BASE.'/api/v1/manager/mcp']);$error=fn()=>response()->json(['error'=>'invalid_grant'],400)->header('Cache-Control','no-store');return DB::transaction(function()use($v,$error){$q=DB::table('manager_oauth_codes')->where('digest',hash('sha256',$v['code']));$c=$q->lockForUpdate()->first();if(!$c||now()->gte(\Illuminate\Support\Carbon::parse($c->expires_at))||!hash_equals($c->challenge,rtrim(strtr(base64_encode(hash('sha256',$v['code_verifier'],true)),'+/','-_'),'=')))return $error();$u=User::whereKey($c->user_id)->lockForUpdate()->first();if(!$u||(int)$u->auth_version!==(int)$c->auth_version)return $error();$q->delete();$issued=$u->createToken('ChatGPT OAuth manager',array_merge(['manager:tasks'], $c->project_write?['manager:projects:write']:[],array_map(fn($id)=>'manager:project:'.$id,json_decode($c->projects,true))),now()->addDays(7));$issued->accessToken->auth_version=$u->auth_version;$issued->accessToken->save();return $this->issueRefresh($issued->accessToken->id,$issued->plainTextToken,now()->addDays(90));});}
 private function issueRefresh(int $id,string $access,$deadline){
  $refresh=bin2hex(random_bytes(32));
  DB::table('manager_oauth_refresh')->insert(['digest'=>hash('sha256',$refresh),'token_id'=>$id,'expires_at'=>$deadline]);
  return response()->json(['access_token'=>$access,'refresh_token'=>$refresh,'token_type'=>'Bearer','expires_in'=>min(604800,max(1,(int)now()->diffInSeconds($deadline,false))),'scope'=>'manager:tasks'])->header('Cache-Control','no-store')->header('Pragma','no-cache');
 }
 private function refresh(Request $r){
  $error=fn()=>response()->json(['error'=>'invalid_grant'],400)->header('Cache-Control','no-store')->header('Pragma','no-cache');
  $v=\Illuminate\Support\Facades\Validator::make($r->all(),['client_id'=>'required|in:'.self::CLIENT,'refresh_token'=>'required|regex:/^[a-f0-9]{64}$/D','scope'=>'nullable|in:manager:tasks','resource'=>'nullable|in:'.self::BASE.'/api/v1/manager/mcp']);
  if($v->fails())return $error();
  $digest=hash('sha256',$v->validated()['refresh_token']);
  $hint=DB::table('manager_oauth_refresh')->where('digest',$digest)->first();
  if(!$hint)return $error();
  $token=\Laravel\Sanctum\PersonalAccessToken::find($hint->token_id);
  if(!$token||!$token->tokenable instanceof User)return $error();
  return DB::transaction(function()use($token,$digest,$error){
   $u=User::whereKey($token->tokenable_id)->lockForUpdate()->first();
   $t=\Laravel\Sanctum\PersonalAccessToken::whereKey($token->id)->lockForUpdate()->first();
   $q=DB::table('manager_oauth_refresh')->where('digest',$digest)->where('token_id',$token->id);
   $row=$q->lockForUpdate()->first();
   if(!$u||!$t||!$row)return $error();
   if($row->used_at||now()->gte(\Illuminate\Support\Carbon::parse($row->expires_at))||(int)$t->auth_version!==(int)$u->auth_version||!in_array('manager:tasks',$t->abilities??[],true)){$t->delete();return $error();}
   $q->update(['used_at'=>now()]);
   $secret=bin2hex(random_bytes(32));$t->token=hash('sha256',$secret);$t->expires_at=min(now()->addDays(7),\Illuminate\Support\Carbon::parse($row->expires_at));$t->save();
   return $this->issueRefresh($t->id,$t->id.'|'.$secret,\Illuminate\Support\Carbon::parse($row->expires_at));
  },3);
 }
}
