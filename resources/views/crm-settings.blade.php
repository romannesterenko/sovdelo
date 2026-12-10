<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Настройки CRM — СовДело</title><link rel="stylesheet" href="{{ asset('crm-shell.css') }}"></head><body>
<header><strong>СовДело <span>CRM</span></strong><nav><a href="/">Задачник</a>@if($settings['enabled'])<a href="/crm">CRM</a>@endif</nav><span class="account">{{ auth()->user()->name }}</span></header>
<main class="crm-preferences"><h1>Настройки CRM</h1><p>Настройки действуют только для вашего аккаунта.</p>
@if(session('crm_saved'))<p role="status">Настройки сохранены.</p>@endif
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<article><form method="post" action="/crm/settings">@csrf @method('PUT')
<label class="crm-toggle"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled',$settings['enabled']))> Включить CRM</label><p>Отключение скрывает CRM, но не удаляет данные. Повторное включение доступно в профиле задачника.</p>
<label class="crm-toggle"><input type="hidden" name="shop_enabled" value="0"><input type="checkbox" name="shop_enabled" value="1" @checked(old('shop_enabled',$settings['shop_enabled']))> Включить магазин</label><p>Розница, онлайн-заказы и услуги. Отключение не удаляет данные.</p>
<label class="crm-toggle"><input type="hidden" name="marketplace_enabled" value="0"><input type="checkbox" name="marketplace_enabled" value="1" @checked(old('marketplace_enabled',$settings['marketplace_enabled']))> Включить маркетплейсы</label><p>Заказы WB и Ozon под клиента, независимо от розничного магазина.</p>
<label>Комиссия маркетплейсов, %<input type="number" name="marketplace_commission" min="0" max="100" step="0.01" required value="{{ old('marketplace_commission',$settings['marketplace_commission']) }}"></label>
<label>Округление итоговой суммы вверх<select name="marketplace_round_step">@foreach([0,1,10,50,100] as $step)<option value="{{ $step }}" @selected((int)old('marketplace_round_step',$settings['marketplace_round_step'])===$step)>{{ $step ? $step : 'Без округления' }}</option>@endforeach</select></label>
<label>Название компании<input name="company_name" maxlength="160" value="{{ old('company_name',$settings['company_name']) }}"></label>
<label>Основная валюта<select name="currency">@foreach(['RUB','USD','EUR','CNY','KZT','UAH','BYN'] as $currency)<option @selected(old('currency',$settings['currency'])===$currency)>{{ $currency }}</option>@endforeach</select></label>
<label>Часовой пояс<select name="timezone">@foreach($zones as $zone)<option @selected(old('timezone',$settings['timezone'])===$zone)>{{ $zone }}</option>@endforeach</select></label>
<button type="submit">Сохранить настройки</button><a href="{{ $settings['enabled'] ? '/crm' : '/' }}">Отмена</a></form></article></main></body></html>
