<article id="client-contacts"><h2><svg aria-hidden="true"><use href="#i-users"/></svg>Контактные лица</h2>
@if($errors->contact->any())<div role="alert">@foreach($errors->contact->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@forelse($contacts as $contact)
<div class="crm-contact"><strong>{{ $contact->name }}</strong> @if($contact->is_primary)<span class="tag">Основной</span>@endif
<p>{{ $contact->position }}</p><p>{{ $contact->phone }} {{ $contact->extra_phone }}</p><p>{{ $contact->email }} {{ $contact->extra_email }}</p><p>{{ $contact->notes }}</p>
@if(!$client->archived_at)<details><summary>Редактировать</summary>@include('crm-contact-form',['entry'=>$contact])</details><details><summary>Удалить контакт</summary><form method="post" action="/crm/clients/{{ $client->id }}/contacts/{{ $contact->id }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $contact->version }}"><label><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление контакта</label><button class="client-action secondary">Удалить</button></form></details>@endif</div>
@empty<p>Контактные лица пока не добавлены.</p>@endforelse
@if(!$client->archived_at)<details @if($errors->contact->any()) open @endif><summary>+ Добавить контакт</summary>@include('crm-contact-form',['entry'=>null])</details>@endif
</article>
