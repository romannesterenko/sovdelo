<?php
namespace Tests\Feature;
use App\Models\{User,Project,Task,ProjectCredential,ProjectAttachment};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Storage,DB};
use Illuminate\Support\Str;
use Tests\TestCase;
class AndroidWebsiteParityTest extends TestCase {
 use RefreshDatabase;
 private const PNG='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGOwWFz+HwAEuwJScO11XwAAAABJRU5ErkJggg==';
 private function fixture():array {Storage::fake('local');$u=User::create(['name'=>'Роман','email'=>'android-parity@example.com','password'=>'test-password-long'])->fresh();$p=Project::create(['user_id'=>$u->id,'name'=>'СовДело','description'=>'Описание проекта']);$t=Task::create(['user_id'=>$u->id,'project_id'=>$p->id,'title'=>'Задача']);$issued=$u->createToken('Android',['workspace:read','workspace:write'],now()->addDay());$issued->accessToken->auth_version=$u->auth_version;$issued->accessToken->save();return [$u,$p,$t,$issued->plainTextToken];}
 private function callApi(string $method,string $path,string $token,array $body=[]){$this->app['auth']->forgetGuards();return $this->json($method,'/api/v1/'.$path,$body,['Authorization'=>'Bearer '.$token]);}
 private function image(){return UploadedFile::fake()->createWithContent('cover.png',base64_decode(self::PNG));}
 public function test_project_info_files_and_secrets_work_through_owner_device_api():void {
  [$u,$p,$t,$token]=$this->fixture();$c=ProjectCredential::create(['project_id'=>$p->id,'name'=>'SSH','kind'=>'server','secret'=>'private-secret']);
  $this->callApi('GET','projects',$token)->assertOk()->assertJsonPath('data.0.description','Описание проекта');
  $response=$this->callApi('GET','projects/'.$p->id.'/details',$token)->assertOk();$this->assertStringNotContainsString('private-secret',$response->getContent());
  $this->callApi('POST','projects/'.$p->id.'/credentials/'.$c->id.'/reveal',$token)->assertOk()->assertJsonPath('data.secret','private-secret')->assertHeader('Cache-Control','no-store, private');
  $this->app['auth']->forgetGuards();$this->post('/api/v1/projects/'.$p->id.'/files',['expected_version'=>$p->fresh()->version,'file'=>$this->image()],['Authorization'=>'Bearer '.$token,'Accept'=>'application/json'])->assertOk();$f=ProjectAttachment::firstOrFail();
  $this->callApi('GET','projects/'.$p->id.'/details',$token)->assertOk()->assertJsonPath('data.files.0.preview_url','/api/v1/projects/'.$p->id.'/files/'.$f->id.'/preview');
  $this->callApi('GET','projects/'.$p->id.'/files/'.$f->id.'/preview',$token)->assertOk()->assertHeader('Content-Type','image/png');
 }
 public function test_foreign_tokens_and_read_only_tokens_cannot_modify_or_reveal_secrets():void {
  [$u,$p,$t,$token]=$this->fixture();$c=ProjectCredential::create(['project_id'=>$p->id,'name'=>'SSH','kind'=>'server','secret'=>'private-secret']);
  $other=User::create(['name'=>'Другой','email'=>'other-android-parity@example.com','password'=>'test-password-long'])->fresh();$issued=$other->createToken('Другой',['workspace:read','workspace:write'],now()->addDay());$issued->accessToken->auth_version=$other->auth_version;$issued->accessToken->save();
  $this->callApi('GET','projects/'.$p->id.'/details',$issued->plainTextToken)->assertNotFound();$this->callApi('POST','projects/'.$p->id.'/credentials/'.$c->id.'/reveal',$issued->plainTextToken)->assertNotFound();
  $read=$u->createToken('Read',['workspace:read'],now()->addDay());$read->accessToken->auth_version=$u->auth_version;$read->accessToken->save();
  $this->callApi('GET','projects/'.$p->id.'/details',$read->plainTextToken)->assertOk();$this->callApi('POST','projects/'.$p->id.'/credentials/'.$c->id.'/reveal',$read->plainTextToken)->assertForbidden();
 }
 public function test_task_cover_and_planned_date_roundtrip_without_rewriting_existing_fields():void {
  [$u,$p,$t,$token]=$this->fixture();$this->actingAs($u,'web')->postJson('/tasks/'.$t->id.'/attachments',['file'=>$this->image()])->assertSuccessful();$this->app['auth']->forgetGuards();
  $this->callApi('GET','tasks/'.$t->id,$token)->assertOk()->assertJsonPath('data.cover.url','/api/v1/tasks/'.$t->id.'/attachments/'.$t->fresh()->cover_attachment_id.'/preview');
  $this->callApi('PUT','tasks/'.$t->id.'/cover',$token,['attachment_id'=>null,'expected_version'=>$t->fresh()->version])->assertOk()->assertJsonPath('data.cover',null);
  $key=(string)Str::uuid();$body=['operation_uuid'=>$key,'kind'=>'edit','task_id'=>$t->id,'expected_version'=>$t->fresh()->version,'fields'=>['planned_date'=>'2026-12-01']];
  $this->callApi('POST','sync/operations',$token,$body)->assertOk()->assertJsonPath('data.task.planned_date','2026-12-01');
  $this->callApi('POST','sync/operations',$token,$body)->assertOk();$this->assertSame(1,DB::table('api_requests')->where('request_key',$key)->count());
  $this->assertSame('Задача',$t->fresh()->title);
 }
}
