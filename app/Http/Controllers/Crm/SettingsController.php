<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
final class SettingsController {
 public function show(Request $request, Access $access) {
  abort_unless(config('crm.enabled'),404);
  return response()->json($access->settings($request->user()))->header('Cache-Control','private, no-store');
 }
 public function page(Request $request, Access $access) {
  abort_unless(config('crm.enabled'),404);
  return response()->view('crm-settings',['settings'=>$access->settings($request->user()),'zones'=>\DateTimeZone::listIdentifiers()])->header('Cache-Control','private, no-store');
 }
 public function update(Request $request, Access $access) {
  abort_unless(config('crm.enabled'),404);
  $data=$request->validate(['enabled'=>'required|boolean','shop_enabled'=>'sometimes|boolean','company_name'=>'sometimes|nullable|string|max:160','currency'=>'sometimes|in:RUB,USD,EUR,CNY,KZT,UAH,BYN','timezone'=>'sometimes|required|timezone']);
  $data['enabled']=(bool)$data['enabled'];
  if(array_key_exists('shop_enabled',$data)) $data['shop_enabled']=(bool)$data['shop_enabled'];
  if(array_key_exists('company_name',$data)) $data['company_name']=$data['company_name'] ?? '';
  $access->save($request->user(),$data);
  if(!$request->expectsJson()) return redirect($data['enabled']?'/crm/preferences':'/')->with('crm_saved',true);
  return $this->show($request,$access);
 }
}
