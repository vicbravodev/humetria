{{-- The same link to whoever has not answered yet, with the last day up front. Never the survey's name nor its questions. --}}
<x-mail::message :company="$company" :portal-url="$portalUrl ?? null" :confidential="true" preheader="Le tomará unos minutos, desde su celular o computadora.">
<x-slot:reason>Le escribimos porque aún no recibimos sus respuestas. Si ya las envió, ignore este mensaje.@if ($contact) ¿Dudas? Escriba a <a href="mailto:{{ $contact }}">{{ $contact }}</a>.@endif</x-slot:reason>
<h1>{{ $title }}</h1>
<p>Hola, {{ $name }}:</p>
<p>{{ $company->tradeName }} sigue esperando sus respuestas a la encuesta. {{ $privacyNotice }}</p>
@include('mail.partials.facts', ['facts' => ['Último día' => $lastDay]])
<x-mail::action>
<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>
</x-mail::action>
<p class="note">El enlace es personal: no lo reenvíe.</p>
@include('mail.partials.link', ['url' => $actionUrl, 'formal' => true])
</x-mail::message>
