<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>СовДело — CRM</title><link rel="icon" href="/favicon.svg"><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"><link rel="stylesheet" href="{{ asset('crm-finance-summary.css') }}"></head>
<body class="crm-page">
@include('crm-navigation')
<main class="crm-live-dashboard"><div class="heading"><div><h1>Главная</h1><p>Обзор бизнеса и ключевые показатели</p></div><form method="get" action="/crm" class="client-filters"><label>Воронка <select name="pipeline">@foreach($pipelines as $p)<option value="{{ $p->id }}" @selected($p->id==$pipeline?->id)>{{ $p->name }}</option>@endforeach</select></label><button class="client-action" @disabled(!$pipeline)>Показать</button></form></div>
<section class="crm-finance-summary" aria-label="Финансы"><div class="crm-finance-summary-head"><h2>Финансы бизнеса · {{ $financePeriod }}</h2><a class="quick-link" href="/crm/finance?period={{ $financePeriod }}">Открыть финансы</a></div>
@forelse($finance as $f)<div class="crm-finance-summary-grid">@foreach([['Зарегистрированные поступления',$f->income],['Зарегистрированные расходы',$f->expense],['Денежный результат',$f->net],['Прогноз месяца',$f->forecast]] as [$label,$value])<div><small>{{ $label }}</small><strong>{{ number_format($value,2,',',' ') }} {{ $f->currency }}</strong></div>@endforeach</div>@empty<p>Нет денежных операций за текущий месяц.</p>@endforelse
@include('crm-cash-sources')
<p><a href="/crm/finance?period={{ $financePeriod }}#cash">Все денежные операции и их источники</a></p>
@include('crm-marketplace-finance')
@foreach($financeDebts as $d)<div class="crm-finance-summary-grid crm-finance-debts"><div><small>К получению · все счета</small><strong>{{ number_format($d->outstanding,2,',',' ') }} {{ $d->currency }}</strong></div><div><small>Просрочено</small><strong>{{ number_format($d->overdue,2,',',' ') }} {{ $d->currency }}</strong></div></div>@endforeach
<h3>Продажи товаров и услуг</h3>
@forelse($shopRevenue as $row)
<div class="crm-finance-summary-grid">
@foreach([['Выручка магазина',$row->revenue],['Товары',$row->products],['Услуги',$row->services]] as [$label,$value])
<div><small>{{ $label }}</small><strong>{{ number_format($value,2,',',' ') }} {{ $row->currency }}</strong></div>
@endforeach
<div><small>{{ $row->missing_count ? 'Валовая прибыль по учтённым строкам' : 'Валовая прибыль' }}</small><strong>{{ $row->known_count ? number_format($row->known_profit,2,',',' ').' '.$row->currency : 'Нет данных' }}</strong><small>До общих расходов</small></div>
</div>
@if($row->missing_count)<p><a class="quick-link" href="/crm/shop/sales/missing-costs">Без себестоимости: {{ $row->missing_count }} поз. · {{ number_format($row->missing_revenue,2,',',' ') }} {{ $row->currency }} — проверить</a></p>@endif
<p>Чистая прибыль не рассчитана: необходим учёт общих расходов.</p>
@empty
<p>Нет продаж магазина за текущий месяц.</p>
@endforelse
<p>Выручка показана по дате продажи. В денежный итог входят фактически зарегистрированные прямые продажи, возвраты и оплаты по счетам — без повторного сложения выручки.</p>
<h3>Запланированные расходы месяца</h3>
@forelse($plannedExpenses as $entry)
<div class="crm-budget-row"><span>{{ $entry->entry_date }} · {{ $entry->title }}</span><strong>{{ number_format($entry->amount,2,',',' ') }} {{ $entry->currency }}</strong></div>
@empty
<p>Нет запланированных расходов.</p>
@endforelse
<p><a class="quick-link" href="/crm/finance?period={{ $financePeriod }}#cash">Добавить доход или расход</a></p>
<p>Прогноз = зарегистрированный денежный результат + неподтверждённые планы текущего месяца. Не остаток на счёте и не бухгалтерская прибыль. Незарегистрированные платежи не включены.</p></section>
<div class="dashboard"><div class="primary"><section class="metrics" aria-label="Показатели">
@foreach([['users','Клиенты',$clientCount,'/crm/clients','Активные клиенты'],['deal','Активные сделки',$activeCount,'/crm/deals','Все воронки'],['check','Связанные задачи',$taskCount,'/crm/clients','Уникальные активные задачи']] as [$icon,$label,$count,$url,$hint])
<article class="metric"><a class="metric-link" href="{{ $url }}"><div class="metric-icon"><svg><use href="#i-{{ $icon }}"/></svg></div><div><h2>{{ $label }}</h2><strong>{{ $count }}</strong><small>{{ $hint }}</small></div></a></article>@endforeach
<article class="metric"><a class="metric-link" href="/crm/deals"><div class="metric-icon"><svg><use href="#i-wallet"/></svg></div><div><h2>Успешные сделки</h2>@forelse($sales as $sale)<strong class="sales-value">{{ number_format($sale->total,2,',',' ') }} {{ $sale->currency }}</strong>@empty<strong>0</strong>@endforelse<small>Сумма продаж, не оплаты</small></div></a></article></section>

