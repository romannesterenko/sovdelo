<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Настройки магазина — СовДело CRM</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><div><h1>Настройки магазина</h1><p>Справочники и параметры торговых операций</p></div><a class="client-action" href="/crm/shop">К магазину</a></div>
<nav class="shop-tabs" aria-label="Настройки магазина">
@foreach($kinds+['numbering'=>'Нумерация и учёт'] as $key=>$label)
<a href="/crm/shop/settings?section={{ $key }}" @if($kind===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if(session('shop_saved'))
<p role="status">Настройки сохранены.</p>
@endif
@if($errors->any())
<article role="alert"><ul>
@foreach($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul></article>
@endif
@if($kind==='numbering')
<article class="shop-note"><h2>Нумерация</h2><p>Префиксы будущих операций. Счётчики будут реализованы вместе с торговыми операциями.</p><form class="shop-form" method="post" action="/crm/shop/settings/numbering">
@csrf
@method('PUT')
@foreach(['sale_prefix'=>'Продажи','order_prefix'=>'Онлайн-заказы','purchase_prefix'=>'Закупки'] as $key=>$label)
<label>{{ $label }}<input name="{{ $key }}" value="{{ old($key,$prefixes->$key) }}" required maxlength="12" pattern="[A-Za-z0-9_-]+"></label>
@endforeach
<button class="client-action">Сохранить</button></form><p>Валюта CRM: {{ $currency }}. <a href="/crm/preferences">Общие настройки CRM</a></p></article>
@else
<article class="shop-note"><h2>{{ $kinds[$kind] }}</h2><p>Отключённые записи сохраняются для истории. Удаление не предусмотрено.</p>
@foreach($rows as $row)
<form class="shop-form" method="post" action="/crm/shop/settings/{{ $kind }}/{{ $row->id }}">
@csrf
@method('PUT')
<input type="hidden" name="version" value="{{ $row->version }}"><label>Название<input name="name" required maxlength="120" value="{{ $row->name }}"></label>
@if($kind==='point')
<label>Адрес<input name="address" maxlength="255" value="{{ $row->address }}"></label><label>Контакты<input name="contact" maxlength="160" value="{{ $row->contact }}"></label>
@endif
<label>Статус<select name="active"><option value="1" @selected($row->active)>Активен</option><option value="0" @selected(!$row->active)>Отключён</option></select></label><button class="client-action">Сохранить</button></form>
@endforeach
@if($rows->isEmpty())
<p>Пока нет записей. Добавьте первую ниже.</p>
@endif
</article><article class="shop-note"><h2>Добавить запись</h2><form class="shop-form" method="post" action="/crm/shop/settings/{{ $kind }}">
@csrf
<input type="hidden" name="active" value="1"><label>Название<input name="name" required maxlength="120"></label>
@if($kind==='point')
<label>Адрес<input name="address" maxlength="255"></label><label>Контакты<input name="contact" maxlength="160"></label>
@endif
<button class="client-action">Добавить</button></form></article>
@endif
</main></div></body></html>
