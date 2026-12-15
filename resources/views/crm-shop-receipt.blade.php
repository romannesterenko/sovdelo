@php
$receiptRows = \Illuminate\Support\Facades\DB::table('crm_shop_receipt_items as i')->join('crm_shop_receipts as r','r.id','=','i.receipt_id')->where('r.purchase_id',$purchase->id)->select('i.*','r.created_at')->orderByDesc('r.id')->get();
$received = $receiptRows->groupBy('purchase_item_id')->map(fn($rows)=>$rows->sum('quantity'));
@endphp
<section class="shop-note">
<h2>Приёмка товара</h2>
<p>Укажите фактически полученное количество. Стоимость учитывает скидку строки, без дополнительных расходов. Оплата не регистрируется.</p>
@if(in_array($purchase->status,['ordered','in_transit','part_received'],true))
<form method="post" action="/crm/shop/purchases/{{ $purchase->id }}/receive">
@csrf
<input type="hidden" name="version" value="{{ $purchase->version }}">
<input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
<div class="purchase-register"><table><thead><tr><th>Товар</th><th>По накладной</th><th>Получено</th><th>Принимаем сейчас</th></tr></thead><tbody>
@foreach($items as $item)
@php
$remaining = max(0,round($item->quantity-($received[$item->id]??0),3));
@endphp
<tr><td>{{ $item->name }} @if(!$item->catalog_id)<small> — не связан с каталогом</small>@endif</td><td>{{ $item->quantity }} {{ $item->unit }}</td><td>{{ $received[$item->id]??0 }}</td><td><input type="number" min="0" max="{{ $remaining }}" step="0.001" name="quantities[{{ $item->id }}]" value="{{ $remaining }}" @disabled(!$item->catalog_id || !$remaining)></td></tr>
@endforeach
</tbody></table></div>
@if($items->contains(fn($item)=>$item->catalog_id && round($item->quantity-($received[$item->id]??0),3)>0))
<button class="client-action">Подтвердить приёмку</button>
@else
<p role="status">Нет доступных позиций для приёмки. Если товары не сопоставлены, верните закупку в черновик и свяжите их с каталогом.</p>
@endif
</form>
@elseif($purchase->status==='draft')
<p>Свяжите товары с каталогом, сохраните черновик и переведите закупку в статус «Заказано».</p>
@endif
<h3>История поступлений</h3>
<div class="purchase-register"><table><thead><tr><th>Дата</th><th>Документ</th><th>Товар</th><th>Количество</th><th>Стоимость</th></tr></thead><tbody>
@forelse($receiptRows as $line)
<tr><td>{{ $line->created_at }}</td><td>№{{ $line->receipt_id }}</td><td>{{ $items->firstWhere('id',$line->purchase_item_id)->name ?? '—' }}</td><td>{{ $line->quantity }}</td><td>{{ $line->cost }} {{ $purchase->currency }}</td></tr>
@empty
<tr><td colspan="5">Поступлений пока нет.</td></tr>
@endforelse
</tbody></table></div></section>
