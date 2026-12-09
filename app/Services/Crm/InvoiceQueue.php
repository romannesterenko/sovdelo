<?php
namespace App\Services\Crm;
use App\Models\User;
final class InvoiceQueue {
 public static function allowed(int $u):bool {
  if($u!==config('shop_ocr.pilot_user_id')||config('shop_ocr.driver')!=='ollama')return false;
  $user=User::find($u);$a=app(Access::class);
  return $a->enabled($user)&&$a->settings($user)['shop_enabled'];
 }
}
