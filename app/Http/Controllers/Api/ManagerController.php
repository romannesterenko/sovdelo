<?php
namespace App\Http\Controllers\Api;

use App\Models\{Project,Task,User};
use App\Services\{ApiData,BoardColumns,RecurringTasks,TaskOrder};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class ManagerController {
 private function token(Request $r): PersonalAccessToken {
  $t=$r->user()->currentAccessToken();
  abort_unless($t instanceof PersonalAccessToken && in_array('manager:tasks',$t->abilities??[],true),403);
  abort_unless((int)$t->auth_version===(int)User::findOrFail($r->user()->id)->auth_version,401);
  abort_if($t->expires_at && $t->expires_at->isPast(),401);
  if(app()->environment('production')) abort_unless($r->isSecure(),403);
  abort_if(strlen($r->getContent())>131072,413);
  return $t;
 }
 private function projectsQuery(Request $r) {
  $t=$this->token($r);$ids=[];
  foreach($t->abilities as $ability) if(preg_match('/^manager:project:([1-9][0-9]*)$/D',$ability,$m)) $ids[]=(int)$m[1];
  return Project::where('user_id',$r->user()->id)->whereNull('archived_at')->whereIn('id',$ids);
 }
 private function tasksQuery(Request $r) {
  return Task::where('user_id',$r->user()->id)->activeBoard()->whereIn('project_id',$this->projectsQuery($r)->select('id'));
 }
 private function per(Request $r):int {return $r->validate(['page'=>'sometimes|integer|min:1','per_page'=>'sometimes|integer|min:1|max:100'])['per_page']??25;}
 public function projects(Request $r){return ApiData::page($this->projectsQuery($r)->orderBy('id')->paginate($this->per($r),["*"],"page",(int)$r->input("page",1)),[ApiData::class,'project']);}
 public function project(Request $r,int $project){return ApiData::response(ApiData::deviceProject($this->projectsQuery($r)->findOrFail($project)));}
 public function createProject(Request $r){return $this->mutateProject($r,null);}
 public function updateProject(Request $r,int $project){return $this->mutateProject($r,$project);}
 private function mutateProject(Request $r,?int $id){
  $token=$this->token($r);$uid=$r->user()->id;
  $rules=['name'=>($id===null?'required':'sometimes|required').'|string|max:120','description'=>'sometimes|nullable|string|max:30000','reason'=>'required|string|max:500','request_key'=>'required|uuid'];
  if($id!==null)$rules['expected_version']='required|integer|min:1';
  abort_if(array_diff(array_keys($r->all()),array_keys($rules)),422);
  $d=$r->validate($rules);abort_if($id!==null&&!array_key_exists('name',$d)&&!array_key_exists('description',$d),422);
  ksort($d);$hash=hash('sha256',json_encode([$id,$d],JSON_THROW_ON_ERROR));
  return app(RecurringTasks::class)->locked($uid,function()use($r,$id,$token,$uid,$d,$hash){
   $fresh=PersonalAccessToken::whereKey($token->id)->lockForUpdate()->firstOrFail();
   abort_unless(hash_equals($fresh->token,$token->token),401);$r->user()->withAccessToken($fresh);$this->token($r);
   abort_unless(in_array('manager:projects:write',$fresh->abilities??[],true),403);
   $old=DB::table('manager_project_changes')->where('token_id',$fresh->id)->where('request_key',$d['request_key'])->first();
   if($old){abort_unless(hash_equals($old->fingerprint,$hash),409);$this->projectsQuery($r)->findOrFail($old->project_id);return ApiData::response(json_decode($old->result,true,512,JSON_THROW_ON_ERROR),$id===null?201:200);}
   $p=$id===null?null:$this->projectsQuery($r)->findOrFail($id);
   if($p)abort_unless($p->version===(int)$d['expected_version'],409);
   $before=$p?ApiData::deviceProject($p):null;
   $fields=array_intersect_key($d,array_flip(['name','description']));
   if(!$p){$p=Project::create($fields+['user_id'=>$uid]);$fresh->abilities=array_values(array_unique(array_merge($fresh->abilities,['manager:project:'.$p->id])));$fresh->save();}
   else {$p->fill($fields);$p->version++;$p->saveQuietly();}
   $after=ApiData::deviceProject($p->fresh());
   DB::table('manager_project_changes')->insert(['user_id'=>$uid,'token_id'=>$fresh->id,'project_id'=>$p->id,'request_key'=>$d['request_key'],'fingerprint'=>$hash,'reason'=>$d['reason'],'before'=>json_encode($before,JSON_THROW_ON_ERROR),'result'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return ApiData::response($after,$id===null?201:200);
  });
 }
 public function projectCover(Request $r,int $id){
  $this->token($r);
  $rules=['image_base64'=>'required|string|max:122880','expected_version'=>'required|integer|min:1','reason'=>'required|string|max:500','request_key'=>'required|uuid'];
  abort_if(array_diff(array_keys($r->all()),array_keys($rules)),422);
  $d=$r->validate($rules);$bytes=base64_decode($d['image_base64'],true);
  abort_unless($bytes!==false && base64_encode($bytes)===$d['image_base64'] && strlen($bytes)<=92160,422);
  return $this->saveCover($r,$id,$d,$bytes);
 }
 public function projectCoverFile(Request $r,int $id){
  $token=$this->token($r);
  abort_unless(in_array('manager:projects:write',$token->abilities??[],true),403);
  $this->projectsQuery($r)->findOrFail($id);
  $rules=['image_file'=>'required|array:download_url,file_id,mime_type,file_name','image_file.download_url'=>'required|string|max:8192','image_file.file_id'=>'required|string|max:256','image_file.mime_type'=>'sometimes|string|max:128','image_file.file_name'=>'sometimes|string|max:512','expected_version'=>'required|integer|min:1','reason'=>'required|string|max:500','request_key'=>'required|uuid'];
  abort_if(array_diff(array_keys($r->all()),['image_file','expected_version','reason','request_key']),422);
  $d=$r->validate($rules);
  $bytes=app(\App\Services\ManagerCoverDownload::class)->fetch($d['image_file']['download_url']);
  return $this->saveCover($r,$id,$d,$bytes);
 }
 private function saveCover(Request $r,int $id,array $d,string $bytes){
  $token=$this->token($r);$uid=$r->user()->id;
  abort_unless(strlen($bytes)<=5*1024*1024,422);
  $info=@getimagesizefromstring($bytes);$mime=$info['mime']??null;
  $extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
  abort_unless(isset($extensions[$mime]) && $info[0]>0 && $info[1]>0 && $info[0]<=4096 && $info[1]<=4096,422);
  abort_unless((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)===$mime,422);
  $hash=hash('sha256',json_encode(['cover',$id,$d['expected_version'],$d['reason'],hash('sha256',$bytes)],JSON_THROW_ON_ERROR));
  $disk=\Illuminate\Support\Facades\Storage::disk('local');$path=null;
  try{return DB::transaction(function()use($r,$id,$token,$uid,$d,$hash,$bytes,$mime,$extensions,$disk,&$path){
   User::whereKey($uid)->lockForUpdate()->firstOrFail();
   $fresh=PersonalAccessToken::whereKey($token->id)->lockForUpdate()->firstOrFail();
   abort_unless(hash_equals($fresh->token,$token->token),401);$r->user()->withAccessToken($fresh);$this->token($r);
   abort_unless(in_array('manager:projects:write',$fresh->abilities??[],true),403);
   $p=$this->projectsQuery($r)->findOrFail($id);
   $old=DB::table('manager_project_changes')->where('token_id',$fresh->id)->where('request_key',$d['request_key'])->first();
   if($old){abort_unless(hash_equals($old->fingerprint,$hash),409);return ApiData::response(json_decode($old->result,true,512,JSON_THROW_ON_ERROR));}
   abort_unless($p->version===(int)$d['expected_version'],409);
   abort_if(\App\Models\ProjectAttachment::where('project_id',$id)->count()>=50,422);
   $total=\App\Models\ProjectAttachment::whereIn('project_id',Project::where('user_id',$uid)->select('id'))->sum('bytes')+\App\Models\TaskAttachment::whereIn('task_id',Task::withTrashed()->where('user_id',$uid)->select('id'))->sum('bytes');
   abort_if($total+strlen($bytes)>250*1024*1024,422);
   $before=ApiData::deviceProject($p);
   $path='project-files/'.$uid.'/'.(string)\Illuminate\Support\Str::uuid().'.'.$extensions[$mime];
   if(!$disk->put($path,$bytes))throw new \RuntimeException('Cover storage failed');
   $a=\App\Models\ProjectAttachment::create(['project_id'=>$id,'name'=>'mcp-cover.'.$extensions[$mime],'path'=>$path,'bytes'=>strlen($bytes),'image_mime'=>$mime]);
   $p->cover_attachment_id=$a->id;$p->cover_disabled=false;$p->version++;$p->saveQuietly();
   $after=ApiData::deviceProject($p->fresh());
   DB::table('manager_project_changes')->insert(['user_id'=>$uid,'token_id'=>$fresh->id,'project_id'=>$id,'request_key'=>$d['request_key'],'fingerprint'=>$hash,'reason'=>$d['reason'],'before'=>json_encode($before,JSON_THROW_ON_ERROR),'result'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return ApiData::response($after);
  },1);}catch(\Throwable $e){if($path)$disk->delete($path);throw $e;}
 }
 public function taskFiles(Request $r,int $id){
  $task=$this->tasksQuery($r)->findOrFail($id);
  return ApiData::response($task->attachments()->orderBy('id')->get(['id','task_id','name','bytes','mime_type','image_width','image_height','sha256','created_at'])->map(fn($a)=>array_merge($a->toArray(),['is_cover'=>$task->cover_attachment_id===$a->id])));
 }
 public function taskFileImage(Request $r,int $id): array {
  abort_if(array_diff(array_keys($r->all()),['attachment_id']),422);
  $d=$r->validate(['attachment_id'=>'required|integer|min:1']);
  $task=$this->tasksQuery($r)->findOrFail($id);
  $a=$task->attachments()->findOrFail($d['attachment_id']);
  $allowed=['image/png','image/jpeg','image/webp'];
  abort_unless(in_array($a->mime_type,$allowed,true),415);
  $limit=5*1024*1024;
  $disk=\Illuminate\Support\Facades\Storage::disk('local');
  abort_unless($disk->exists($a->path),404);
  abort_if($disk->size($a->path)>$limit,413);
  $stream=$disk->readStream($a->path);
  abort_unless(is_resource($stream),404);
  try {$bytes=stream_get_contents($stream,$limit+1);} finally {fclose($stream);}
  abort_if($bytes===false,500);
  abort_if(strlen($bytes)>$limit,413);
  $info=@getimagesizefromstring($bytes);
  abort_unless($info && ($info['mime']??null)===$a->mime_type && $info[0]<=4096 && $info[1]<=4096,415);
  abort_unless((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)===$a->mime_type,415);
  if($a->sha256)abort_unless(hash_equals($a->sha256,hash('sha256',$bytes)),409);
  return ['content'=>[['type'=>'image','data'=>base64_encode($bytes),'mimeType'=>$a->mime_type]]];
 }
 public function taskFileUpload(Request $r,int $id){return $this->taskFileMutation($r,$id,true);}
 public function taskFileCover(Request $r,int $id){return $this->taskFileMutation($r,$id,false);}
 private function taskFileMutation(Request $r,int $id,bool $upload){
  $token=$this->token($r);$uid=$r->user()->id;$this->tasksQuery($r)->findOrFail($id);
  $rules=['expected_version'=>'required|integer|min:1','reason'=>'required|string|max:500','request_key'=>'required|uuid'];
  $rules+=$upload?['image_file'=>'required|array:download_url,file_id,mime_type,file_name','image_file.download_url'=>'required|string|max:8192','image_file.file_id'=>'required|string|max:256','image_file.mime_type'=>'sometimes|string|max:128','image_file.file_name'=>'sometimes|string|max:512']:['attachment_id'=>'required|integer|min:1'];
  abort_if(array_diff(array_keys($r->all()),array_keys($rules)),422);
  $d=$r->validate($rules);$bytes=null;$mime=null;$name=null;$sha=null;
  if($upload){
   $bytes=app(\App\Services\ManagerCoverDownload::class)->fetch($d['image_file']['download_url']);
   abort_if(strlen($bytes)>5*1024*1024,422);
   $info=@getimagesizefromstring($bytes);$mime=$info['mime']??null;$ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
   abort_unless(isset($ext[$mime])&&$info[0]>0&&$info[1]>0&&$info[0]<=4096&&$info[1]<=4096&&(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)===$mime,422);
   $base=pathinfo(str_replace('\\','/',$d['image_file']['file_name']??'mcp-image'),PATHINFO_FILENAME);
   $name=mb_substr(preg_replace('/[\x00-\x1f\x7f]/u','_', $base)?:'mcp-image',0,220).'.'.$ext[$mime];$sha=hash('sha256',$bytes);
  }
  $hash=hash('sha256',json_encode([$upload?'task-file-upload':'task-file-cover',$id,(int)$d['expected_version'],$d['reason'],$name,$sha,$d['attachment_id']??null],JSON_THROW_ON_ERROR));
  $disk=\Illuminate\Support\Facades\Storage::disk('local');$path=null;
  try{return DB::transaction(function()use($r,$id,$upload,$token,$uid,$d,$bytes,$name,$sha,$hash,$disk,&$path){
   User::whereKey($uid)->lockForUpdate()->firstOrFail();
   $fresh=PersonalAccessToken::whereKey($token->id)->lockForUpdate()->firstOrFail();abort_unless(hash_equals($fresh->token,$token->token),401);$r->user()->withAccessToken($fresh);$this->token($r);
   $task=$this->tasksQuery($r)->lockForUpdate()->findOrFail($id);
   $old=DB::table('manager_changes')->where('token_id',$fresh->id)->where('request_key',$d['request_key'])->first();
   if($old){abort_unless(hash_equals($old->fingerprint,$hash),409);return ApiData::response(json_decode($old->result,true,512,JSON_THROW_ON_ERROR));}
   abort_unless($task->version===(int)$d['expected_version'],409);$before=ApiData::task($task);$covers=app(\App\Services\TaskCovers::class);
   if($upload){
    abort_if($task->attachments()->count()>=50,422);
    $total=\App\Models\ProjectAttachment::whereIn('project_id',Project::where('user_id',$uid)->select('id'))->sum('bytes')+\App\Models\TaskAttachment::whereIn('task_id',Task::withTrashed()->where('user_id',$uid)->select('id'))->sum('bytes');
    abort_if($total+strlen($bytes)>250*1024*1024,422);
    $path='task-files/'.$uid.'/'.(string)\Illuminate\Support\Str::uuid().'.'.pathinfo($name,PATHINFO_EXTENSION);
    if(!$disk->put($path,$bytes))throw new \RuntimeException('File storage failed');
    $a=new \App\Models\TaskAttachment(['task_id'=>$id,'name'=>$name,'path'=>$path,'bytes'=>strlen($bytes)]);$a->client_uuid=(string)\Illuminate\Support\Str::uuid();$a->sha256=$sha;$a->save();$covers->uploaded($task,$a);
    if($task->version===(int)$d['expected_version']){$task->version++;$task->saveQuietly();}
   }else{$task=$covers->choose($task,(int)$d['attachment_id']);$a=$task->attachments()->findOrFail($d['attachment_id']);}
   $after=ApiData::task($task->fresh());$after['attachment']=$a->fresh()->toArray();
   DB::table('manager_changes')->insert(['user_id'=>$uid,'token_id'=>$fresh->id,'project_id'=>$task->project_id,'task_id'=>$id,'request_key'=>$d['request_key'],'fingerprint'=>$hash,'reason'=>$d['reason'],'before'=>json_encode($before,JSON_THROW_ON_ERROR),'result'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return ApiData::response($after);
  },1);}catch(\Throwable $e){if($path)$disk->delete($path);throw $e;}
 }
 public function columns(Request $r){$this->token($r);return ApiData::response(app(BoardColumns::class)->all($r->user()->id)->map(fn($c)=>['key'=>$c->key,'name'=>$c->name,'kind'=>$c->kind]));}
 public function tasks(Request $r){$q=$this->tasksQuery($r);$d=$r->validate(['project_id'=>'sometimes|integer|min:1','status'=>['sometimes',Rule::in(['todo','doing','done'])]]);if(isset($d['project_id'])){$this->projectsQuery($r)->findOrFail($d['project_id']);$q->where('project_id',$d['project_id']);}if(isset($d['status']))$q->where('status',$d['status']);return ApiData::page($q->orderBy('id')->paginate($this->per($r),["*"],"page",(int)$r->input("page",1)),[ApiData::class,'task']);}
 public function show(Request $r,int $task){return ApiData::response(ApiData::task($this->tasksQuery($r)->findOrFail($task)));}
 private function fields(Request $r,bool $create):array {
  $rules=['title'=>($create?'required':'sometimes|required').'|string|max:240','description'=>'sometimes|nullable|string|max:20000','status'=>['sometimes',Rule::in(['todo','doing','done'])],'column'=>'sometimes|required|string|max:40','priority'=>['sometimes',Rule::in(['normal','high'])],'due_date'=>'sometimes|nullable|date_format:Y-m-d','planned_date'=>'sometimes|nullable|date_format:Y-m-d','checklist'=>'sometimes|array|max:100','checklist.*'=>'required|array:text,done','checklist.*.text'=>'required|string|max:500','checklist.*.done'=>'required|boolean','reason'=>'required|string|max:500','request_key'=>'required|uuid'];
  $rules[$create?'project_id':'expected_version']='required|integer|min:1';
  abort_if(array_diff(array_keys($r->all()),array_keys($rules)),422);
  $d=$r->validate($rules);abort_if(isset($d['column'],$d['status']),422);return $d;
 }
 private function mutate(Request $r,?int $id){
  $token=$this->token($r);$d=$this->fields($r,$id===null);$uid=$r->user()->id;
  return app(RecurringTasks::class)->locked($uid,function()use($r,$id,$token,$d,$uid){
   $fresh=PersonalAccessToken::whereKey($token->id)->lockForUpdate()->first();
   abort_unless($fresh&&hash_equals($fresh->token,$token->token),401);$r->user()->withAccessToken($fresh);$this->token($r);
   $task=$id===null?null:$this->tasksQuery($r)->findOrFail($id);
   $project=$this->projectsQuery($r)->findOrFail($task?->project_id??$d['project_id']);
   $key=$d['request_key'];$reason=$d['reason'];$expected=$d['expected_version']??null;
   $canonical=function($v)use(&$canonical){if(!is_array($v))return $v;if(!array_is_list($v))ksort($v);return array_map($canonical,$v);};
   $hash=hash('sha256',json_encode([$id,$canonical($d)],JSON_THROW_ON_ERROR));
   $old=DB::table('manager_changes')->where('token_id',$token->id)->where('request_key',$key)->first();
   if($old){abort_unless($old->fingerprint===$hash,409);$this->tasksQuery($r)->findOrFail($old->task_id);return ApiData::response(json_decode($old->result,true,512,JSON_THROW_ON_ERROR),$id===null?201:200);}
   if($task)abort_unless($task->version===(int)$expected,409);
   $before=$task?ApiData::task($task):null;
   unset($d['request_key'],$d['reason'],$d['expected_version'],$d['project_id']);
   if(isset($d['column'])){$d['board_column']=$d['column'];unset($d['column']);}
   if(!$task){$task=app(TaskOrder::class)->create($uid,['title'=>$d['title'],'project_id'=>$project->id]);}
   $task=app(TaskOrder::class)->update($uid,$task->id,$d);$after=ApiData::task($task);
   DB::table('manager_changes')->insert(['user_id'=>$uid,'token_id'=>$token->id,'project_id'=>$project->id,'task_id'=>$task->id,'request_key'=>$key,'fingerprint'=>$hash,'reason'=>$reason,'before'=>json_encode($before,JSON_THROW_ON_ERROR),'result'=>json_encode($after,JSON_THROW_ON_ERROR),'created_at'=>now()]);
   return ApiData::response($after,$id===null?201:200);
  });
 }
 public function create(Request $r){return $this->mutate($r,null);}
 public function update(Request $r,int $task){return $this->mutate($r,$task);}
}
