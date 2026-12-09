<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
final class ShopController {
 public function index(Request $request, Access $access) {
  abort_unless($access->enabled($request->user()) && $access->settings($request->user())['shop_enabled'],404);
  return response()->view('crm-shop')->header('Cache-Control','private, no-store');
 }
}
