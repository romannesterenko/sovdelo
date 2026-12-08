<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DealItemsController {
 public function change(Request $r,int $id,?int $item=null){
  abort_unless(app(Access::class)->enabled($r->user()),404);$uid=$r->user()->id;
  $rules=['version'=>'required|integer|min:1'];
  if(!$r->isMethod('DELETE'))$rules+=['quantity'=>'required|numeric|decimal:0,3|min:0.001|max:100000','discount'=>'required|numeric|decimal:0,2|min:0|max:100']+($item?[]:['catalog_item_id'=>'required|integer|min:1']);
  $d=$r->validate($rules);
  DB::transaction(function()use($r,$uid,$id,$item,$d){
   $deal=DB::table('crm_deals')->where('user_id',$uid)->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);abort_unless((int)$deal->version===(int)$d['version'],409);
   $q=DB::table('crm_deal_items')->where('deal_id',$id);$row=$item?(clone $q)->where('id',$item)->first():null;if($item)abort_unless($row,404);
   if($r->isMethod('DELETE')){(clone $q)->where('id',$item)->delete();}else{
    $product=$row?:DB::table('crm_catalog_items')->where('user_id',$uid)->where('id',$d['catalog_item_id'])->whereNull('archived_at')->where('currency',$deal->currency)->first();abort_unless($product,422,'Позиция недоступна или валюта не совпадает.');
    // PostgreSQL numeric arithmetic, rounded once to currency precision.
    $total=DB::selectOne('select round(cast(? as numeric)*cast(? as numeric)*(100-cast(? as numeric))/100,2) as total',[$product->price,$d['quantity'],$d['discount']])->total;
    abort_if((float)$total>99999999999999.99,422,'Слишком большая сумма.');
    $values=['quantity'=>$d['quantity'],'discount'=>$d['discount'],'total'=>$total,'updated_at'=>now()];
    if($row)(clone $q)->where('id',$item)->update($values);else $item=DB::table('crm_deal_items')->insertGetId($values+['deal_id'=>$id,'catalog_item_id'=>$product->id,'name'=>$product->name,'unit'=>$product->unit,'price'=>$product->price,'created_at'=>now()]);
   }
   $sum=(clone $q)->sum('total');abort_if((float)$sum>99999999999999.99,422,'Слишком большая сумма сделки.');
   DB::table('crm_deals')->where('id',$id)->update(['amount'=>$sum,'version'=>$deal->version+1,'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$uid,'event'=>'deal.items_changed','details'=>json_encode(['deal_id'=>$id,'item_id'=>$item]),'created_at'=>now()]);
  });return redirect('/crm/deals/'.$id.'#deal-items');
 }
}
