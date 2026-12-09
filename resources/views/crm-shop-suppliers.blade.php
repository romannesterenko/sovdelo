<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Поставщики — СовДело CRM</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop">
<div class="heading"><h1>Поставщики</h1><a class="client-action" href="/crm/shop">К магазину</a></div>
<form class="shop-form" method="get"><label>Поиск<input name="q" value="{{ $search }}" placeholder="Название, контакт, телефон"></label><label>Статус<select name="status">
@foreach(['active'=>'Активные','archived'=>'Архив','all'=>'Все'] as $key=>$label)
<option value="{{ $key }}" @selected($status===$key)>{{ $label }}</option>
@endforeach
</select></label><button class="client-action">Найти</button></form>
<section class="shop-note"><h2>Реестр поставщиков</h2>
@forelse($rows as $row)
<div class="shop-form"><div style="flex:1"><strong>{{ $row->name }}</strong><p>{{ $row->contact }} {{ $row->phone }}</p></div><span>{{ $row->active?'Активен':'Архив' }}</span><a class="client-action" href="/crm/shop/suppliers/{{ $row->id }}">Карточка</a></div>
@empty
<p>Поставщики не найдены.</p>
@endforelse
<nav class="shop-tabs">
@if($rows->previousPageUrl())
<a href="{{ $rows->previousPageUrl() }}">Назад</a>
@endif
<span>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
@if($rows->nextPageUrl())
<a href="{{ $rows->nextPageUrl() }}">Далее</a>
@endif
</nav></section><section class="shop-note"><h2>Добавить поставщика</h2>
@include('crm-shop-supplier-form',['supplier'=>null])
</section></main></div></body></html>