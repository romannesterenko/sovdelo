<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\{AuthController,WorkspaceController,SyncController,AttachmentsController};
use App\Http\Middleware\ApiAccess;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
Route::prefix('v1')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function(){
 Route::post('/auth/token',[AuthController::class,'login'])->middleware('throttle:api-login');
 Route::middleware(['auth:sanctum',ApiAccess::class,'throttle:workspace-api'])->group(function(){
  $details=\App\Http\Controllers\Api\ClientDetailsController::class;
  Route::get('/projects/{project}/details',[$details,'project'])->whereNumber('project');
  Route::patch('/projects/{project}/details',[$details,'update'])->whereNumber('project');
  Route::post('/projects/{project}/files',[$details,'upload'])->whereNumber('project')->name('api.project-files.upload');
  Route::put('/projects/{project}/cover',[$details,'cover'])->whereNumber('project');
  Route::get('/projects/{project}/files/{file}/preview',[$details,'preview'])->whereNumber('project')->whereNumber('file');
  Route::get('/projects/{project}/files/{file}',[$details,'download'])->whereNumber('project')->whereNumber('file');
  Route::delete('/projects/{project}/files/{file}',[$details,'deleteFile'])->whereNumber('project')->whereNumber('file');
  Route::post('/projects/{project}/credentials',[$details,'addCredential'])->whereNumber('project');
  Route::patch('/projects/{project}/credentials/{credential}',[$details,'updateCredential'])->whereNumber('project')->whereNumber('credential');
  Route::delete('/projects/{project}/credentials/{credential}',[$details,'deleteCredential'])->whereNumber('project')->whereNumber('credential');
  Route::post('/projects/{project}/credentials/{credential}/reveal',[$details,'reveal'])->whereNumber('project')->whereNumber('credential')->middleware('throttle:30,1');
  Route::put('/tasks/{task}/cover',[$details,'taskCover'])->whereNumber('task');
  Route::get('/tasks/{task}/files-details',[$details,'taskFiles'])->whereNumber('task');
  Route::get('/tasks/{task}/attachments/{attachment}/preview',[$details,'taskPreview'])->whereNumber('task')->whereNumber('attachment');
  Route::get('/tasks/{task}/comments',[SyncController::class,'comments'])->whereNumber('task');
  Route::get('/labels',[SyncController::class,'labels']);
  Route::get('/tasks/{task}/attachments',[AttachmentsController::class,'index'])->whereNumber('task');
  Route::post('/tasks/{task}/attachments',[AttachmentsController::class,'upload'])->whereNumber('task')->name('api.attachments.upload');
  Route::get('/tasks/{task}/attachments/{attachment}',[AttachmentsController::class,'download'])->whereNumber('task')->whereNumber('attachment');
  Route::get('/sync/tasks',[SyncController::class,'tasks']);
  Route::post('/sync/operations',[SyncController::class,'operation']);
  Route::get('/me',[AuthController::class,'me']);
  Route::delete('/auth/token',[AuthController::class,'logout']);
  Route::get('/auth/devices',[AuthController::class,'devices']);
  Route::delete('/auth/devices/{device}',[AuthController::class,'revoke'])->whereNumber('device')->middleware('throttle:6,1');
  Route::get('/projects',[WorkspaceController::class,'projects']);
  Route::post('/projects',[WorkspaceController::class,'createProject']);
  Route::get('/projects/{project}',[WorkspaceController::class,'showProject'])->whereNumber('project');
  Route::patch('/projects/{project}',[WorkspaceController::class,'updateProject'])->whereNumber('project');
  Route::post('/projects/{project}/{action}',[WorkspaceController::class,'projectLife'])->whereNumber('project')->whereIn('action',['archive','restore']);
  Route::get('/tasks',[WorkspaceController::class,'tasks']);
  Route::post('/tasks',[WorkspaceController::class,'createTask']);
  Route::get('/tasks/{task}',[WorkspaceController::class,'showTask'])->whereNumber('task');
  Route::patch('/tasks/{task}',[WorkspaceController::class,'updateTask'])->whereNumber('task');
  Route::delete('/tasks/{task}',[WorkspaceController::class,'delete'])->whereNumber('task');
  Route::post('/tasks/{task}/move',[WorkspaceController::class,'move'])->whereNumber('task');
  Route::post('/tasks/{task}/{action}',[WorkspaceController::class,'taskLife'])->whereNumber('task')->whereIn('action',['archive','restore']);
  Route::get('/columns',[WorkspaceController::class,'columns']);
  Route::put('/columns',[WorkspaceController::class,'saveColumns']);
  Route::get('/timer',[WorkspaceController::class,'timer']);
  Route::post('/tasks/{task}/timer',[WorkspaceController::class,'startTimer'])->whereNumber('task');
  Route::post('/timer/{session}/stop',[WorkspaceController::class,'stopTimer'])->whereNumber('session');
  Route::get('/tasks/{task}/time',[WorkspaceController::class,'time'])->whereNumber('task');
 });
});

Route::prefix('v1/agent')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
 ->middleware(['auth:sanctum',\App\Http\Middleware\AgentAccess::class,'throttle:workspace-api'])->group(function(){
 $c=\App\Http\Controllers\AgentWorkspaceController::class;
 Route::get('/context',[$c,'context']);Route::get('/tasks',[$c,'tasks']);
 Route::get('/tasks/{task}',[$c,'show'])->whereNumber('task');Route::post('/tasks',[$c,'create']);
 Route::post('/tasks/{task}/actions',[$c,'action'])->whereNumber('task');Route::get('/activity',[$c,'activity']);
});

Route::prefix('v1/agent')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
 ->middleware(['auth:sanctum',\App\Http\Middleware\AgentAccess::class,'throttle:workspace-api'])->group(function(){
 $controller=\App\Http\Controllers\AgentWorkspaceController::class;
 Route::post('/mcp',[\App\Http\Controllers\AgentMcpController::class,'handle']);
 Route::get('/context',[$controller,'context']);
 Route::get('/tasks',[$controller,'tasks']);
 Route::post('/tasks',[$controller,'create']);
 Route::get('/tasks/{task}',[$controller,'show'])->whereNumber('task');
 Route::post('/tasks/{task}/actions',[$controller,'action'])->whereNumber('task');
 Route::get('/activity',[$controller,'activity']);
});

Route::prefix('v1/manager')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
 ->middleware(['auth:sanctum','throttle:workspace-api'])->group(function(){
 $c=\App\Http\Controllers\Api\ManagerController::class;
 Route::get('/projects',[$c,'projects']);
 Route::get('/columns',[$c,'columns']);
 Route::get('/tasks',[$c,'tasks']);
 Route::get('/tasks/{task}',[$c,'show'])->whereNumber('task');
 Route::post('/tasks',[$c,'create']);
 Route::patch('/tasks/{task}',[$c,'update'])->whereNumber('task');
});

Route::post('/v1/manager/oauth/token',[\App\Http\Controllers\ManagerOAuthController::class,'token'])->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('throttle:20,1');
Route::match(['get','post'],'/v1/manager/mcp',[\App\Http\Controllers\Api\ManagerMcpController::class,'handle'])->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('throttle:120,1,mcp:');

Route::prefix('marketplaces')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->middleware('throttle:60,1')->group(function(){
 $c=\App\Http\Controllers\Api\MarketplaceController::class;
 Route::get('/me',[$c,'me']); Route::get('/settings',[$c,'settings']);
 Route::get('/clients',[$c,'clients']); Route::post('/clients',[$c,'createClient']); Route::post('/orders',[$c,'order']);
});
