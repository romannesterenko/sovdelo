<?php
use App\Models\{User,Project,Task};
use App\Services\TaskOrder;
use App\Services\TaskTimer;
use App\Http\Controllers\TaskDetailsController;
use App\Http\Controllers\TaskLifecycleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Route};
use Illuminate\Validation\{Rule,ValidationException};

Route::view('/', 'app');
Route::get('/crm', [\App\Http\Controllers\Crm\DashboardController::class,'index'])->middleware(['auth', \App\Http\Middleware\EnsureAccountSession::class]);
Route::middleware(['auth', \App\Http\Middleware\EnsureAccountSession::class])->prefix('crm')->group(function(){
 $items=\App\Http\Controllers\Crm\DealItemsController::class;
 Route::post('/deals/{id}/items',[$items,'change'])->whereNumber('id');
 Route::match(['put','delete'],'/deals/{id}/items/{item}',[$items,'change'])->whereNumber(['id','item']);
 $templates=\App\Http\Controllers\Crm\DocumentTemplatesController::class;
 Route::get('/documents/templates',[$templates,'index']);
 Route::post('/documents/templates',[$templates,'save']);
 Route::put('/documents/templates/{id}',[$templates,'save'])->whereNumber('id');
 $docs=\App\Http\Controllers\Crm\DocumentsController::class;
 Route::get('/documents',[$docs,'index']);
 Route::post('/documents',[$docs,'save']);
 Route::put('/documents/{id}',[$docs,'save'])->whereNumber('id');
 $finance=\App\Http\Controllers\Crm\FinanceController::class;
 Route::get('/finance',[$finance,'index']);
 Route::post('/finance/cash',[$finance,'cash']);
 Route::put('/finance/cash/{id}/status',[$finance,'cashStatus'])->whereNumber('id');
 Route::post('/finance',[$finance,'create']);
 Route::post('/finance/{id}/payments',[$finance,'pay'])->whereNumber('id');
 $catalog=\App\Http\Controllers\Crm\CatalogController::class;
 Route::get('/catalog',[$catalog,'index']);
 Route::post('/catalog',[$catalog,'save']);
 Route::post('/catalog/bulk-category',[$catalog,'bulkCategory']);
 Route::post('/catalog/categories',[$catalog,'categorySave']);
 Route::put('/catalog/{id}',[$catalog,'save'])->whereNumber('id');
 Route::put('/catalog/{id}/archive',[$catalog,'archive'])->whereNumber('id');
 Route::get('/calendar',[\App\Http\Controllers\Crm\ActivitiesController::class,'index']);
 Route::post('/calendar',[\App\Http\Controllers\Crm\ActivitiesController::class,'save']);
 Route::put('/calendar/{id}',[\App\Http\Controllers\Crm\ActivitiesController::class,'save'])->whereNumber('id');
 Route::put('/calendar/{id}/complete',[\App\Http\Controllers\Crm\ActivitiesController::class,'complete'])->whereNumber('id');
 Route::get('/deals',[\App\Http\Controllers\Crm\PipelinesController::class,'index']);
 Route::get('/deals/{id}',[\App\Http\Controllers\Crm\DealsController::class,'show'])->whereNumber('id');
 Route::put('/deals/{id}',[\App\Http\Controllers\Crm\DealsController::class,'update'])->whereNumber('id');
 Route::post('/deals',[\App\Http\Controllers\Crm\DealsController::class,'store']);
 Route::put('/deals/{id}/stage',[\App\Http\Controllers\Crm\DealsController::class,'move'])->whereNumber('id');
 Route::post('/pipelines',[\App\Http\Controllers\Crm\PipelinesController::class,'store']);
 Route::put('/pipelines/{id}',[\App\Http\Controllers\Crm\PipelinesController::class,'update'])->whereNumber('id');
 Route::match(['post','delete'],'/clients/{id}/links/{kind}',[\App\Http\Controllers\Crm\LinksController::class,'change'])->whereNumber('id')->whereIn('kind',['tasks','projects']);
 Route::get('/tags', [\App\Http\Controllers\Crm\TagsController::class,'index']);
 Route::post('/tags', [\App\Http\Controllers\Crm\TagsController::class,'save']);
 Route::put('/tags/{id}', [\App\Http\Controllers\Crm\TagsController::class,'save'])->whereNumber('id');
 Route::put('/clients/{id}/tags', [\App\Http\Controllers\Crm\TagsController::class,'assign'])->whereNumber('id');
 Route::get('/clients', [\App\Http\Controllers\Crm\ClientsController::class,'index']);
 Route::get('/clients/create', [\App\Http\Controllers\Crm\ClientsController::class,'create']);
 Route::post('/clients', [\App\Http\Controllers\Crm\ClientsController::class,'store']);
 Route::get('/clients/{id}', [\App\Http\Controllers\Crm\ClientsController::class,'show'])->whereNumber('id');
 Route::put('/clients/{id}', [\App\Http\Controllers\Crm\ClientsController::class,'update'])->whereNumber('id');
 Route::put('/clients/{id}/archive', [\App\Http\Controllers\Crm\ClientsController::class,'archive'])->whereNumber('id');
 Route::post('/clients/{id}/contacts/import-legacy', [\App\Http\Controllers\Crm\ContactsController::class,'importLegacy'])->whereNumber('id');
 Route::post('/clients/{id}/contacts', [\App\Http\Controllers\Crm\ContactsController::class,'save'])->whereNumber('id');
 Route::put('/clients/{id}/contacts/{contact}', [\App\Http\Controllers\Crm\ContactsController::class,'save'])->whereNumber(['id','contact']);
 Route::delete('/clients/{id}/contacts/{contact}', [\App\Http\Controllers\Crm\ContactsController::class,'delete'])->whereNumber(['id','contact']);
 Route::get('/shop', [\App\Http\Controllers\Crm\ShopController::class,'index']);
 $shop=\App\Http\Controllers\Crm\ShopController::class;
 $suppliers=\App\Http\Controllers\Crm\SuppliersController::class;
 Route::get('/shop/suppliers',[$suppliers,'index']);
 Route::get('/shop/suppliers/{id}',[$suppliers,'show'])->whereNumber('id');
 Route::post('/shop/suppliers',[$suppliers,'save']);
 Route::put('/shop/suppliers/{id}',[$suppliers,'save'])->whereNumber('id');
 $invoices=\App\Http\Controllers\Crm\InvoicesController::class;
 Route::get('/shop/invoices',[$invoices,'index']);
 Route::post('/shop/invoices',[$invoices,'upload']);
 Route::get('/shop/invoices/{id}/file',[$invoices,'file'])->whereNumber('id');
 Route::get('/shop/invoices/{id}/pages/{page}',[$invoices,'page'])->whereNumber(['id','page']);
 Route::get('/shop/invoices/{id}/progress',[$invoices,'progress'])->whereNumber('id');
 Route::post('/shop/invoices/{id}/recognize',[$invoices,'recognize'])->whereNumber('id');
 $sales=\App\Http\Controllers\Crm\SalesController::class;
 Route::get('/shop/sales',[$sales,'index']);
 Route::get('/shop/sales/new',[$sales,'form']);
 Route::get('/shop/sales/search',[$sales,'search']);
 Route::get('/shop/sales/{id}',[$sales,'show'])->whereNumber('id');
 Route::post('/shop/sales/recover',[$sales,'recover']);
 Route::post('/shop/sales',[$sales,'save']);
 Route::post('/shop/sales/{id}/cancel',[$sales,'cancel'])->whereNumber('id');
 $purchases=\App\Http\Controllers\Crm\PurchasesController::class;
 Route::get('/shop/purchases',[$purchases,'index']);
 Route::get('/shop/purchases/new',[$purchases,'form']);
 Route::get('/shop/purchases/{id}',[$purchases,'form'])->whereNumber('id');
 Route::post('/shop/purchases',[$purchases,'save']);
 Route::put('/shop/purchases/{id}',[$purchases,'save'])->whereNumber('id');
 Route::get('/shop/purchases/{id}/catalog',[$purchases,'catalogPreview'])->whereNumber('id');
 Route::post('/shop/purchases/{id}/catalog',[$purchases,'catalogCreate'])->whereNumber('id');
 Route::put('/shop/purchases/{id}/status',[$purchases,'status'])->whereNumber('id');
 Route::get('/shop/settings',[$shop,'settings']);
 Route::put('/shop/settings/numbering',[$shop,'numbering']);
 Route::post('/shop/settings/{kind}',[$shop,'save']);
 Route::put('/shop/settings/{kind}/{id}',[$shop,'save'])->whereNumber('id');
 Route::get('/preferences', [\App\Http\Controllers\Crm\SettingsController::class,'page']);
 Route::get('/settings', [\App\Http\Controllers\Crm\SettingsController::class,'show']);
 Route::put('/settings', [\App\Http\Controllers\Crm\SettingsController::class,'update']);
});
Route::get('/session',fn(Request $r)=>['user'=>$r->user(),'csrf'=>csrf_token()])->middleware(\App\Http\Middleware\EnsureAccountSession::class);
Route::post('/register',function(Request $r){
 $r->merge(['email'=>strtolower((string)$r->input('email'))]);
 $data=$r->validate(['name'=>'required|string|max:120','email'=>'required|email|max:254|unique:users,email','password'=>'required|string|min:10|max:128|confirmed']);
 $data['email']=strtolower($data['email']);
 $u=User::create($data)->fresh();Auth::login($u);$r->session()->regenerate();$r->session()->put('account_auth_version_'.$u->id,(int)$u->auth_version);
 return response()->json(['user'=>$u,'csrf'=>csrf_token()],201);
})->middleware('throttle:6,1');
Route::post('/login',function(Request $r){
 $r->merge(['email'=>strtolower((string)$r->input('email'))]);
 $d=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:128']);
 if(!Auth::attempt($d,true))throw ValidationException::withMessages(['email'=>'Неверный email или пароль.']);
 $r->session()->regenerate();$r->session()->put('account_auth_version_'.$r->user()->id,(int)$r->user()->auth_version);return ['user'=>$r->user(),'csrf'=>csrf_token()];
})->middleware('throttle:6,1');
Route::post('/logout',function(Request $r){Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return ['csrf'=>csrf_token()];})->middleware('auth');
Route::middleware(['auth',\App\Http\Middleware\EnsureAccountSession::class])->group(function(){
 Route::get('/transfer/export',[\App\Http\Controllers\DataTransferController::class,'export'])->middleware('throttle:6,1');
 Route::post('/transfer/preview',[\App\Http\Controllers\DataTransferController::class,'preview'])->middleware('throttle:10,1');
 Route::post('/transfer/import',[\App\Http\Controllers\DataTransferController::class,'import'])->middleware('throttle:6,1');
 Route::put('/board-columns',[\App\Http\Controllers\BoardColumnsController::class,'save']);
 Route::get('/account/api-devices',fn(Request $r)=>['items'=>app(\App\Services\ApiDevices::class)->listing($r->user())]);
 Route::post('/account/api-devices/{device}/revoke',function(Request $r,int $device){$d=$r->validate(['current_password'=>'required|string|max:128']);app(\App\Services\ApiDevices::class)->revoke($r->user()->id,$device,$d['current_password']);return ['revoked'=>true];})->whereNumber('device')->middleware('throttle:6,1');
 Route::get('/account/managers',[\App\Http\Controllers\ManagerAccessController::class,'index']);
 Route::get('/account/managers/history',[\App\Http\Controllers\ManagerAccessController::class,'history']);
 Route::post('/account/managers/{manager}/revoke',[\App\Http\Controllers\ManagerAccessController::class,'revoke'])->whereNumber('manager')->middleware('throttle:6,1');
 Route::get('/account',[\App\Http\Controllers\AccountController::class,'profile']);
 Route::patch('/account',[\App\Http\Controllers\AccountController::class,'update']);
 Route::put('/account/password',[\App\Http\Controllers\AccountController::class,'password'])->middleware('throttle:6,1');
 Route::get('/account/sessions',[\App\Http\Controllers\AccountController::class,'sessions']);
 Route::post('/account/sessions/{session}/revoke',[\App\Http\Controllers\AccountController::class,'revoke'])->middleware('throttle:6,1');

 Route::get('/notifications/settings',[\App\Http\Controllers\TaskNotificationsController::class,'settings']);
 Route::put('/notifications/settings',[\App\Http\Controllers\TaskNotificationsController::class,'saveSettings']);
 Route::get('/notifications',[\App\Http\Controllers\TaskNotificationsController::class,'index']);
 Route::post('/notifications/read-all',[\App\Http\Controllers\TaskNotificationsController::class,'readAll']);
 Route::post('/notifications/{notification}/read',[\App\Http\Controllers\TaskNotificationsController::class,'read']);
 Route::get('/tasks/{task}/reminder',[\App\Http\Controllers\TaskNotificationsController::class,'reminder']);
 Route::put('/tasks/{task}/reminder',[\App\Http\Controllers\TaskNotificationsController::class,'saveReminder']);

 Route::get('/task-series',[\App\Http\Controllers\TaskSeriesController::class,'index']);
 Route::post('/task-series',[\App\Http\Controllers\TaskSeriesController::class,'store']);
 Route::patch('/task-series/{series}',[\App\Http\Controllers\TaskSeriesController::class,'update']);

 Route::get('/timer',fn(Request $r)=>app(TaskTimer::class)->snapshot($r->user()->id));
 Route::post('/tasks/{task}/timer',function(Request $r,int $task){$d=$r->validate(['request_key'=>'required|uuid']);return app(TaskTimer::class)->start($r->user()->id,$task,$d['request_key']);});
 Route::post('/timer/{session}/stop',function(Request $r,int $session){$d=$r->validate(['reason'=>['required',Rule::in(['pause','stop'])]]);return app(TaskTimer::class)->stop($r->user()->id,$session,$d['reason']);});
 Route::get('/tasks/{task}/time',fn(Request $r,int $task)=>app(TaskTimer::class)->history($r->user()->id,$task));
 Route::patch('/timer/{session}',function(Request $r,int $session){$d=$r->validate(['seconds'=>'required|integer|min:0|max:604800','reason'=>'required|string|min:3|max:500']);return app(TaskTimer::class)->adjust($r->user()->id,$session,$d['seconds'],$d['reason']);});

 Route::patch('/preferences',function(Request $r){$d=$r->validate(['timezone'=>['required',Rule::in(\DateTimeZone::listIdentifiers())]]);$u=$r->user();$u->timezone=$d['timezone'];$u->save();return ['user'=>$u];});

 Route::get('/lifecycle',[TaskLifecycleController::class,'index']);
 Route::post('/tasks/{task}/archive',[TaskLifecycleController::class,'archive']);
 Route::post('/tasks/{task}/restore',[TaskLifecycleController::class,'restore']);
 Route::post('/projects/{project}/archive',[TaskLifecycleController::class,'archiveProject']);
 Route::post('/projects/{project}/restore',[TaskLifecycleController::class,'restoreProject']);

 // Project dossier: session-authenticated, deliberately separate from device/agent APIs.
 $pc=\App\Http\Controllers\ProjectDetailsController::class;
 Route::get('/projects/{project}/details',[$pc,'show'])->whereNumber('project');
 Route::patch('/projects/{project}/details',[$pc,'update'])->whereNumber('project');
 Route::put('/projects/{project}/cover',[$pc,'cover'])->whereNumber('project');
 Route::post('/projects/{project}/files',[$pc,'upload'])->whereNumber('project');
 Route::get('/projects/{project}/files/{file}/preview',[$pc,'preview'])->whereNumber('project')->whereNumber('file');
 Route::get('/projects/{project}/files/{file}',[$pc,'download'])->whereNumber('project')->whereNumber('file');
 Route::delete('/projects/{project}/files/{file}',[$pc,'deleteFile'])->whereNumber('project')->whereNumber('file');
 Route::post('/projects/{project}/credentials',[$pc,'addCredential'])->whereNumber('project');
 Route::patch('/projects/{project}/credentials/{credential}',[$pc,'updateCredential'])->whereNumber('project')->whereNumber('credential');
 Route::delete('/projects/{project}/credentials/{credential}',[$pc,'deleteCredential'])->whereNumber('project')->whereNumber('credential');
 Route::post('/projects/{project}/credentials/{credential}/reveal',[$pc,'reveal'])->whereNumber('project')->whereNumber('credential')->middleware('throttle:30,1');

 Route::get('/labels',[TaskDetailsController::class,'labels']);
 Route::post('/labels',[TaskDetailsController::class,'createLabel']);
 Route::get('/tasks/{task}/details',[TaskDetailsController::class,'show']);
 Route::put('/tasks/{task}/cover',[TaskDetailsController::class,'cover'])->whereNumber('task');
 Route::get('/tasks/{task}/attachments/{attachment}/preview',[TaskDetailsController::class,'preview'])->whereNumber('task')->whereNumber('attachment');
 Route::put('/tasks/{task}/labels',[TaskDetailsController::class,'setLabels']);
 Route::post('/tasks/{task}/comments',[TaskDetailsController::class,'comment']);
 Route::patch('/tasks/{task}/comments/{comment}',[TaskDetailsController::class,'editComment']);
 Route::delete('/tasks/{task}/comments/{comment}',[TaskDetailsController::class,'deleteComment']);
 Route::post('/tasks/{task}/attachments',[TaskDetailsController::class,'upload']);
 Route::get('/tasks/{task}/attachments/{attachment}',[TaskDetailsController::class,'download']);
 Route::delete('/tasks/{task}/attachments/{attachment}',[TaskDetailsController::class,'deleteFile']);

 Route::get('/data',function(Request $r){$columns=app(\App\Services\BoardColumns::class)->all($r->user()->id);app(\App\Services\RecurringTasks::class)->generate($r->user()->id);return ['columns'=>$columns,'projects'=>Project::where('user_id',$r->user()->id)->whereNull('archived_at')->orderBy('id')->get(),'tasks'=>Task::where('user_id',$r->user()->id)->activeBoard()->orderBy('sort_order')->orderBy('id')->get()];});
 Route::post('/projects',function(Request $r){$d=$r->validate(['name'=>'required|string|max:120']);return Project::create($d+['user_id'=>$r->user()->id]);});
 Route::post('/tasks',function(Request $r){
  $d=$r->validate(['title'=>'required|string|max:240','project_id'=>['nullable',Rule::exists('projects','id')->where('user_id',$r->user()->id)->whereNull('archived_at')],'due_date'=>'nullable|date_format:Y-m-d','planned_date'=>'nullable|date_format:Y-m-d']);
  return response()->json(app(TaskOrder::class)->create($r->user()->id,$d),201);
 });
 Route::post('/tasks/{task}/move',function(Request $r,Task $task){
  abort_unless($task->user_id===$r->user()->id,404);
  $d=$r->validate(['status'=>['required_without:column',Rule::in(['todo','doing','done'])],'column'=>'nullable|string|max:40','before_id'=>'nullable|integer|min:1']);
  return ['tasks'=>app(TaskOrder::class)->move($r->user()->id,$task->id,$d['status']??'todo',isset($d['before_id'])?(int)$d['before_id']:null,$d['column']??null)];
 });
 Route::patch('/tasks/{task}',function(Request $r,Task $task){
  abort_unless($task->user_id===$r->user()->id,404);
  $d=$r->validate(['expected_version'=>'sometimes|integer|min:1','title'=>'sometimes|required|string|max:240','project_id'=>['nullable',Rule::exists('projects','id')->where('user_id',$r->user()->id)->whereNull('archived_at')],'description'=>'nullable|string|max:20000','board_column'=>'sometimes|required|string|max:40','status'=>['sometimes',Rule::in(['todo','doing','done'])],'priority'=>['sometimes',Rule::in(['normal','high'])],'due_date'=>'nullable|date_format:Y-m-d','planned_date'=>'nullable|date_format:Y-m-d','checklist'=>'sometimes|array|max:100','checklist.*'=>'required|array:text,done','checklist.*.text'=>'required|string|max:500','checklist.*.done'=>'required|boolean']);
  return app(TaskOrder::class)->update($r->user()->id,$task->id,$d);
 });
 Route::delete('/tasks/{task}',function(Request $r,Task $task){abort_unless($task->user_id===$r->user()->id,404);app(TaskOrder::class)->delete($r->user()->id,$task->id);return response()->noContent();});
});

