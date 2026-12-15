<?php
namespace App\Http\Controllers\Crm;
use App\Services\Crm\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class SupplierAssortmentController {
 public function index(Request $r, Access $a) {
  abort_unless($a->enabled($r->user()) && $a->settings($r->user())['shop_enabled'],404);
  $u=$r->user()->id;
  $d=$r->validate(['supplier'=>'nullable|string|max:260','q'=>'nullable|string|max:160','filter'=>'nullable|in:all,empty,ordered,unlinked']);
  $suppliers=DB::table('crm_shop_suppliers')->where('user_id',$u)->get()->keyBy('id');
  $needs=DB::table('crm_shop_needs')->where('user_id',$u)->whereIn('status',['needed','ordered'])->whereNotNull('supplier_name')->get();
  $purchases=DB::table('crm_shop_purchase_items as i')->join('crm_shop_purchases as p','p.id','=','i.purchase_id')->where('p.user_id',$u)->whereIn('p.status',['ordered','in_transit','part_received','received'])->select('i.*','p.supplier_id','p.currency','p.created_at','p.status')->get();
  $key=fn($id,$name)=>$id?'id:'.$id:'name:'.mb_strtolower(trim($name));
  $options=[]; foreach($suppliers as $s)$options[$key($s->id,$s->name)]=$s->name;
  foreach($needs as $n)if(trim($n->supplier_name)!=='')$options[$key($n->supplier_id,$n->supplier_name)]=$suppliers->get($n->supplier_id)->name??$n->supplier_name;
  asort($options,SORT_NATURAL|SORT_FLAG_CASE);
  $supplier=$d['supplier']??(array_key_first($options)??''); abort_if($supplier!==''&&!isset($options[$supplier]),404);
  $catalog=DB::table('crm_catalog_items')->where('user_id',$u)->where('kind','product')->get()->keyBy('id');
  $stock=DB::query()->fromSub((new StockController())->totals($u),'s')->groupBy('catalog_id')->selectRaw('catalog_id,sum(balance) as balance')->pluck('balance','catalog_id');
  $received=DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->join('crm_shop_purchases as p','p.id','=','r.purchase_id')->where('p.user_id',$u)->groupBy('i.purchase_item_id')->selectRaw('i.purchase_item_id,sum(i.quantity) as qty')->pluck('qty','purchase_item_id');
  $rows=[];
  $add=function($line,$date,$price,$qty,$pending,$needed,$expected,$source)use(&$rows,$catalog,$stock){
   $c=$catalog->get($line->catalog_id); $k=$c?'id:'.$c->id:'name:'.mb_strtolower(trim($line->name));
   $row=$rows[$k]??['name'=>$c->name??$line->name,'catalog_id'=>$c->id??null,'archived'=>!empty($c->archived_at),'balance'=>$c?(float)($stock[$c->id]??0):null,'pending'=>0,'needed'=>0,'date'=>null,'price'=>null,'qty'=>null,'currency'=>null,'expected'=>null,'source'=>null];
   $row['pending']+=$pending;$row['needed']+=$needed;
   if($expected&&(!$row['expected']||$expected<$row['expected']))$row['expected']=$expected;
   if($date&&(!$row['date']||$date>$row['date'])){$row['date']=$date;$row['price']=$price;$row['qty']=$qty;$row['currency']=$line->currency;$row['source']=$source;}
   $rows[$k]=$row;
  };
  foreach($purchases as $p)if($key($p->supplier_id,'')===$supplier)$add($p,$p->created_at,$p->price,$p->quantity,$p->status==='received'?0:max(0,(float)$p->quantity-(float)($received[$p->id]??0)),0,null,'Закупка');
  foreach($needs as $n)if($key($n->supplier_id,$n->supplier_name)===$supplier)$add($n,$n->ordered_at,$n->price,$n->quantity,$n->status==='ordered'?max(0,(float)$n->quantity-(float)$n->received_quantity-(float)$n->cancelled_quantity):0,$n->status==='needed'?(float)$n->quantity:0,$n->status==='ordered'?$n->expected_date:null,'Потребность');
  $q=trim($d['q']??'');$filter=$d['filter']??'all';
  $rows=collect($rows)->filter(fn($x)=>($q===''||mb_stripos($x['name'],$q)!==false)&&match($filter){'empty'=>$x['balance']!==null&&$x['balance']<=0,'ordered'=>$x['pending']>0,'unlinked'=>$x['catalog_id']===null,default=>true})->sortBy('name');
  $supplierId=str_starts_with($supplier,'id:')?(int)substr($supplier,3):null;
  $supplierName=$options[$supplier]??'';
  return response()->view('crm-shop-supplier-assortment',compact('rows','options','supplier','supplierId','supplierName','q','filter'))->header('Cache-Control','private, no-store');
 }
}
