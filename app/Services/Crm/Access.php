<?php
namespace App\Services\Crm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class Access {
 public function settings(User $user): array {
  $row=DB::table('crm_settings')->where('user_id',$user->id)->first();
  return ['enabled'=>(bool)($row->enabled ?? true),'delivery_enabled'=>(bool)($row->delivery_enabled ?? false),'shop_enabled'=>(bool)($row->shop_enabled ?? false),'marketplace_enabled'=>(bool)($row->marketplace_enabled ?? false),'marketplace_commission'=>(float)($row->marketplace_commission ?? 10),'marketplace_round_step'=>(int)($row->marketplace_round_step ?? 0),'company_name'=>$row->company_name ?? '', 'currency'=>$row->currency ?? 'RUB','timezone'=>$row->timezone ?? $user->timezone ?? 'Europe/Moscow'];
 }
 public function enabled(?User $user): bool {
  return $user && config('crm.enabled') && $this->settings($user)['enabled'];
 }
 public function setEnabled(User $user, bool $enabled): void { $this->save($user,['enabled'=>$enabled]); }
 public function save(User $user,array $data): void {
  DB::transaction(function() use ($user,$data){
   User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
   $before=$this->settings($user); $after=array_replace($before,$data);
   if ($before === $after) return;
   $now=now();
   DB::table('crm_settings')->upsert([array_merge($after,['user_id'=>$user->id,'created_at'=>$now,'updated_at'=>$now])],['user_id'],array_merge(array_keys($after),['updated_at']));
   foreach($after as $key=>$value) if($before[$key]!==$value) DB::table('crm_audit_events')->insert(['user_id'=>$user->id,'event'=>'settings.'.$key,'details'=>json_encode(['before'=>$before[$key],'after'=>$value],JSON_THROW_ON_ERROR),'created_at'=>$now]);
  });
 }
}
