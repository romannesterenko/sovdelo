<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Маркетплейсы — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-marketplaces.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-mp"><div class="heading"><div><h1>Маркетплейсы</h1><p>Заказы Wildberries и Ozon под клиента</p></div><a class="client-action" href="/crm/preferences">Настройки</a></div>
<section class="crm-mp-grid" aria-label="Количество товаров"><article><small>Всего заказов</small><strong>{{ $orderCount }}</strong></article>
@foreach(['transit'=>'В пути','arrived'=>'Прибыл на маркетплейс','received'=>'Получен магазином','issued'=>'Выдан клиенту'] as $key=>$label)
<article><small>{{ $label }}</small><strong>{{ $counts->$key }}</strong></article>
@endforeach
</section><p>Счётчики показывают количество единиц товара, а не количество строк заказа.</p>
<section class="crm-mp-grid crm-mp-sections">
@foreach(['Заказы'=>'Карточки заказов и клиентов','Доставки'=>'Синхронизация WB и Ozon','Приёмка'=>'Поиск и получение товаров','Выдача'=>'Передача товаров клиентам'] as $label=>$hint)
<article><h2>{{ $label }}</h2><p>{{ $hint }}</p><small>В разработке</small></article>
@endforeach
</section><article><h2>Правила расчёта</h2><p>Комиссия: {{ number_format($settings['marketplace_commission'],2,',',' ') }}%</p><p>Округление: {{ $settings['marketplace_round_step'] ?: 'без округления' }}</p><p>Согласованная стоимость фиксируется за весь заказ.</p></article><article><h2>Подключение расширения</h2><p>Токен действует 90 дней. Скопируйте его сразу после создания.</p><form method="post" action="/crm/marketplaces/token" target="_blank">@csrf <button type="submit">Создать токен</button></form><form method="post" action="/crm/marketplaces/token">@csrf @method('DELETE') <button type="submit">Отозвать все токены</button></form></article></main></div></body></html>
