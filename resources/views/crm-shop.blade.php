<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Магазин — СовДело CRM</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><div><h1>Магазин</h1><p>Розничная торговля, онлайн-заказы и услуги</p></div><a class="client-action" href="/crm/shop/settings">Настройки</a></div>
<section class="shop-grid" aria-label="Направления магазина">
@foreach([['deal','Розничные продажи','Продажи в торговой точке'],['link','Онлайн-продажи','Ручная регистрация заказов, доставка и оплата'],['settings','Услуги','Настройка телефонов, перенос данных и другие работы'],['box','Склад','Остатки, приёмка и инвентаризация'],['users','Закупки и поставщики','Закупочные цены и поставки'],['chart','Прибыль','Выручка, себестоимость и расходы']] as [$icon,$title,$description])
<article><svg aria-hidden="true"><use href="#i-{{ $icon }}"/></svg><h2>{{ $title }}</h2><p>{{ $description }}</p>
@if($icon==='deal')
<a class="client-action" href="/crm/shop/sales/new">Новая продажа</a> <a class="client-action" href="/crm/shop/sales">История</a>
@elseif($icon==='users')
<a class="client-action" href="/crm/shop/purchases">Закупки</a> <a class="client-action" href="/crm/shop/suppliers">Поставщики</a>
@else
<small>В разработке</small>
@endif
</article>
@endforeach
</section><article class="shop-note"><h2>Общий каталог</h2><p>Товары и услуги используются из существующего каталога CRM. Закупки регистрируются отдельно; склад и финансы подключаются позже.</p><a class="client-action" href="/crm/catalog">Открыть каталог</a></article></main></div></body></html>
