<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
final class SettingsController {
 public function show(Request $request, Access $access) {
  abort_unless(config('crm.enabled'),404);
  return response()->json(['enabled'=>$access->enabled($request->user())])->header('Cache-Control','private, no-store');
 }
 public function update(Request $request, Access $access) {
  abort_unless(config('crm.enabled'),404);
  $data=$request->validate(['enabled'=>'required|boolean']);
  $access->setEnabled($request->user(),(bool)$data['enabled']);
  return $this->show($request,$access);
 }
}
