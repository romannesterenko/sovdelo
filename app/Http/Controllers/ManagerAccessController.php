<?php
namespace App\Http\Controllers;

use App\Models\{User,Project};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

class ManagerAccessController {
 private function tokens(User $u){return $u->tokens()->whereJsonContains('abilities','manager:tasks');}
 public function index(Request $r){
  $u=$r->user();$tokens=$this->tokens($u)->orderByDesc('id')->get();
  $projects=Project::where('user_id',$u->id)->whereNull('archived_at')->pluck('name','id');
  $refresh=DB::table('manager_oauth_refresh')->whereIn('token_id',$tokens->pluck('id'))->whereNull('used_at')->pluck('expires_at','token_id');
  return response()->json(['items'=>$tokens->map(function($t)use($u,$projects,$refresh){
   $ids=[];foreach($t->abilities??[] as $a)if(preg_match('/^manager:project:([1-9][0-9]*)$/D',$a,$m)&&isset($projects[$m[1]]))$ids[]=['id'=>(int)$m[1],'name'=>$projects[$m[1]]];
   $deadline=isset($refresh[$t->id])?Carbon::parse($refresh[$t->id],'UTC'):null;
   $valid=(int)$t->auth_version===(int)$u->auth_version;
   return ['id'=>$t->id,'name'=>$t->name,'projects'=>$ids,'project_write'=>in_array('manager:projects:write',$t->abilities??[],true),'created_at'=>$t->created_at?->toIso8601String(),'last_used_at'=>$t->last_used_at?->toIso8601String(),'expires_at'=>$t->expires_at?->toIso8601String(),'refresh_expires_at'=>$deadline?->toIso8601String(),'refresh_valid'=>$valid&&$deadline&&$deadline->isFuture(),'access_valid'=>$valid&&(!$t->expires_at||$t->expires_at->isFuture())];
  })->values()])->header('Cache-Control','no-store');
 }
 public function history(Request $r){
  $d=$r->validate(['token_id'=>'sometimes|integer|min:1','page'=>'sometimes|integer|min:1|max:100000']);$uid=$r->user()->id;
  $query=function($table,$kind)use($uid,$d){$q=DB::table($table)->where('user_id',$uid);if(isset($d['token_id']))$q->where('token_id',$d['token_id']);return $q->select('id','token_id','project_id','reason','created_at')->selectRaw($kind==='task'?"task_id, 'task' as kind":"NULL as task_id, 'project' as kind");};
  $rows=DB::query()->fromSub($query('manager_changes','task')->unionAll($query('manager_project_changes','project')),'changes')->orderByDesc('created_at')->orderBy('kind')->orderByDesc('id')->simplePaginate(25);
  return response()->json(['items'=>$rows->items(),'has_more'=>$rows->hasMorePages()])->header('Cache-Control','no-store');
 }
 public function revoke(Request $r,int $manager){
  $d=$r->validate(['current_password'=>'required|string|max:128']);
  DB::transaction(function()use($r,$manager,$d){$u=User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
   if(!Hash::check($d['current_password'],$u->password))throw ValidationException::withMessages(['current_password'=>'Текущий пароль указан неверно.']);
   $this->tokens($u)->whereKey($manager)->lockForUpdate()->firstOrFail()->delete();
  },3);
  return ['revoked'=>true];
 }
}
