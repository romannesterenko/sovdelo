<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>К закупке — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-shop.css') }}"><style>.needs-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}.needs-grid label{display:flex;flex-direction:column;gap:5px}.needs-grid input,.needs-grid select,.needs-grid textarea{width:100%;box-sizing:border-box;padding:9px;border:1px solid #9ca3af;border-radius:6px}.needs-panel{padding:16px;border:1px solid #9ca3af55;border-radius:12px;margin:12px 0}.needs-actions{display:flex;gap:12px;flex-wrap:wrap;align-items:center}.needs-row{border-top:1px solid #9ca3af55;padding:12px 0;overflow-wrap:anywhere}.needs-row p{margin:5px 0}</style></head><body class="crm-page">
@include('crm-navigation')
<main class="crm-shop"><div class="heading"><div><h1>К закупке и заказано</h1><p>Потребности магазина и ожидаемые товары</p></div><a href="/crm/shop">Магазин</a></div>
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
<label>Клиент<select name="client_id"><option value="">Не выбран</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected((string)old('client_id',$edit->client_id??'')===(string)$c->id)>{{ $c->name }} {{ $c->phone }}</option>@endforeach</select></label>
<label>Имя / контакт клиента вручную<input name="client_name" maxlength="240" value="{{ old('client_name',$edit->client_name??'') }}"></label>
<label>Поставщик<select name="supplier_id"><option value="">Не выбран</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string)old('supplier_id',$edit->supplier_id??'')===(string)$s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Поставщик вручную<input name="supplier_name" maxlength="240" value="{{ old('supplier_name',$edit->supplier_name??'') }}" placeholder="Например, Ozon"></label>
<label>Цена за единицу<input name="price" type="number" min="0" step="0.01" max="9999999" value="{{ old('price',$edit->price??'') }}"></label>
<label>Ожидаемая дата<input name="expected_date" type="date" value="{{ old('expected_date',$edit->expected_date??'') }}"></label>
<label>Ссылка на товар<input name="url" type="url" maxlength="2048" value="{{ old('url',$edit->url??'') }}"></label>
<label>Статус<select name="status">@foreach(['needed'=>'К закупке','ordered'=>'Заказан','cancelled'=>'Отменён'] as $k=>$v)<option value="{{ $k }}" @selected(old('status',$edit->status??'needed')===$k)>{{ $v }}</option>@endforeach</select></label>
<label>Комментарий<textarea name="notes" maxlength="4000">{{ old('notes',$edit->notes??'') }}</textarea></label>
</div><p><button class="client-action" type="submit">Сохранить</button> @if($edit)<a href="/crm/shop/needs">Отмена редактирования</a>@endif</p></form></section>
<section class="needs-panel"><div class="needs-actions"><a href="/crm/shop/needs">Активные</a><a href="?status=needed">К закупке ({{ $counts['needed']??0 }})</a><a href="?status=ordered">Заказано ({{ $counts['ordered']??0 }})</a><a href="?status=cancelled">Отменённые</a></div><form method="get" class="needs-actions"><input type="hidden" name="status" value="{{ $status }}"><input name="q" placeholder="Товар, клиент, поставщик" value="{{ request('q') }}"><button type="submit">Найти</button></form>
@forelse($rows as $row)
<div class="needs-row"><strong>{{ $row->name }} — {{ rtrim(rtrim(number_format((float)$row->quantity,3,'.',''),'0'),'.') }}</strong> · {{ ['needed'=>'К закупке','ordered'=>'Заказан','cancelled'=>'Отменён'][$row->status] }}<p>Клиент: {{ $row->client_name??'—' }} · Поставщик: {{ $row->supplier_name??'—' }}</p><p>Цена: {{ $row->price===null?'—':$row->price.' '.$row->currency }} · Ожидается: {{ $row->expected_date??'—' }} · Заказан: {{ $row->ordered_at??'—' }}</p><p>{{ $row->notes }}</p>@if($row->url)<a href="{{ $row->url }}" target="_blank" rel="noopener noreferrer">Товар у поставщика</a> · @endif<a href="?edit={{ $row->id }}">Изменить / отметить заказанным</a></div>
@empty<p>Нет позиций.</p>@endforelse
{{ $rows->links() }}</section><p>Этот список не изменяет склад, закупки и финансы. При поступлении пока оформляйте обычную закупку и приёмку.</p></main></div></body></html>
