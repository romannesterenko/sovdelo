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
  $data=$request->validate(['enabled'=>'required|boolean','delivery_enabled'=>'sometimes|boolean','shop_enabled'=>'sometimes|boolean','marketplace_enabled'=>'sometimes|boolean','marketplace_commission'=>'sometimes|required|numeric|min:0|max:100|decimal:0,2','marketplace_round_step'=>'sometimes|required|integer|in:0,1,10,50,100','company_name'=>'sometimes|nullable|string|max:160','currency'=>'sometimes|in:RUB,USD,EUR,CNY,KZT,UAH,BYN','timezone'=>'sometimes|required|timezone']);
  $data['enabled']=(bool)$data['enabled'];
  if(array_key_exists('delivery_enabled',$data)) $data['delivery_enabled']=(bool)$data['delivery_enabled'];
  if(array_key_exists('shop_enabled',$data)) $data['shop_enabled']=(bool)$data['shop_enabled'];
  if(array_key_exists('company_name',$data)) $data['company_name']=$data['company_name'] ?? '';
  if(array_key_exists('marketplace_enabled',$data)) $data['marketplace_enabled']=(bool)$data['marketplace_enabled'];
  if(array_key_exists('marketplace_commission',$data)) $data['marketplace_commission']=(float)$data['marketplace_commission'];
  if(array_key_exists('marketplace_round_step',$data)) $data['marketplace_round_step']=(int)$data['marketplace_round_step'];
  $access->save($request->user(),$data);
  if(!$request->expectsJson()) return redirect($data['enabled']?'/crm/preferences':'/')->with('crm_saved',true);
  return $this->show($request,$access);
 }
}
