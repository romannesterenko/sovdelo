@if($pipeline)
<section class="deal-board" data-board>
<div class="deal-toolbar"><form method="get" action="/crm/deals"><label>Воронка <select name="pipeline">@foreach($pipelines as $p)<option value="{{ $p->id }}" @selected($p->id===$pipeline->id)>{{ $p->name }}</option>@endforeach</select></label><button class="client-action">Открыть</button></form><span class="muted">{{ $deals->flatten(1)->count() }} сделок</span></div>
<p data-deal-error role="alert" hidden></p>
<div class="deal-columns">
@foreach($stages->get($pipeline->id,[]) as $stage)
@php $cards=$deals->get($stage->id,collect()); @endphp
<section class="deal-column" data-stage="{{ $stage->id }}" style="border-top-color:{{ $stage->color }}">
<h3>{{ $stage->name }} <span>{{ $cards->count() }}</span></h3>
<div class="deal-totals">@forelse($cards->groupBy('currency') as $code=>$group)<div>{{ number_format($group->sum('amount'),2,',',' ') }} {{ $code }}</div>@empty<span>0 {{ $currency }}</span>@endforelse</div>
<details class="deal-create"><summary>＋ Сделка</summary><form method="post" action="/crm/deals">@csrf<input type="hidden" name="stage_id" value="{{ $stage->id }}"><label>Название<input name="title" required maxlength="240"></label><label>Клиент<select name="client_id"><option value="">Без клиента</option>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->name }}</option>@endforeach</select></label><label>Сумма<input name="amount" type="number" min="0" step="0.01" value="0" required></label><label>Валюта<select name="currency">@foreach(['RUB','USD','EUR','CNY','KZT','UAH','BYN'] as $code)<option @selected($code===$currency)>{{ $code }}</option>@endforeach</select></label><button class="client-action">Создать</button></form></details>
@foreach($cards as $deal)<article class="deal-card" draggable="true" data-deal="{{ $deal->id }}" data-version="{{ $deal->version }}"><small>#{{ $deal->id }}</small><a class="deal-link" href="/crm/deals/{{ $deal->id }}"><strong>{{ $deal->title }}</strong></a><span class="muted">{{ $deal->client_name ?? 'Без клиента' }}</span><b>{{ number_format($deal->amount,2,',',' ') }} {{ $deal->currency }}</b><details><summary>Переместить</summary><form method="post" action="/crm/deals/{{ $deal->id }}/stage">@csrf @method('PUT')<input type="hidden" name="version" value="{{ $deal->version }}"><select name="stage_id" aria-label="Новый этап">@foreach($stages->get($pipeline->id,[]) as $target)<option value="{{ $target->id }}" @selected($target->id===$stage->id)>{{ $target->name }}</option>@endforeach</select><button class="client-action">Сохранить</button></form></details></article>@endforeach
</section>@endforeach
</div></section>
@endif
