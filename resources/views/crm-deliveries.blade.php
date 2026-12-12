<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Доставки</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-catalog.css') }}"><link rel="stylesheet" href="{{ asset('crm-finance.css') }}"></head><body>
@include('crm-navigation')
<main class="catalog finance"><div class="heading"><h1>Доставки</h1><a class="client-action" href="/crm/finance">Финансы</a></div>
@if(session('delivery_saved'))<p role="status">Выдача сохранена.</p>@endif
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="registry"><h2>Новая выдача</h2><form method="get"><label>Поиск клиента <input name="q" value="{{ $q }}" placeholder="Имя или телефон"></label><button class="client-action">Найти</button> <a href="/crm/clients">База клиентов</a></form>
<form method="post" action="/crm/deliveries">
@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',(string)\Illuminate\Support\Str::uuid()) }}"><label>Клиент <select name="client_id" required><option value="">Выберите клиента</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected(old('client_id')==$c->id)>{{ $c->name }} {{ $c->phone }}</option>@endforeach</select></label><label>Оплата ({{ $s['currency'] }}) <input name="amount" type="number" step="0.01" min="0.01" required value="{{ old('amount') }}"></label><button class="client-action">Зафиксировать выдачу</button></form></section>
<section class="registry"><h2>Журнал выдач</h2><form method="get"><input type="date" name="date" value="{{ $date }}"><button class="client-action">Показать</button></form>
@foreach($totals as $t)<p>{{ $t->count }} выдач · <strong>{{ number_format($t->total,2,',',' ') }} {{ $t->currency }}</strong></p>@endforeach
<table><thead><tr><th>Время</th><th>Клиент</th><th>Оплата</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ \Carbon\CarbonImmutable::parse($row->created_at,'UTC')->setTimezone($s['timezone'])->format('H:i') }}</td><td>{{ $row->name }}</td><td>{{ number_format($row->amount,2,',',' ') }} {{ $row->currency }}</td></tr>@empty<tr><td colspan="3">Нет выдач</td></tr>@endforelse
</tbody></table>{{ $rows->links() }}</section></main></div></body></html>