Route::prefix('project-control')->middleware(['auth',\App\Http\Middleware\EnsureAccountSession::class])->group(function(){
 $c=\App\Http\Controllers\AgentWorkspaceController::class;
 Route::get('/',[$c,'ownerIndex']);Route::get('/projects/{project}',[$c,'ownerProject'])->whereNumber('project');
 Route::post('/agents',[$c,'ownerIssue'])->middleware('throttle:6,1');
 Route::post('/agents/{agent}/revoke',[$c,'ownerRevoke'])->whereNumber('agent')->middleware('throttle:6,1');
 Route::post('/projects/{project}/tasks/{task}',[$c,'ownerAction'])->whereNumber('project')->whereNumber('task');
 Route::post('/plan/preview',[\App\Http\Controllers\DevelopmentPlanController::class,'preview']);
 Route::post('/plan/import',[\App\Http\Controllers\DevelopmentPlanController::class,'import'])->middleware('throttle:6,1');
});

Route::get('/.well-known/oauth-authorization-server',[\App\Http\Controllers\ManagerOAuthController::class,'metadata']);
Route::get('/.well-known/oauth-protected-resource/api/v1/manager/mcp',[\App\Http\Controllers\ManagerOAuthController::class,'resource']);
Route::get('/.well-known/oauth-protected-resource',[\App\Http\Controllers\ManagerOAuthController::class,'resource']);
Route::match(['get','post'],'/manager/oauth/authorize',function(\Illuminate\Http\Request $r){$c=app(\App\Http\Controllers\ManagerOAuthController::class);return $r->isMethod('get')?$c->authorize($r):$c->consent($r);})->middleware([\App\Http\Middleware\EnsureAccountSession::class,'throttle:10,1']);
