<?php
namespace Tests\Feature;
use App\Models\{User,Task,BoardColumn,Project};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class AndroidBoardTest extends TestCase {
 use RefreshDatabase;
 private function fixture():array {
  $user=User::create(['name'=>'Роман','email'=>'board@example.com','password'=>'example-password-123'])->fresh();
  app(\App\Services\BoardColumns::class)->ensure($user->id);
  BoardColumn::create(['user_id'=>$user->id,'key'=>'review','name'=>'Проверка','kind'=>'doing','sort_order'=>1536]);
  $issued=$user->createToken('Android',['workspace:read','workspace:write'],now()->addDay());$issued->accessToken->auth_version=$user->auth_version;$issued->accessToken->save();
  $task=Task::create(['user_id'=>$user->id,'title'=>'Перенос','status'=>'doing']);
  return [$user,$issued->plainTextToken,$task];
 }
 private function headers(string $token):array{
  // Each request must resolve the provided bearer token rather than a cached test guard.
  $this->app['auth']->forgetGuards();
  return ['Authorization'=>'Bearer '.$token];
 }
 public function test_columns_are_available_with_stable_keys_and_custom_names():void {
  [$user,$token]=$this->fixture();
  $response=$this->getJson('/api/v1/columns',$this->headers($token))->assertOk();
  $columns=collect($response->json('data'))->keyBy('key');
  $this->assertSame('Проверка',$columns['review']['name']);$this->assertSame('doing',$columns['review']['kind']);
  BoardColumn::where('user_id',$user->id)->where('key','review')->update(['name'=>'На проверке']);
  $next=collect($this->getJson('/api/v1/columns',$this->headers($token))->json('data'))->keyBy('key');$this->assertSame('На проверке',$next['review']['name']);
 }
 public function test_move_between_same_kind_columns_is_idempotent_and_only_changes_moved_task():void {
  [$user,$token,$task]=$this->fixture();
  $other=Task::create(['user_id'=>$user->id,'title'=>'В столбце','status'=>'doing']);$other->board_column='review';$other->sort_order=4096;$other->save();
  $before=$other->version;$uuid=(string)Str::uuid();$body=['operation_uuid'=>$uuid,'kind'=>'column','task_id'=>$task->id,'expected_version'=>$task->version,'column'=>'review'];
  $first=$this->postJson('/api/v1/sync/operations',$body,$this->headers($token))->assertOk()->assertJsonPath('data.task.column','review')->assertJsonPath('data.task.status','doing')->json('data');
  $this->assertGreaterThan(4096,$first['task']['sort_order']);
  $this->postJson('/api/v1/sync/operations',$body,$this->headers($token))->assertOk()->assertJsonPath('data.task.version',$first['task']['version']);
  $this->assertSame($before,$other->fresh()->version);
  $this->postJson('/api/v1/sync/operations',[...$body,'column'=>'done'],$this->headers($token))->assertConflict();
 }
 public function test_sync_reorders_within_column_and_replays_receipt():void {
  [$user,$token,$task]=$this->fixture();
  $other=Task::create(['user_id'=>$user->id,'title'=>'Вторая','status'=>'doing']);
  $other->sort_order=4096;$other->save();
  $body=['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$other->id,'expected_version'=>$other->version,'column'=>'doing','before_id'=>$task->id];
  $first=$this->postJson('/api/v1/sync/operations',$body,$this->headers($token))->assertOk()->json('data');
  $this->assertLessThan($task->fresh()->sort_order,$other->fresh()->sort_order);
  $this->postJson('/api/v1/sync/operations',$body,$this->headers($token))->assertOk()->assertJsonPath('data.task.version',$first['task']['version']);
  $body['operation_uuid']=(string)Str::uuid();$body['expected_version']=$other->fresh()->version;$body['before_id']=null;
  $this->postJson('/api/v1/sync/operations',$body,$this->headers($token))->assertOk();
  $this->assertGreaterThan($task->fresh()->sort_order,$other->fresh()->sort_order);
 }
 public function test_stale_version_and_missing_or_foreign_columns_do_not_move_task():void {
  [$user,$token,$task]=$this->fixture();
  $other=User::create(['name'=>'Другой','email'=>'foreign@example.com','password'=>'example-password-123']);
  BoardColumn::create(['user_id'=>$other->id,'key'=>'private','name'=>'Чужой','kind'=>'doing','sort_order'=>0]);
  foreach(['missing','private'] as $key){$this->postJson('/api/v1/sync/operations',['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$task->id,'expected_version'=>$task->version,'column'=>$key],$this->headers($token))->assertUnprocessable();}
  $task->title='Обновлено';$task->save();
  $this->postJson('/api/v1/sync/operations',['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$task->id,'expected_version'=>1,'column'=>'review'],$this->headers($token))->assertConflict();
  $this->assertSame('doing',$task->fresh()->board_column);
 }
 public function test_read_tokens_and_foreign_tasks_cannot_move():void {
  [$user,$token,$task]=$this->fixture();
  $read=$user->createToken('Read',['workspace:read'],now()->addDay());$read->accessToken->auth_version=$user->auth_version;$read->accessToken->save();
  $body=['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$task->id,'expected_version'=>1,'column'=>'done'];
  $this->postJson('/api/v1/sync/operations',$body,$this->headers($read->plainTextToken))->assertForbidden();
  $other=User::create(['name'=>'Другой','email'=>'private@example.com','password'=>'example-password-123']);$foreign=Task::create(['user_id'=>$other->id,'title'=>'Чужая']);
  $this->postJson('/api/v1/sync/operations',[...$body,'task_id'=>$foreign->id],$this->headers($token))->assertNotFound();
 }
 public function test_archived_tasks_and_projects_are_protected():void {
  [$user,$token,$task]=$this->fixture();$task->archived_at=now();$task->save();
  $this->postJson('/api/v1/sync/operations',['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$task->id,'expected_version'=>$task->version,'column'=>'done'],$this->headers($token))->assertUnprocessable();
  $project=Project::create(['user_id'=>$user->id,'name'=>'Архив']);$project->archived_at=now();$project->save();
  $task->archived_at=null;$task->project_id=$project->id;$task->save();
  $this->postJson('/api/v1/sync/operations',['operation_uuid'=>(string)Str::uuid(),'kind'=>'column','task_id'=>$task->id,'expected_version'=>$task->version,'column'=>'done'],$this->headers($token))->assertUnprocessable();
 }
}
