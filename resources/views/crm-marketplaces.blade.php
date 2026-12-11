<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Маркетплейсы — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-marketplaces.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-mp"><div class="heading"><div><h1>Маркетплейсы</h1><p>Заказы Wildberries и Ozon под клиента</p></div><a class="client-action" href="/crm/preferences">Настройки</a></div>
<section class="crm-mp-grid" aria-label="Количество товаров"><article><small>Всего заказов</small><strong>{{ $orderCount }}</strong></article>
@foreach(['transit'=>'В пути','arrived'=>'Прибыл на маркетплейс','received'=>'Получен магазином','issued'=>'Выдан клиенту'] as $key=>$label)
<article><small>{{ $label }}</small><strong>{{ $counts->$key }}</strong></article>
@endforeach
</section><p>Счётчики показывают количество единиц товара, а не количество строк заказа.</p>
<section class="crm-mp-grid crm-mp-sections">
@foreach(['Доставки'=>'Синхронизация WB и Ozon','Приёмка'=>'Поиск и получение товаров','Выдача'=>'Передача товаров клиентам'] as $label=>$hint)
<article><h2>{{ $label }}</h2><p>{{ $hint }}</p><small>В разработке</small></article>
@endforeach
</section><section class="mp-orders"><h2>Заказы клиентов</h2>
<form method="get" action="/crm/marketplaces" class="mp-search"><input name="q" value="{{ $q }}" placeholder="Клиент, номер, артикул или товар" maxlength="200"><button>Найти</button><a href="/crm/marketplaces">Сбросить</a></form>
@forelse($rows as $order)
@php
$lines=$positions->get($order->id,collect());
$paid=(float)$payments->get($order->id,0);
$cost=$lines->contains(fn($i)=>$i->actual_unit_price===null)?null:$lines->sum(fn($i)=>(float)$i->actual_unit_price*$i->quantity);
$fmt=fn($v)=>number_format($v,2,',',' ').' ₽';
@endphp
<details class="mp-order"><summary><strong>{{ $order->client_name }}</strong><span>{{ $fmt($order->agreed_total) }}</span><span>Оплачено {{ $fmt($paid) }}</span><span>{{ $lines->sum('quantity') }} шт.</span></summary>
<p class="mp-number">{{ $order->number }} · {{ $order->created_at }}</p>
<div class="mp-fin"><span>Остаток к оплате: {{ $fmt(max(0,$order->agreed_total-$paid)) }}</span><span>Переплата: {{ $fmt(max(0,$paid-$order->agreed_total)) }}</span><span>Закупка: {{ $cost===null?'Неизвестно':$fmt($cost) }}</span><span>Расчётный заработок до налогов: {{ $cost===null?'Неизвестно':$fmt($order->agreed_total-$cost-$order->extra_cost) }}</span></div>
@foreach($lines as $item)
<div class="mp-line"><div>@if($item->image_path)<img src="/crm/marketplaces/photo/{{ $item->id }}" loading="lazy" width="64" height="64" style="object-fit:contain;float:left;margin-right:8px" alt="">@endif <strong>{{ $item->name }}</strong><p>{{ $item->platform==='wb'?'WB':'Ozon' }} · {{ $item->article }} · {{ $item->variant }}</p></div><div>{{ $item->quantity }} шт. · {{ $item->regular_unit_price===null?'—':$fmt($item->regular_unit_price) }} / {{ $item->actual_unit_price===null?'—':$fmt($item->actual_unit_price) }}</div><div>В пути: {{ $item->quantity-$item->cancelled_quantity-$item->arrived_quantity }} · Прибыло: {{ $item->arrived_quantity-$item->received_quantity }} · Получено: {{ $item->received_quantity-$item->issued_quantity }} · Выдано: {{ $item->issued_quantity }} · Отменено: {{ $item->cancelled_quantity }}</div></div>
@endforeach
</details>
@empty
<p>Заказы не найдены. Новые заказы поступают из браузерного расширения.</p>
@endforelse
<nav class="mp-search">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Назад</a>@endif <span>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span> @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Далее</a>@endif</nav></section>
<article><h2>Правила расчёта</h2><p>Комиссия: {{ number_format($settings['marketplace_commission'],2,',',' ') }}%</p><p>Округление: {{ $settings['marketplace_round_step'] ?: 'без округления' }}</p><p>Согласованная стоимость фиксируется за весь заказ.</p></article><article><h2>Подключение расширения</h2><p>Токен действует 90 дней. Скопируйте его сразу после создания.</p><form method="post" action="/crm/marketplaces/token" target="_blank">@csrf <button type="submit">Создать токен</button></form><form method="post" action="/crm/marketplaces/token">@csrf @method('DELETE') <button type="submit">Отозвать все токены</button></form></article></main></div></body></html>
