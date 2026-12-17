<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Маркетплейсы — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-marketplaces.css').'?v=67crm-a.7' }}"></head><body class="crm-page">
@include('crm-navigation')
@php $fmt=fn($v)=>number_format($v,2,',',' ').' ₽'; @endphp
<main class="crm-mp"><div class="heading"><div><h1>Маркетплейсы</h1><p>Заказы Wildberries и Ozon под клиента</p></div><a class="mp-btn" href="#mp-settings">Настройки</a></div>
<section class="mp-metrics">
<article><small>Заказы · {{ $orderCount }}</small><strong>{{ $fmt($summary->total) }}</strong></article>
<article><small>Получено оплат</small><strong class="mp-good">{{ $fmt($summary->paid) }}</strong></article>
<article><small>Задолженность</small><strong class="mp-debt">{{ $fmt($summary->debt) }}</strong></article>
<article><small>В пути</small><strong>{{ $counts->transit }} шт.</strong></article>
</section>
<div class="mp-tabs"><a class="active" href="/crm/marketplaces">Заказы</a><a href="/crm/marketplaces?payment=unpaid">Должники</a><span>Доставки · {{ $counts->arrived }}</span><a href="/crm/marketplaces?ready=1">К выдаче · {{ $counts->received }}</a><span>Выдано · {{ $counts->issued }}</span></div>
@if(session('mp_success'))<p role="status" class="mp-notice">{{ session('mp_success') }}</p>@endif
@if(session('mp_error'))<p role="alert" class="mp-notice mp-debt">{{ session('mp_error') }}</p>@endif
@if($errors->any())<div role="alert" class="mp-notice mp-debt">{{ $errors->first() }}</div>@endif
<form method="get" class="mp-search"><input name="q" value="{{ $q }}" placeholder="Клиент, номер, артикул или товар" maxlength="200"><label><input type="checkbox" name="ready" value="1" @checked(request('ready')==='1')> К выдаче</label><select name="payment" aria-label="Статус оплаты">@foreach(['all'=>'Все оплаты','unpaid'=>'Есть задолженность','paid'=>'Оплачены'] as $k=>$label)<option value="{{ $k }}" @selected($filter===$k)>{{ $label }}</option>@endforeach</select><button class="mp-btn primary">Найти</button><a class="mp-btn" href="/crm/marketplaces">Сбросить</a></form>
@forelse($rows as $order)
@php
$lines=$positions->get($order->id,collect()); $paid=(float)$payments->get($order->id,0); $debt=max(0,$order->agreed_total-$paid); $cost=$lines->contains(fn($i)=>$i->actual_unit_price===null)?null:$lines->sum(fn($i)=>(float)$i->actual_unit_price*$i->quantity); $qty=$lines->sum('quantity'); $transit=$qty-$lines->sum('cancelled_quantity')-$lines->sum('arrived_quantity');
@endphp
<details class="mp-order" id="order-{{ $order->id }}" @if((int)session('mp_open_order')===(int)$order->id || (int)request('order')===(int)$order->id) open @endif><summary><div class="mp-ident"><span class="mp-platform">{{ $lines->pluck('platform')->unique()->map(fn($p)=>strtoupper($p))->implode(' / ') }}</span><div><strong>{{ $order->client_name }}</strong><small>MP-{{ str_pad($order->id,6,'0',STR_PAD_LEFT) }} · {{ \Illuminate\Support\Carbon::parse($order->created_at)->timezone($settings['timezone'])->format('d.m.Y H:i') }}</small></div></div><div class="mp-thumbs">@foreach($lines->take(4) as $item) @if($item->image_path)<img src="/crm/marketplaces/photo/{{ $item->id }}" loading="lazy" alt="">@endif @endforeach <small>{{ $qty }} шт.</small></div><div><small>Сумма заказа</small><strong>{{ $fmt($order->agreed_total) }}</strong></div><div><small class="{{ $debt>0?'mp-debt':'mp-good' }}">{{ $debt>0?($paid>0?'Частично оплачен':'Не оплачен'):'Оплачен' }}</small><strong>{{ $debt>0?$fmt($debt):$fmt($paid) }}</strong></div><div><small>В пути</small><strong>{{ $transit }} шт.</strong></div><span class="mp-chevron">⌄</span></summary>
<div class="mp-detail"><div class="mp-fin"><div><small>Получено</small><strong>{{ $fmt($paid) }}</strong></div><div><small>Остаток к оплате</small><strong class="mp-debt">{{ $fmt($debt) }}</strong></div><div><small>Переплата</small><strong>{{ $fmt(max(0,$paid-$order->agreed_total)) }}</strong></div><div><small>Закупка (расчётная)</small><strong>{{ $cost===null?'—':$fmt($cost) }}</strong></div><div><small>Расчётный заработок</small><strong>{{ $cost===null?'—':$fmt($order->agreed_total-$cost-$order->extra_cost) }}</strong></div></div>
<div class="mp-columns"><section><h2>Товары</h2>@foreach($lines as $item)
<div class="mp-line">@if($item->image_path)<img src="/crm/marketplaces/photo/{{ $item->id }}" loading="lazy" alt="">@else<div class="mp-no-photo">Нет фото</div>@endif<div><strong>{{ $item->name }}</strong><p>{{ strtoupper($item->platform) }}@if($item->article !== null && $item->article !== '') · {{ $item->article }}@endif @if($item->variant) · {{ $item->variant }}@endif</p><small>{{ $item->quantity }} шт. · Обычная: {{ $item->regular_unit_price===null?'—':$fmt($item->regular_unit_price) }} / закупка: {{ $item->actual_unit_price===null?'—':$fmt($item->actual_unit_price) }} за шт.</small><p>В пути: {{ $item->quantity-$item->cancelled_quantity-$item->arrived_quantity }} · Прибыло: {{ $item->arrived_quantity-$item->received_quantity }} · Получено: {{ $item->received_quantity-$item->issued_quantity }} · Выдано: {{ $item->issued_quantity }} · Отменено: {{ $item->cancelled_quantity }}</p>
@foreach(['arrived'=>['Прибыло на маркетплейс',$item->quantity-$item->cancelled_quantity-$item->arrived_quantity],'received'=>['Принято в магазине',$item->arrived_quantity-$item->received_quantity],'issued'=>['Выдать клиенту',$item->received_quantity-$item->issued_quantity]] as $kind=>$operation)
@if($operation[1]>0)
<form method="post" action="/crm/marketplaces/items/{{ $item->id }}/movement" class="mp-search">
@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="version" value="{{ $item->version }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
<input type="number" name="quantity" min="1" max="{{ $operation[1] }}" value="{{ $operation[1] }}" required aria-label="Количество">@if($kind==='issued' && $debt>0)
<label><input type="checkbox" name="allow_debt" value="1" required> Выдать с долгом {{ $fmt($debt) }}</label>
@endif
<button class="mp-btn" type="submit">{{ $operation[0] }}</button>
</form>
@endif
@endforeach
<details><summary>История движений</summary>
@forelse($movementHistory->get($item->id,collect()) as $event)
<p>{{ ['arrived'=>'Прибыло','received'=>'Принято','issued'=>'Выдано'][$event->kind] }}: {{ $event->quantity }} шт. · {{ \Illuminate\Support\Carbon::parse($event->occurred_at)->timezone($settings['timezone'])->format('d.m.Y H:i') }}</p>
@empty
<p>Движений пока нет.</p>
@endforelse
</details>
</div></div>
@endforeach</section><section class="mp-payment"><h2>Принять оплату</h2><form method="post" action="/crm/marketplaces/{{ $order->id }}/payment">
@csrf
<input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}"><label>Сумма, ₽<input type="number" name="amount" min="0.01" max="10000000" step="0.01" required value="{{ $debt>0?number_format($debt,2,'.',''):'' }}"></label><label>Способ оплаты<select name="method"><option value="cash">Наличные</option><option value="card">Карта</option><option value="transfer">Перевод</option></select></label><button class="mp-btn primary">Записать оплату</button></form><h2>История платежей</h2>@forelse($history->get($order->id,collect()) as $payment)<div class="mp-history"><strong>{{ $fmt($payment->amount) }}</strong><small>{{ ['cash'=>'Наличные','card'=>'Карта','transfer'=>'Перевод'][$payment->method] ?? $payment->method }} · {{ \Illuminate\Support\Carbon::parse($payment->paid_at)->timezone($settings['timezone'])->format('d.m.Y H:i') }}</small></div>@empty<p>Оплат пока нет.</p>@endforelse</section></div>
@php($vendorPayments=$supplierHistory->get($order->id,collect()))
<section class="mp-payment"><h2>Фактическая оплата выкупа</h2>
<p>Оплачено: {{ $fmt($vendorPayments->where('kind','supplier_payment')->sum('amount')) }} · Возвращено: {{ $fmt($vendorPayments->where('kind','supplier_refund')->sum('amount')) }}</p>
<p>Указывайте только реальные операции. Если платёж уже внесён вручную в «Финансы», не записывайте его повторно. Расчётная цена товара не является оплатой.</p>
<form method="post" action="/crm/marketplaces/{{ $order->id }}/supplier-payment">@csrf
<input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Операция<select name="kind"><option value="supplier_payment">Оплатил выкуп</option><option value="supplier_refund">Получил возврат денег</option></select></label>
<label>Сумма, {{ $order->currency }}<input type="number" name="amount" min="0.01" max="10000000" step="0.01" required></label>
<label>Дата платежа<input type="date" name="paid_date" required max="{{ now($settings['timezone'])->toDateString() }}" value="{{ now($settings['timezone'])->toDateString() }}"></label>
<label>Способ оплаты<select name="method"><option value="card">Карта</option><option value="transfer">Перевод</option><option value="cash">Наличные</option></select></label>
<label>Основание<input name="notes" required maxlength="500" placeholder="Чек, выписка, возврат или номер операции"></label>
<label><input name="confirmed" type="checkbox" value="1" required> Подтверждаю фактическое движение денег</label><button class="mp-btn primary">Записать</button></form>
@foreach($vendorPayments as $payment)<div class="mp-history"><strong>{{ $payment->kind==='supplier_payment'?'−':'+' }}{{ $fmt($payment->amount) }}</strong><small>{{ \Illuminate\Support\Carbon::parse($payment->paid_at,'UTC')->timezone($settings['timezone'])->format('d.m.Y') }} · {{ $payment->notes }}</small></div>@endforeach
</section>
@if($history->get($order->id,collect())->isEmpty() && $vendorPayments->isEmpty())<details class="mp-settings"><summary class="mp-debt">Удалить ошибочный заказ</summary><form method="post" action="/crm/marketplaces/{{ $order->id }}" onsubmit="return confirm('Удалить выбранный неоплаченный заказ из CRM? Это действие необратимо.')">
@csrf
@method('DELETE')
<p>Только для ошибочных записей. Не отменяет покупку на маркетплейсе и не возвращает деньги.</p><label><input type="checkbox" name="confirm" value="1" required> Подтверждаю удаление заказа MP-{{ str_pad($order->id,6,'0',STR_PAD_LEFT) }}</label><button class="mp-btn mp-debt" type="submit">Удалить заказ</button></form></details>@else<p>Заказ с зарегистрированными платежами нельзя удалить.</p>@endif
</div></details>
@empty <article>Заказы не найдены. Новые заказы поступают из расширения.</article> @endforelse
<nav class="mp-search">@if($rows->previousPageUrl())<a class="mp-btn" href="{{ $rows->previousPageUrl() }}">Назад</a>@endif <small>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</small> @if($rows->nextPageUrl())<a class="mp-btn" href="{{ $rows->nextPageUrl() }}">Далее</a>@endif</nav>
<details class="mp-settings" id="mp-settings"><summary>Настройки и подключение расширения</summary><p>Комиссия: {{ $settings['marketplace_commission'] }}% · Округление: {{ $settings['marketplace_round_step'] }}</p><a class="mp-btn" href="/crm/preferences">Настройки CRM</a><p>Токен действует 90 дней.</p><div class="mp-search"><form method="post" action="/crm/marketplaces/token" target="_blank">@csrf <button class="mp-btn">Создать токен</button></form><form method="post" action="/crm/marketplaces/token">@csrf @method('DELETE') <button class="mp-btn">Отозвать все токены</button></form></div></details>
</main></div></body></html>
