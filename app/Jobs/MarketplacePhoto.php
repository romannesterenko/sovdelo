<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
final class MarketplacePhoto implements ShouldQueue {
 use Queueable;
 public int $tries=3;
 public int $timeout=35;
 public array $backoff=[30,120];
 public function __construct(public int $itemId) {}
 public function handle(): void {
  $item=DB::table('crm_marketplace_order_items')->find($this->itemId);
  if(!$item || $item->image_path || !$item->image_url) return;
  $url=$item->image_url; $p=parse_url($url); $host=$p['host']??'';
  if(($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||!preg_match('/^(?:[a-z0-9-]+\.)*(?:wbbasket\.ru|geobasket\.ru|wbstatic\.net|ozone\.ru)$/D',$host)) return;
  $ip=gethostbyname($host);
  if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE|FILTER_FLAG_IPV4)) throw new \RuntimeException('Photo host unavailable');
  $body=''; $ch=curl_init($url);
  curl_setopt_array($ch,[CURLOPT_RESOLVE=>["$host:443:$ip"],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>3000000)return 0;$body.=$chunk;return strlen($chunk);}]);
  $ok=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  if(!$ok||$code!==200)throw new \RuntimeException('Photo download failed');
  $info=@getimagesizefromstring($body);
  if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>12000000)return;
  $im=@imagecreatefromstring($body);if(!$im)return;
  $scale=min(1,600/max($info[0],$info[1]));$out=imagescale($im,max(1,(int)round($info[0]*$scale)),max(1,(int)round($info[1]*$scale)));
  if(!$out)throw new \RuntimeException('Photo resize failed');
  ob_start();$ok=imagewebp($out,null,80);$bytes=ob_get_clean();
  if(!$ok||!$bytes)throw new \RuntimeException('Photo encoding failed');
  $path='crm-marketplace-photos/'.hash('sha256',$bytes).'.webp';
  $disk=Storage::disk('local');if(!$disk->exists($path)&&!$disk->put($path,$bytes))throw new \RuntimeException('Photo storage failed');
  DB::table('crm_marketplace_order_items')->where('id',$this->itemId)->where('image_url',$url)->update(['image_path'=>$path]);
 }
}