<section class="charts"><article><h2>Новые сделки за 14 дней</h2>@php $max=max(1,$days->max('count')); @endphp<div class="activity-bars">@foreach($days as $day)<div title="{{ $day['label'] }}: {{ $day['count'] }}"><span>{{ $day['count'] }}</span><i style="height:{{ 100*$day['count']/$max }}%"></i><small>{{ $day['label'] }}</small></div>@endforeach</div><small>Все воронки · по дате создания</small></article>
<article><h2>Сделки по этапам</h2>@php $offset=0; $segments=[]; foreach($stages as $s){$end=$offset+($total?100*$s->total/$total:0);$color=preg_match('/^#[0-9a-fA-F]{6}$/D',$s->color)?$s->color:'#65e6ad';if($end>$offset)$segments[]="$color {$offset}% {$end}%";$offset=$end;} @endphp
<div class="ring-wrap"><a href="/crm/deals{{ $pipeline?'?pipeline='.$pipeline->id:'' }}" class="live-ring" style="background:{{ $segments?'conic-gradient('.implode(',',$segments).')':'#285043' }}"><span>{{ $total }}<small>сделки</small></span></a><div class="legend">@forelse($stages as $s)<a href="/crm/deals?pipeline={{ $pipeline->id }}#stage-{{ $s->id }}"><i style="background:{{ preg_match('/^#[0-9a-fA-F]{6}$/D',$s->color)?$s->color:'#65e6ad' }}"></i>{{ $s->name }}<b>{{ $s->total }}</b></a>@empty<p>Нет данных — создайте воронку</p>@endforelse</div></div></article></section>
<section class="lower"><article><h2><svg><use href="#i-filter"/></svg>Воронка продаж</h2><div class="live-funnel">@foreach($stages as $s)<a href="/crm/deals?pipeline={{ $pipeline->id }}#stage-{{ $s->id }}"><i style="width:{{ $total?100*$s->total/$total:0 }}%"></i><span>{{ $s->name }}</span><b>{{ $s->total }}</b></a>@endforeach</div><small>Текущее распределение, не историческая конверсия</small></article>
<article><h2><svg><use href="#i-clock"/></svg>Последние события</h2>@php $labels=['deal.created'=>'Создана сделка','deal.updated'=>'Изменена сделка','deal.stage_changed'=>'Изменён этап сделки','pipeline.created'=>'Создана воронка','pipeline.updated'=>'Изменена воронка','client.created'=>'Создан клиент','client.updated'=>'Изменён клиент','client.link_added'=>'Добавлена связь','client.link_removed'=>'Удалена связь']; @endphp<div class="live-events">@forelse($events as $event)<div><span>{{ $labels[$event->event]??'Изменение CRM: '.$event->event }}</span><small>{{ $event->created_at }}</small></div>@empty<p>Нет данных о событиях</p>@endforelse</div></article></section></div>
<section class="schedule">@foreach(['reminders'=>'Напоминания','overdue'=>'Просрочено','today'=>'Сегодня','upcoming'=>'Ближайшие события'] as $key=>$label)<article><h2>{{ $label }} · {{ $schedule[$key]['count'] }}</h2>@include('crm-activity-list',['activities'=>$schedule[$key]['rows']])<a class="client-action secondary" href="/crm/calendar">Календарь</a></article>@endforeach</section></div>
<section class="quick"><h2><svg><use href="#i-bolt"/></svg>Быстрые действия</h2><div><a class="quick-link" href="/crm/clients/create">+ Новый клиент</a><a class="quick-link" href="/crm/deals{{ $pipeline?'?pipeline='.$pipeline->id.'&create=1':'' }}">+ Новая сделка</a><a class="quick-link" href="/crm/calendar?kind=call#activity-form">+ Звонок</a><a class="quick-link" href="/crm/calendar?kind=meeting#activity-form">+ Встреча</a><button disabled>+ Документ</button></div></section></main></div></body></html>
