<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Поставщики — СовДело CRM</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop">
<div class="heading"><h1>{{ $supplier->name }}</h1><a class="client-action" href="/crm/shop/suppliers">К поставщикам</a></div>
@if(session('shop_saved'))
<p role="status">Поставщик сохранён.</p>
@endif
<section class="shop-note"><h2>Карточка поставщика</h2>
@include('crm-shop-supplier-form')
</section><section class="shop-note"><h2>Закупки и задолженность</h2><p>История закупок и расчёты будут доступны после подключения закупок.</p></section></main></div></body></html>