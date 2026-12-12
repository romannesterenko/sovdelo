@php
$icons=['search'=>'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0','phone'=>'M4 3h4l2 5-3 2a14 14 0 0 0 7 7l2-3 5 2v4c-9 3-21-9-17-17z','mail'=>'M3 5h18v14H3z M3 6l9 7 9-7','person'=>'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M4 21v-3a8 8 0 0 1 16 0v3','building'=>'M4 21V4h12v17 M16 9h4v12 M2 21h20 M8 8h1 M12 8h1 M8 12h1 M12 12h1 M8 16h1 M12 16h1','plus'=>'M12 4v16 M4 12h16','edit'=>'M4 20l5-1L21 7l-5-5L4 14z M13 5l5 5','coins'=>'M3 6a9 3 0 1 0 18 0 9 3 0 1 0-18 0 M3 6v6c0 4 18 4 18 0V6 M3 12v6c0 4 18 4 18 0v-6','home'=>'M3 10l9-7 9 7v11h-6v-7H9v7H3z','users'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-4 M16 3a4 4 0 0 1 0 8','deal'=>'M3 7h18v14H3z M8 7V3h8v4 M3 12h18','calendar'=>'M3 5h18v16H3z M7 2v6 M17 2v6 M3 10h18','box'=>'M3 7l9-4 9 4v10l-9 4-9-4z M3 7l9 5 9-5 M12 12v9','wallet'=>'M3 5h18v16H3z M21 10h-7v6h7','file'=>'M5 3h9l5 5v13H5z M14 3v6h5 M8 13h8 M8 17h8','chart'=>'M4 20V12 M10 20V7 M16 20V3 M22 20H2','bolt'=>'M13 2L4 14h7l-1 8 10-13h-7z','link'=>'M10 13l4-4 M8 16l-2 2a4 4 0 0 1-6-6l5-5a4 4 0 0 1 6 0 M16 8l2-2a4 4 0 0 1 6 6l-5 5a4 4 0 0 1-6 0','settings'=>'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8 M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M5 19l2-2 M17 7l2-2','check'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M7 12l3 3 7-7','clock'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M12 6v6l4 2','filter'=>'M3 4h18l-7 8v7l-4 2v-9z'];
@endphp
<svg class="symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
@foreach($icons as $key=>$path)<symbol id="i-{{ $key }}" viewBox="0 0 24 24"><path d="{{ $path }}" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></symbol>
@endforeach</svg>
<header><strong class="brand"><img src="/favicon.svg" alt="">СовДело <span>CRM</span></strong><nav aria-label="Режим работы"><a href="/">Задачник</a><a href="/crm" aria-current="page">CRM</a></nav><div class="header-tools"><form action="/crm/clients" method="get" class="global-search"><svg><use href="#i-search"/></svg><input name="q" aria-label="Поиск клиентов" placeholder="Поиск по CRM…"></form><a href="/crm/preferences" aria-label="Настройки"><svg><use href="#i-settings"/></svg></a><span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,2)) }}</span><span class="account">{{ auth()->user()->name }}</span></div></header>
<div class="layout"><aside><nav aria-label="Разделы CRM"><a href="/crm" @if(request()->is('crm')) aria-current="page" @endif><svg><use href="#i-home"/></svg>Главная</a>
@foreach(['users'=>'Клиенты','deal'=>'Сделки','calendar'=>'Календарь','box'=>'Товары и услуги','wallet'=>'Финансы','file'=>'Документы','chart'=>'Аналитика','bolt'=>'Автоматизация','link'=>'Интеграции'] as $icon=>$section)
@if($icon==='users')<a href="/crm/clients" @if(request()->is('crm/clients*')) aria-current="page" @endif><svg><use href="#i-users"/></svg>{{ $section }}</a>
@elseif($icon==='deal')<a href="/crm/deals" @if(request()->is('crm/deals*')) aria-current="page" @endif><svg><use href="#i-deal"/></svg>{{ $section }}</a>
@elseif($icon==='calendar')<a href="/crm/calendar" @if(request()->is('crm/calendar*')) aria-current="page" @endif><svg><use href="#i-calendar"/></svg>{{ $section }}</a>
@elseif($icon==='box')<a href="/crm/catalog" @if(request()->is('crm/catalog*')) aria-current="page" @endif><svg><use href="#i-box"/></svg>{{ $section }}</a>
@elseif($icon==='wallet')<a href="/crm/finance" @if(request()->is('crm/finance*')) aria-current="page" @endif><svg><use href="#i-wallet"/></svg>{{ $section }}</a>
@elseif($icon==='file')<a href="/crm/documents" @if(request()->is('crm/documents*')) aria-current="page" @endif><svg><use href="#i-file"/></svg>{{ $section }}</a>
@else<span aria-disabled="true"><svg><use href="#i-{{ $icon }}"/></svg>{{ $section }}</span>
@endif
@endforeach
@if(app(\App\Services\Crm\Access::class)->settings(auth()->user())['shop_enabled'])<a href="/crm/shop" @if(request()->is('crm/shop*')) aria-current="page" @endif><svg><use href="#i-box"/></svg>Магазин</a>
@endif@if(app(\App\Services\Crm\Access::class)->settings(auth()->user())['marketplace_enabled'])
<a href="/crm/marketplaces" @if(request()->is('crm/marketplaces*')) aria-current="page" @endif><svg><use href="#i-box"/></svg>Маркетплейсы</a>
@endif
@if(app(\App\Services\Crm\Access::class)->settings(auth()->user())['delivery_enabled'])
<a href="/crm/deliveries" @if(request()->is('crm/deliveries*')) aria-current="page" @endif><svg><use href="#i-box"/></svg>Доставки</a>
@endif
<a href="/crm/preferences"><svg><use href="#i-settings"/></svg>Настройки</a></nav><div class="version">СовДело CRM<small>CRM · β</small></div></aside>
