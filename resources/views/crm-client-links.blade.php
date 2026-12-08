<article id="client-links"><h2><svg aria-hidden="true"><use href="#i-check"/></svg>Задачи и проекты</h2>
@foreach(['tasks'=>'Задачи','projects'=>'Проекты'] as $kind=>$label)
<h3>{{ $label }}</h3>
@forelse($links[$kind] as $item)
<div style="padding:8px 0;border-bottom:1px solid #24503e"><strong>#{{ $item->id }} · {{ $item->title??$item->name }}</strong>
@if($kind==='tasks')<small> · {{ ['todo'=>'К выполнению','doing'=>'В работе','done'=>'Выполнено'][$item->status]??$item->status }}</small>@endif
@if(!$client->archived_at)<form method="post" action="/crm/clients/{{ $client->id }}/links/{{ $kind }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $client->version }}"><input type="hidden" name="target_id" value="{{ $item->id }}"><button type="submit">Убрать связь</button></form>@endif</div>
@empty<p class="muted">Нет связанных записей</p>@endforelse
@if(!$client->archived_at && $options[$kind]->isNotEmpty())<form method="post" action="/crm/clients/{{ $client->id }}/links/{{ $kind }}" style="margin-top:10px">@csrf<input type="hidden" name="version" value="{{ $client->version }}"><label>Привязать<select name="target_id" required><option value="">Выберите запись</option>@foreach($options[$kind] as $item)<option value="{{ $item->id }}">#{{ $item->id }} · {{ $item->title??$item->name }}</option>@endforeach</select></label><button type="submit">Привязать</button></form>@endif
@endforeach
<a href="/">Открыть задачник</a></article>
