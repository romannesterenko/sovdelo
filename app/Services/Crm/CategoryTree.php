<?php
namespace App\Services\Crm;
use Illuminate\Support\Facades\DB;
final class CategoryTree {
 public function rows(int $u){return DB::table('crm_catalog_categories')->where('user_id',$u)->orderBy('name')->orderBy('id')->get()->keyBy('id');}
 public function rules($rows,$id):array {
  $out=['markup'=>null,'round_step'=>null,'markup_source'=>null,'round_step_source'=>null];$seen=[];
  while($id && isset($rows[$id]) && !isset($seen[$id])){$seen[$id]=true;$r=$rows[$id];foreach(['markup','round_step'] as $k)if($out[$k]===null && $r->$k!==null){$out[$k]=$r->$k;$out[$k.'_source']=$r->name;}$id=$r->parent_id;}
  return $out;
 }
 public function flattened($rows):array {$out=[];$walk=function($parent,$depth,$path)use(&$walk,&$out,$rows){foreach($rows as $r)if($r->parent_id==$parent){$r->depth=$depth;$r->path=implode(' / ',array_merge($path,[$r->name]));$r->rules=$this->rules($rows,$r->id);$out[]=$r;$walk($r->id,$depth+1,array_merge($path,[$r->name]));}};$walk(null,0,[]);return $out;}
}
