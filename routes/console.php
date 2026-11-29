<?php
use Illuminate\Support\Facades\{Artisan,Schedule};
Artisan::command('sovdelo:recurring',function(){
 $count=0;\App\Models\User::select('id')->orderBy('id')->chunkById(100,function($users)use(&$count){foreach($users as $u)$count+=app(\App\Services\RecurringTasks::class)->generate($u->id);});
 $this->info("Создано повторяющихся задач: {$count}");
})->purpose('Создать наступившие повторяющиеся задачи');
Schedule::command('sovdelo:recurring')->everyMinute()->withoutOverlapping();

Artisan::command('sovdelo:reminders {--queue : Отправить обработку в очередь}',function(){
 $queued=(bool)$this->option('queue');$count=0;
 \App\Models\User::select('id')->orderBy('id')->chunkById(100,function($users)use($queued,&$count){foreach($users as $u){if($queued)\App\Jobs\GenerateTaskReminders::dispatch($u->id);else $count+=app(\App\Services\TaskReminders::class)->generate($u->id);}});
 $this->info($queued?'Обработка напоминаний поставлена в очередь.':"Создано уведомлений: {$count}");
})->purpose('Обработать напоминания задач');
Schedule::command('sovdelo:reminders')->everyMinute()->withoutOverlapping()->appendOutputTo(storage_path('logs/reminders.log'));

Artisan::command('sovdelo:manager-token {user : ID владельца} {projects* : ID разрешённых проектов} {--days=30}',function(){
 $uid=(int)$this->argument('user');$ids=$this->argument('projects');$days=filter_var($this->option('days'),FILTER_VALIDATE_INT);
 if(!$days||$days>90||$days<1||!$ids||array_filter($ids,fn($v)=>!preg_match('/^[1-9][0-9]*$/D',$v))){$this->error('Укажите проекты и срок 1–90 дней.');return 1;}
 $ids=array_unique(array_map('intval',$ids));
 return app(\App\Services\RecurringTasks::class)->locked($uid,function()use($uid,$ids,$days){
  $u=\App\Models\User::findOrFail($uid);
  if(\App\Models\Project::where('user_id',$uid)->whereNull('archived_at')->whereIn('id',$ids)->count()!==count($ids)){$this->error('Недоступный проект.');return 1;}
  $issued=$u->createToken('ChatGPT manager',array_merge(['manager:tasks'],array_map(fn($id)=>'manager:project:'.$id,$ids)),now()->addDays($days));
  $issued->accessToken->auth_version=$u->auth_version;$issued->accessToken->save();
  $this->info('ID токена: '.$issued->accessToken->id);$this->line($issued->plainTextToken);return 0;
 });
});
Artisan::command('sovdelo:manager-revoke {user} {token}',function(){
 return app(\App\Services\RecurringTasks::class)->locked((int)$this->argument('user'),function(){
  $u=\App\Models\User::findOrFail((int)$this->argument('user'));
  $t=$u->tokens()->findOrFail((int)$this->argument('token'));
  if(!in_array('manager:tasks',$t->abilities??[],true))return 1;
  $t->delete();$this->info('Токен отозван.');return 0;
 });
});
