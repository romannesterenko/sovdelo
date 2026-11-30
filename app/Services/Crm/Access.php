<?php
namespace App\Services\Crm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class Access {
 public function enabled(?User $user): bool {
  if (!$user || !config('crm.enabled')) return false;
  return (bool)(DB::table('crm_settings')->where('user_id',$user->id)->value('enabled') ?? true);
 }
 public function setEnabled(User $user, bool $enabled): void {
  DB::transaction(function() use ($user,$enabled){
   User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
   $before=(bool)(DB::table('crm_settings')->where('user_id',$user->id)->value('enabled') ?? true);
   if ($before === $enabled) return;
   $now=now();
   DB::table('crm_settings')->upsert([['user_id'=>$user->id,'enabled'=>$enabled,'created_at'=>$now,'updated_at'=>$now]],['user_id'],['enabled','updated_at']);
   DB::table('crm_audit_events')->insert(['user_id'=>$user->id,'event'=>'settings.enabled','details'=>json_encode(['before'=>$before,'after'=>$enabled],JSON_THROW_ON_ERROR),'created_at'=>$now]);
  });
 }
}
