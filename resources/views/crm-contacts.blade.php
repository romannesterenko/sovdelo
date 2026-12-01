<article id="client-contacts"><h2><svg aria-hidden="true"><use href="#i-users"/></svg>Контактные лица</h2>
@if($errors->contact->any())<div role="alert">@foreach($errors->contact->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@forelse($contacts as $contact)
<div class="crm-contact"><strong>{{ $contact->name }}</strong> @if($contact->is_primary)<span class="tag">Основной</span>@endif
<p>{{ $contact->position }}</p><p>{{ $contact->phone }} {{ $contact->email }}</p><p>{{ $contact->notes }}</p>
@if(!$client->archived_at)<details><summary>Редактировать</summary>@include('crm-contact-form',['entry'=>$contact])</details>@endif</div>
@empty<p>Контактные лица пока не добавлены.</p>@endforelse
@if(!$client->archived_at)<details @if($errors->contact->any()) open @endif><summary>+ Добавить контакт</summary>@include('crm-contact-form',['entry'=>null])</details>@endif
</article>
