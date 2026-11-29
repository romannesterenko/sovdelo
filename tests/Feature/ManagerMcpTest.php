<?php
namespace Tests\Feature;
use App\Models\{User,Project};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ManagerMcpTest extends TestCase {
 use RefreshDatabase;
 public function test_anonymous_mcp_discovery_requires_oauth():void {
 $url='/api/v1/manager/mcp';
 $challenge='Bearer resource_metadata="https://xn--b1aedylep.xn--p1ai/.well-known/oauth-protected-resource/api/v1/manager/mcp"';
 $this->getJson($url)->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 $rpc=['jsonrpc'=>'2.0','id'=>1,'method'=>'initialize','params'=>['protocolVersion'=>'2025-03-26','capabilities'=>(object)[],'clientInfo'=>['name'=>'diagnostics','version'=>'1.0']]];
 $this->postJson($url,$rpc)->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 $this->postJson($url,$rpc,['Authorization'=>'Bearer invalid-token'])->assertUnauthorized()->assertHeader('WWW-Authenticate',$challenge);
 }

 public function test_oauth_pkce_and_mcp_scope():void {
 $u=User::create(['name'=>'Owner','email'=>'oauth@example.com','password'=>'example-password-123'])->fresh();
 $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);Project::create(['user_id'=>$u->id,'name'=>'Denied']);
 $verifier=str_repeat('a',43);$callback=\App\Http\Controllers\ManagerOAuthController::CALLBACK;
 $params=['client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','state'=>'test-state'];
 $this->actingAs($u)->get('/manager/oauth/authorize?'.http_build_query($params))->assertOk();
 $response=$this->post('/manager/oauth/authorize',['projects'=>[$p->id]])->assertRedirect();parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);$this->assertSame('test-state',$query['state']);
 $body=['grant_type'=>'authorization_code','client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'code'=>$query['code'],'code_verifier'=>$verifier];
 $this->postJson('/api/v1/manager/oauth/token',array_replace($body,['code_verifier'=>str_repeat('b',43)]))->assertStatus(400);
 $token=$this->postJson('/api/v1/manager/oauth/token',$body)->assertOk()->json('access_token');
 $this->postJson('/api/v1/manager/oauth/token',$body)->assertStatus(400);
 $rpc=['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'sovdelo_projects','arguments'=>[]]];
 $this->postJson('/api/v1/manager/mcp',$rpc)->assertUnauthorized();
 $result=$this->postJson('/api/v1/manager/mcp',$rpc,['Authorization'=>'Bearer '.$token])->assertOk()->json('result.content.0.text');$this->assertCount(1,json_decode($result,true)['data']);
 $rpc['params']=['name'=>'sovdelo_create','arguments'=>['project_id'=>$p->id,'title'=>'MCP task','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()]];
 $result=$this->postJson('/api/v1/manager/mcp',$rpc,['Authorization'=>'Bearer '.$token])->assertOk()->json('result.content.0.text');$this->assertSame('MCP task',json_decode($result,true)['data']['title']);
 }
 public function test_oauth_refresh_rotation_and_revocation():void {
  $u=User::create(['name'=>'Owner','email'=>'refresh@example.com','password'=>'example-password-123'])->fresh();
  $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);
  $verifier=str_repeat('a',43);$callback=\App\Http\Controllers\ManagerOAuthController::CALLBACK;
  $params=['client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'response_type'=>'code','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256','state'=>'test-state'];
  $this->actingAs($u)->get('/manager/oauth/authorize?'.http_build_query($params))->assertOk();
  $response=$this->post('/manager/oauth/authorize',['projects'=>[$p->id]])->assertRedirect();parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);
  $url='/api/v1/manager/oauth/token';
  $first=$this->postJson($url,['grant_type'=>'authorization_code','client_id'=>'sovdelo-chatgpt','redirect_uri'=>$callback,'code'=>$query['code'],'code_verifier'=>$verifier])->assertOk()->json();
  $id=(int)explode('|',$first['access_token'])[0];
  $this->assertDatabaseHas('manager_oauth_refresh',['token_id'=>$id,'digest'=>hash('sha256',$first['refresh_token'])]);
  $this->travel(8)->days();
  $body=['grant_type'=>'refresh_token','client_id'=>'sovdelo-chatgpt','refresh_token'=>$first['refresh_token']];
  $this->postJson($url,array_replace($body,['client_id'=>'wrong']))->assertStatus(400);
  $second=$this->postJson($url,$body)->assertOk()->json();
  $this->assertNotSame($first['refresh_token'],$second['refresh_token']);
  $this->assertNotSame($first['access_token'],$second['access_token']);
  $this->assertSame($id,(int)explode('|',$second['access_token'])[0]);
  $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($first['access_token']));
  $this->assertSame(['manager:tasks','manager:project:'.$p->id],\Laravel\Sanctum\PersonalAccessToken::findToken($second['access_token'])->abilities);
  $this->postJson($url,$body)->assertStatus(400)->assertJson(['error'=>'invalid_grant']);
  $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($second['access_token']));
  $this->postJson($url,array_replace($body,['refresh_token'=>$second['refresh_token']]))->assertStatus(400);
  $this->assertDatabaseMissing('manager_oauth_refresh',['token_id'=>$id]);
 }
 public function test_project_write_requires_consent_and_grants_only_created_project():void {
 $u=User::create(['name'=>'Owner','email'=>'project-write@example.com','password'=>'example-password-123'])->fresh();
 $hidden=Project::create(['user_id'=>$u->id,'name'=>'Hidden']);
 $issue=function($abilities)use($u){$t=$u->createToken('test',$abilities,now()->addDay());$t->accessToken->auth_version=$u->auth_version;$t->accessToken->save();return $t->plainTextToken;};
 $read=$issue(['manager:tasks']);$write=$issue(['manager:tasks','manager:projects:write']);
 $call=function($token,$name,$args){return $this->postJson('/api/v1/manager/mcp',['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'sovdelo_'.$name,'arguments'=>$args]],['Authorization'=>'Bearer '.$token])->assertOk()->json('result');};
 $args=['name'=>'New project','description'=>'**Markdown**','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()];
 $this->assertTrue($call($read,'project_create',$args)['isError']);
 $result=$call($write,'project_create',$args);$p=json_decode($result['content'][0]['text'],true)['data'];
 $this->assertSame('**Markdown**',$p['description']);
 $this->assertSame($result,$call($write,'project_create',$args));
 $this->assertTrue($call($write,'project_create',array_replace($args,['name'=>'Changed']))['isError']);
 $this->assertTrue($call($write,'project',['project_id'=>$hidden->id])['isError']);
 $update=['project_id'=>$p['id'],'expected_version'=>$p['version'],'description'=>'Updated','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()];
 $updated=json_decode($call($write,'project_update',$update)['content'][0]['text'],true)['data'];$this->assertSame('Updated',$updated['description']);
 $this->assertTrue($call($write,'project_update',array_replace($update,['request_key'=>(string)\Illuminate\Support\Str::uuid()]))['isError']);
 $task=$call($write,'create',['project_id'=>$p['id'],'title'=>'New task','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()]);
 $this->assertSame('New task',json_decode($task['content'][0]['text'],true)['data']['title']);
 }
 public function test_project_cover_scope_version_replay_and_replacement():void {
  \Illuminate\Support\Facades\Storage::fake('local');
  $u=User::create(['name'=>'Owner','email'=>'cover-mcp@example.com','password'=>'example-password-123'])->fresh();
  $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);
  $hidden=Project::create(['user_id'=>$u->id,'name'=>'Hidden']);
  $issue=function($abilities)use($u){$t=$u->createToken('test',$abilities,now()->addDay());$t->accessToken->auth_version=$u->auth_version;$t->accessToken->save();return $t->plainTextToken;};
  $scope=['manager:tasks','manager:project:'.$p->id];$read=$issue($scope);$write=$issue([...$scope,'manager:projects:write']);
  $call=function($token,$args){return $this->postJson('/api/v1/manager/mcp',['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>'sovdelo_project_cover','arguments'=>$args]],['Authorization'=>'Bearer '.$token])->assertOk()->json('result');};
  $args=['project_id'=>$p->id,'expected_version'=>1,'image_base64'=>'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()];
  $this->assertTrue($call($read,$args)['isError']);
  $this->assertTrue($call($write,array_replace($args,['project_id'=>$hidden->id]))['isError']);
  $this->assertTrue($call($write,array_replace($args,['image_base64'=>base64_encode('not an image')]))['isError']);
  $result=$call($write,$args);$data=json_decode($result['content'][0]['text'],true)['data'];
  $this->assertSame(2,$data['version']);$this->assertNotNull($data['cover_url']);
  $this->assertSame($result,$call($write,$args));$this->assertDatabaseCount('project_attachments',1);
  $next=array_replace($args,['request_key'=>(string)\Illuminate\Support\Str::uuid()]);
  $this->assertTrue($call($write,$next)['isError']);
  $next['expected_version']=2;$replacement=json_decode($call($write,$next)['content'][0]['text'],true)['data'];
  $this->assertSame(3,$replacement['version']);$this->assertNotSame($data['cover_url'],$replacement['cover_url']);
  $this->assertDatabaseCount('project_attachments',2);$this->assertDatabaseCount('manager_project_changes',2);
  foreach(\App\Models\ProjectAttachment::all() as $a)\Illuminate\Support\Facades\Storage::disk('local')->assertExists($a->path);
 }
 public function test_file_cover_schema_scope_and_storage():void {
  \Illuminate\Support\Facades\Storage::fake('local');
  $u=User::create(['name'=>'Owner','email'=>'file-cover@example.com','password'=>'example-password-123'])->fresh();
  $p=Project::create(['user_id'=>$u->id,'name'=>'Allowed']);
  $hidden=Project::create(['user_id'=>$u->id,'name'=>'Hidden']);
  $issue=function($abilities)use($u){$t=$u->createToken('test',$abilities,now()->addDay());$t->accessToken->auth_version=$u->auth_version;$t->accessToken->save();return $t->plainTextToken;};
  $scope=['manager:tasks','manager:project:'.$p->id];$read=$issue($scope);$write=$issue([...$scope,'manager:projects:write']);
  $rpc=function($token,$method,$params=[]){return $this->postJson('/api/v1/manager/mcp',['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params],['Authorization'=>'Bearer '.$token])->assertOk()->json('result');};
  $tools=array_column($rpc($write,'tools/list')['tools'],null,'name');
  $schema=$tools['sovdelo_project_cover_file'];
  $this->assertSame(['image_file'],$schema['_meta']['openai/fileParams']);
  $this->assertFalse($schema['annotations']['readOnlyHint']);
  $this->assertSame(['download_url','file_id'],$schema['inputSchema']['properties']['image_file']['required']);
  $url='https://files.oaiusercontent.com/example';
  $args=['project_id'=>$p->id,'expected_version'=>1,'image_file'=>['download_url'=>$url,'file_id'=>'file_test'],'reason'=>'Test','request_key'=>(string)\Illuminate\Support\Str::uuid()];
  $call=fn($token,$args)=>$rpc($token,'tools/call',['name'=>'sovdelo_project_cover_file','arguments'=>$args]);
  $mock=$this->mock(\App\Services\ManagerCoverDownload::class);
  $mock->shouldReceive('fetch')->with($url)->twice()->andReturn(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
  $this->assertTrue($call($read,$args)['isError']);
  $this->assertTrue($call($write,array_replace($args,['project_id'=>$hidden->id]))['isError']);
  $result=$call($write,$args);
  $this->assertSame(2,json_decode($result['content'][0]['text'],true)['data']['version']);
  $this->assertSame($result,$call($write,$args));
  $this->assertDatabaseCount('project_attachments',1);
  $this->assertDatabaseCount('manager_project_changes',1);
 }
 public function test_file_cover_rejects_untrusted_urls():void {
  $service=new \App\Services\ManagerCoverDownload();
  $this->assertSame('files.oaiusercontent.com',$service->host('https://files.oaiusercontent.com/file?sig=example'));
  try {
   $service->host('https://unknown.example/private-path?sig=secret-token');
   $this->fail('Unsafe URL accepted');
  } catch (\Illuminate\Validation\ValidationException $e) {
   $this->assertSame(['Unsupported file host: unknown.example.'], $e->errors()['image_file']);
  }
  foreach(['http://files.oaiusercontent.com/file','https://127.0.0.1/','https://files.oaiusercontent.com.evil.example/','https://user@files.oaiusercontent.com/','https://files.oaiusercontent.com:8443/','https://other.blob.core.windows.net/'] as $url){
   try{$service->host($url);$this->fail('Unsafe URL accepted');}catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('image_file',$e->errors());}
  }
 }
}
