<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Заказы поставщикам — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"><link rel="stylesheet" href="{{ asset('crm-needs.css') }}?v=69crm-a.1"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop needs-page"><div class="heading"><div><h1>Заказы поставщикам</h1><p>Объединение потребностей и история заказов</p></div><div class="needs-actions"><a href="/crm/shop/supplier-assortment">Ассортимент поставщиков</a><a href="/crm/shop/needs">К закупке и заказано</a><a href="/crm/shop">Магазин</a></div></div>
<section class="needs-panel"><h2>Оформить заказ</h2>
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="post" action="/crm/shop/supplier-orders">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',(string) \Illuminate\Support\Str::uuid()) }}">
<div class="needs-grid"><label>Поставщик<select name="supplier_id"><option value="">Вручную</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string)old('supplier_id')===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></label><label>Название поставщика<input name="supplier_name" maxlength="240" value="{{ old('supplier_name') }}" placeholder="Ozon"></label><label>Номер у поставщика<input name="external_number" maxlength="160" value="{{ old('external_number') }}"></label><label>Дата заказа<input type="date" name="ordered_date" required value="{{ old('ordered_date',now()->toDateString()) }}"></label><label>Ожидаемая дата<input type="date" name="expected_date" value="{{ old('expected_date') }}"></label><label>Стоимость доставки (в валюте позиций)<input type="number" name="delivery_cost" min="0" max="9999999" step="0.01" value="{{ old('delivery_cost',0) }}"></label><label>Комментарий<textarea name="notes" maxlength="4000">{{ old('notes') }}</textarea></label></div>
<h3>Выберите позиции одного поставщика</h3><div class="needs-table-wrap"><table class="needs-table"><thead><tr><th>Товар</th><th>Поставщик</th><th>Количество</th><th>Цена</th><th>Статус</th></tr></thead><tbody>
@forelse($available as $row)<tr><td><label><input style="width:auto;min-height:0" type="checkbox" name="items[]" value="{{ $row->id }}" @checked(in_array((string)$row->id,array_map('strval',(array)old('items',[])),true))> {{ $row->name }}</label></td><td>{{ $row->supplier_name??'—' }}</td><td>{{ rtrim(rtrim(number_format((float)$row->quantity,3,',',' '),'0'),',') }}</td><td>{{ $row->price??'—' }} {{ $row->currency }}</td><td>{{ $row->status==='ordered'?'Заказан':'К закупке' }}</td></tr>@empty<tr><td colspan="5">Нет свободных позиций. <a href="/crm/shop/needs">Добавить товар</a></td></tr>@endforelse
</tbody></table></div><p><button class="client-action" type="submit" @disabled($available->isEmpty())>Создать заказ</button></p></form></section>
<section class="needs-panel"><div class="needs-toolbar"><h2>История заказов</h2><form method="get" class="needs-actions"><input name="q" value="{{ request('q') }}" placeholder="Поставщик или номер"><button class="needs-button">Найти</button><a href="/crm/shop/supplier-orders">Сбросить</a></form></div>
@forelse($orders as $order)
@php
$lines=$items->get($order->id,collect());
@endphp
<details class="needs-details" id="order-{{ $order->id }}" open><summary>№{{ $order->id }} · {{ $order->supplier_name }} · {{ \Illuminate\Support\Carbon::parse($order->ordered_date)->format('d.m.Y') }} · {{ $lines->count() }} поз.</summary><p>Номер поставщика: {{ $order->external_number??'—' }} · Ожидается: {{ $order->expected_date ? \Illuminate\Support\Carbon::parse($order->expected_date)->format('d.m.Y') : '—' }}</p><div class="needs-table-wrap"><table class="needs-table"><thead><tr><th>Товар</th><th>Количество</th><th>Цена</th><th>Ожидается</th></tr></thead><tbody>@foreach($lines as $line)<tr><td>{{ $line->name }} @if($line->client_name)<small>Клиент: {{ $line->client_name }}</small>@endif @if($line->url)<a href="{{ $line->url }}" target="_blank" rel="noopener noreferrer">Товар ↗</a>@endif</td><td>{{ rtrim(rtrim(number_format((float)$line->quantity,3,',',' '),'0'),',') }}</td><td>{{ $line->price===null?'—':number_format((float)$line->price,2,',',' ') }} {{ $line->currency }}</td><td>{{ $line->expected_date ? \Illuminate\Support\Carbon::parse($line->expected_date)->format('d.m.Y') : '—' }}</td></tr>@endforeach</tbody></table></div><p>Доставка: {{ number_format((float)$order->delivery_cost,2,',',' ') }} {{ $order->currency }} · <strong>{{ $lines->contains(fn($line)=>$line->price===null)?'Известная часть суммы':'Итого' }}: {{ number_format($lines->sum(fn($line)=>round((float)$line->quantity*(float)$line->price,2))+(float)$order->delivery_cost,2,',',' ') }} {{ $order->currency }}</strong></p>@if($order->notes)<p>{{ $order->notes }}</p>@endif
@php
$remaining=$lines->sum(fn($l)=>round($l->quantity-$l->received_quantity-$l->cancelled_quantity,3));
@endphp
<h3>{{ $remaining>0?($lines->sum('received_quantity')>0?'Частично получен':'Ожидается'):'Завершён' }} · Осталось {{ $remaining }}</h3>
@if($remaining>0)<form method="post" action="/crm/shop/supplier-orders/{{ $order->id }}/receive">@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Торговая точка<select name="point_id" required><option value="">Выберите склад</option>@foreach($points as $point)<option value="{{ $point->id }}">{{ $point->name }}</option>@endforeach</select></label>
<div class="needs-table-wrap"><table class="needs-table"><thead><tr><th>Товар</th><th>Получено / осталось</th><th>Принимаем</th><th>Каталог</th><th>Закупочная цена</th><th>Розничная цена нового товара</th><th>Отменить остаток</th></tr></thead><tbody>
@foreach($lines as $line)@php
$left=round($line->quantity-$line->received_quantity-$line->cancelled_quantity,3);
@endphp
@if($left>0)<tr><td>{{ $line->name }}<input type="hidden" name="lines[{{ $line->id }}][version]" value="{{ $line->version }}"></td><td>{{ (float)$line->received_quantity }} / {{ $left }}</td><td><input type="number" name="lines[{{ $line->id }}][quantity]" min="0" max="{{ $left }}" step="0.001" value="0"></td><td>@if($line->catalog_id)Связан с каталогом @else<select name="lines[{{ $line->id }}][catalog_id]"><option value="">Создать новый</option>@foreach($catalog as $c)<option value="{{ $c->id }}">{{ $c->name }} ({{ $c->unit }})</option>@endforeach</select>@endif</td><td><input type="number" min="0" step="0.01" name="lines[{{ $line->id }}][price]" value="{{ $line->price }}"></td><td>@if(!$line->catalog_id)<input type="number" min="0" step="0.01" name="lines[{{ $line->id }}][retail_price]">@endif</td><td><input type="checkbox" name="lines[{{ $line->id }}][cancel]" value="1"></td></tr>@endif
@endforeach</tbody></table></div><p><button class="client-action" type="submit">Подтвердить приёмку / отмену</button></p></form>@endif
@php
$ops=$payments->get($order->id,collect());
$paid=$ops->where('kind','expense')->sum('amount');
$refunded=$ops->where('kind','income')->sum('amount');
$net=$paid-$refunded;
$receivedCost=$history->get($order->id,collect())->sum('total');
$unknown=$lines->contains(fn($l)=>$l->price===null && round($l->quantity-$l->received_quantity-$l->cancelled_quantity,3)>0);
$expectedCost=$receivedCost+$lines->sum(fn($l)=>round(max(0,$l->quantity-$l->received_quantity-$l->cancelled_quantity)*(float)$l->price,2))+(float)$order->delivery_cost;
@endphp
<h3>Расчёты с поставщиком</h3>
<p>Получено товара: {{ number_format($receivedCost,2,',',' ') }} · Оплачено: {{ number_format($paid,2,',',' ') }} · Возвращено: {{ number_format($refunded,2,',',' ') }} {{ $order->currency }}</p>
<p>Чистая оплата: {{ number_format($net,2,',',' ') }} · {{ $unknown?'Известная часть обязательств':'Расчётная стоимость заказа с доставкой' }}: {{ number_format($expectedCost,2,',',' ') }} {{ $order->currency }}</p>
@if(!$unknown)<p><strong>{{ $expectedCost>=$net?'Осталось оплатить по заказу':'Переплата по заказу' }}: {{ number_format(abs($expectedCost-$net),2,',',' ') }} {{ $order->currency }}</strong></p>@endif
<p>Неоплаченная стоимость полученного товара (без доставки): {{ number_format(max(0,$receivedCost-$net),2,',',' ') }} {{ $order->currency }}</p>
<form method="post" action="/crm/shop/supplier-orders/{{ $order->id }}/payment">@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="needs-grid"><label>Операция<select name="kind"><option value="expense">Оплата поставщику</option><option value="income">Возврат от поставщика</option></select></label><label>Сумма<input type="number" name="amount" min="0.01" max="999999999.99" step="0.01" required></label><label>Дата<input type="date" name="entry_date" value="{{ $today }}" max="{{ $today }}" required></label></div><p><button class="client-action">Записать операцию</button></p></form>
@forelse($ops as $op)<p>{{ $op->entry_date }} · {{ $op->kind==='expense'?'Оплата':'Возврат' }} · {{ number_format((float)$op->amount,2,',',' ') }} {{ $op->currency }}</p>@empty<p>Платежей пока нет.</p>@endforelse
<p><a href="/crm/finance">Финансы CRM</a> · Не дублируйте эти операции вручную в финансах.</p>
<h3>История поступлений</h3>@forelse($history->get($order->id,collect()) as $receipt)<p><a href="/crm/shop/purchases/{{ $receipt->id }}">{{ $receipt->number }}</a> · {{ $receipt->created_at }} · {{ number_format((float)$receipt->total,2,',',' ') }} {{ $receipt->currency }}</p>@empty<p>Поступлений пока нет.</p>@endforelse
</details>
@empty<p>Заказов пока нет.</p>@endforelse
{{ $orders->links() }}</section><p>Приёмка увеличивает складской остаток. Оплата отдельно; доставка пока не распределяется по себестоимости.</p></main></div></body></html>
