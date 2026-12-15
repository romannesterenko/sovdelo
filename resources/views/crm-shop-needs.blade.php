<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>К закупке — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"><link rel="stylesheet" href="{{ asset('crm-needs.css') }}?v=69crm-a.1"></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop needs-page"><div class="heading"><div><h1>К закупке и заказано</h1><p>Потребности магазина и ожидаемые товары</p></div><div class="needs-actions"><a class="needs-button" href="/crm/shop/supplier-orders">Заказы поставщикам</a><a href="/crm/shop">Магазин</a></div></div>
<div class="needs-kpis">
@foreach(['all'=>'Активные','needed'=>'К закупке','ordered'=>'Заказано','cancelled'=>'Отменённые','received'=>'Завершённые'] as $key=>$label)
<a class="needs-kpi" href="{{ url('/crm/shop/needs').'?'.http_build_query(['status'=>$key]) }}" @if($status===$key) aria-current="page" @endif><span>{{ $label }}</span><strong>{{ $key==='all'?($counts['needed']??0)+($counts['ordered']??0):($counts[$key]??0) }}</strong></a>
@endforeach
</div>
<section class="needs-panel"><h2>{{ $edit ? 'Изменить позицию №'.$edit->id : 'Добавить товар' }}</h2>
@if($errors->any())
<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif
<form method="post" action="{{ $edit ? '/crm/shop/needs/'.$edit->id : '/crm/shop/needs' }}">
@csrf
@if($edit)
@method('PUT')
<input type="hidden" name="version" value="{{ $edit->version }}">
@else
<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
@endif
<div class="needs-grid">
<label>Товар (новый)<input name="name" maxlength="240" value="{{ old('name',$edit->name??'') }}" placeholder="Название товара"></label>
<label>Или из каталога<select name="catalog_id"><option value="">Не выбран</option>@foreach($catalog as $c)<option value="{{ $c->id }}" @selected((string)old('catalog_id',$edit->catalog_id??'')===(string)$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Количество<input required type="number" min="0.001" max="999999" step="0.001" name="quantity" value="{{ old('quantity',$edit->quantity??1) }}"></label>
<label>Статус<select name="status">
@foreach(['needed'=>'К закупке','ordered'=>'Заказан','cancelled'=>'Отменён'] as $k=>$v)
<option value="{{ $k }}" @selected(old('status',$edit->status??'needed')===$k)>{{ $v }}</option>
@endforeach
</select></label></div>
<details class="needs-details" @if($edit || $errors->any()) open @endif><summary>Поставщик, клиент, цена и сроки</summary><div class="needs-grid">
<label>Клиент<select name="client_id"><option value="">Не выбран</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected((string)old('client_id',$edit->client_id??'')===(string)$c->id)>{{ $c->name }} {{ $c->phone }}</option>@endforeach</select></label>
<label>Имя / контакт клиента вручную<input name="client_name" maxlength="240" value="{{ old('client_name',$edit->client_name??'') }}"></label>
<label>Поставщик<select name="supplier_id"><option value="">Не выбран</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string)old('supplier_id',$edit->supplier_id??'')===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Поставщик вручную<input name="supplier_name" maxlength="240" value="{{ old('supplier_name',$edit->supplier_name??'') }}" placeholder="Например, Ozon"></label>
<label>Цена за единицу<input name="price" type="number" min="0" step="0.01" max="9999999" value="{{ old('price',$edit->price??'') }}"></label>
<label>Ожидаемая дата<input name="expected_date" type="date" value="{{ old('expected_date',$edit->expected_date??'') }}"></label>
<label>Ссылка на товар<input name="url" type="url" maxlength="2048" value="{{ old('url',$edit->url??'') }}"></label>

<label>Комментарий<textarea name="notes" maxlength="4000">{{ old('notes',$edit->notes??'') }}</textarea></label>
</div></details><p class="needs-actions"><button class="client-action" type="submit">Сохранить</button> @if($edit)<a href="/crm/shop/needs">Отмена редактирования</a>@endif</p></form></section>
<section class="needs-panel"><div class="needs-toolbar"><h2>Список товаров</h2><form method="get" class="needs-actions"><input type="hidden" name="status" value="{{ $status }}"><input name="q" placeholder="Товар, клиент, поставщик" value="{{ request('q') }}"><button class="needs-button" type="submit">Найти</button><a href="?status={{ $status }}">Сбросить</a></form></div>
<div class="needs-table-wrap"><table class="needs-table"><thead><tr><th>Товар / клиент</th><th>Поставщик</th><th>Кол-во</th><th>Цена / сумма</th><th>Поступление</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td><strong>{{ $row->name }}</strong>@if($row->client_name)<small>Клиент: {{ $row->client_name }}</small>@endif @if($row->notes)<small>{{ $row->notes }}</small>@endif</td><td>{{ $row->supplier_name??'—' }}</td><td>{{ rtrim(rtrim(number_format((float)$row->quantity-(float)$row->received_quantity-(float)$row->cancelled_quantity,3,'.',''),'0'),'.') }}</td><td>@if($row->price!==null){{ number_format((float)$row->price,2,',',' ') }} {{ $row->currency }}<small>Всего: {{ number_format((float)$row->price*(float)$row->quantity,2,',',' ') }}</small>@else — @endif</td><td>@if($row->expected_date)<span class="{{ $row->status==='ordered' && $row->expected_date < now()->toDateString()?'needs-late':'' }}">{{ \Illuminate\Support\Carbon::parse($row->expected_date)->format('d.m.Y') }}</span>@else — @endif @if($row->ordered_at)<small>Заказ: {{ \Illuminate\Support\Carbon::parse($row->ordered_at)->format('d.m.Y') }}</small>@endif</td><td><span class="needs-status needs-{{ $row->status }}">{{ ['needed'=>'К закупке','ordered'=>'Заказан','cancelled'=>'Отменён','received'=>'Завершён'][$row->status] }}</span></td><td><div class="needs-actions">@if($row->supplier_order_id)<a href="/crm/shop/supplier-orders#order-{{ $row->supplier_order_id }}">Заказ №{{ $row->supplier_order_id }}</a>@else<a class="needs-button" href="?edit={{ $row->id }}&amp;status={{ $status }}">{{ $row->status==='needed'?'Оформить / изменить':'Изменить' }}</a>@endif @if($row->url)<a href="{{ $row->url }}" target="_blank" rel="noopener noreferrer">Товар ↗</a>@endif</div></td></tr>
@empty
<tr><td colspan="7" class="needs-empty">Нет позиций. Добавьте товар или измените фильтр.</td></tr>
@endforelse
</tbody></table></div>
{{ $rows->links() }}</section><p class="needs-note">Заказы не изменяют склад и финансы. При поступлении оформите закупку и приёмку.</p></main></div><script src="{{ asset('crm-needs.js') }}?v=69crm-a.1" defer></script></body></html>
