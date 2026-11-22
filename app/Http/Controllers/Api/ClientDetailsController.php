<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\{ProjectDetailsController,TaskDetailsController};
use App\Models\Project;
use App\Services\ApiData;
use Illuminate\Http\Request;
class ClientDetailsController {
 private function reply($response){return ApiData::response($response->getStatusCode()===204?['saved'=>true]:$response->getData(true))->header('Cache-Control','private, no-store');}
 public function project(Request $r,int $project){$data=app(ProjectDetailsController::class)->show($r,$project)->getData(true);foreach($data['files'] as &$f){$base='/api/v1/projects/'.$project.'/files/'.$f['id'];$f['download_url']=$base;$f['preview_url']=$f['preview_url']?$base.'/preview':null;}unset($f);return ApiData::response($data)->header('Cache-Control','private, no-store');}
 public function update(Request $r,int $project){return $this->reply(app(ProjectDetailsController::class)->update($r,$project));}
 public function upload(Request $r,int $project){return $this->reply(app(ProjectDetailsController::class)->upload($r,$project));}
 public function cover(Request $r,int $project){return $this->reply(app(ProjectDetailsController::class)->cover($r,$project));}
 public function download(Request $r,int $project,int $file){return app(ProjectDetailsController::class)->download($r,$project,$file);}
 public function preview(Request $r,int $project,int $file){return app(ProjectDetailsController::class)->preview($r,$project,$file);}
 public function deleteFile(Request $r,int $project,int $file){return $this->reply(app(ProjectDetailsController::class)->deleteFile($r,$project,$file));}
 public function addCredential(Request $r,int $project){return $this->reply(app(ProjectDetailsController::class)->addCredential($r,$project));}
 public function updateCredential(Request $r,int $project,int $credential){return $this->reply(app(ProjectDetailsController::class)->updateCredential($r,$project,$credential));}
 public function deleteCredential(Request $r,int $project,int $credential){return $this->reply(app(ProjectDetailsController::class)->deleteCredential($r,$project,$credential));}
 public function reveal(Request $r,int $project,int $credential){return $this->reply(app(ProjectDetailsController::class)->reveal($r,$project,$credential));}
 public function taskCover(Request $r,int $task){return ApiData::response(ApiData::task(app(TaskDetailsController::class)->cover($r,$task)));}
 public function taskPreview(Request $r,int $task,int $attachment){return app(TaskDetailsController::class)->preview($r,$task,$attachment);}
 public function taskFiles(Request $r,int $task){$d=app(TaskDetailsController::class)->show($r,$task);return ApiData::response(['task'=>ApiData::task($d['task']),'files'=>$d['attachments']->map(function($a)use($task){return ['id'=>$a->id,'name'=>$a->name,'bytes'=>$a->bytes,'preview_url'=>$a->is_image?'/api/v1/tasks/'.$task.'/attachments/'.$a->id.'/preview':null,'download_url'=>'/api/v1/tasks/'.$task.'/attachments/'.$a->id];})]);}
}
