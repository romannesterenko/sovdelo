<article id="client-links" class="crm-links-panel"><h2>Задачи и проекты</h2>
<div class="crm-links-grid">
@foreach(['tasks'=>'Задачи','projects'=>'Проекты'] as $kind=>$label)
<section><h3>{{ $label }} <span class="crm-link-count">{{ $links[$kind]->count() }}</span></h3>
@forelse($links[$kind] as $item)
<div class="crm-link-row"><div><a class="crm-link-title" href="/?{{ $kind==='tasks'?'open_task':'open_project' }}={{ $item->id }}">#{{ $item->id }} · {{ $item->title??$item->name }}</a>
@if($kind==='tasks')<small class="crm-link-status" data-status="{{ $item->status }}">{{ ['todo'=>'К выполнению','doing'=>'В работе','done'=>'Выполнено'][$item->status]??$item->status }}</small>@endif</div>
@if(!$client->archived_at)<form method="post" action="/crm/clients/{{ $client->id }}/links/{{ $kind }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $client->version }}"><input type="hidden" name="target_id" value="{{ $item->id }}"><button class="client-action secondary" type="submit" aria-label="Убрать связь" title="Убрать связь" onclick="return confirm('Убрать связь? Сама запись останется в задачнике.')">×</button></form>@endif</div>
@empty<p class="muted">Нет связанных записей</p>@endforelse
@if(!$client->archived_at)
@if($kind==='tasks')
<form method="get" class="crm-link-form" action="/crm/clients/{{ $client->id }}"><input type="hidden" name="tab" value="tasks"><label for="task-project">Проект задачи</label><select id="task-project" name="task_project" onchange="this.form.submit()"><option value="">Выберите проект</option><option value="none" @selected(request('task_project')==='none')>Без проекта</option>@foreach($links['projects']->concat($options['projects'])->sortBy('name') as $project)<option value="{{ $project->id }}" @selected((string)request('task_project')===(string)$project->id)>{{ $project->name }}</option>@endforeach</select><noscript><button class="client-action secondary">Показать задачи</button></noscript></form>
@php($available = $options['tasks']->filter(fn($task) => request('task_project')==='none' ? $task->project_id===null : (request('task_project')!==null && request('task_project')!=='' && (string)$task->project_id===(string)request('task_project'))))
@else
@php($available = $options['projects'])
@endif
@if($available->isNotEmpty())<form class="crm-link-form" method="post" action="/crm/clients/{{ $client->id }}/links/{{ $kind }}">@csrf<input type="hidden" name="version" value="{{ $client->version }}"><label for="link-{{ $kind }}">{{ $kind==='tasks'?'Задача':'Проект' }}</label><select id="link-{{ $kind }}" name="target_id" required><option value="">Выберите запись</option>@foreach($available as $item)<option value="{{ $item->id }}">#{{ $item->id }} · {{ $item->title??$item->name }}</option>@endforeach</select><button class="client-action" type="submit">Привязать</button></form>@elseif($kind==='tasks' && request('task_project'))<p class="muted">Нет доступных задач в выбранном проекте.</p>@endif
@endif
</section>@endforeach
</div>
<a class="client-action secondary" href="/">Открыть задачник</a></article>
