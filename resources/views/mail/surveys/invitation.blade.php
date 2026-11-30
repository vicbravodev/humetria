{{-- The first email of a survey of the company: who asks, who sees the answers and until when. Never the survey's name nor its questions. --}}
<x-mail::message :company="$company" :portal-url="$portalUrl ?? null" :confidential="true" preheader="Desde su celular o computadora, hasta el {{ $lastDay }}.">
<x-slot:reason>Recibe este correo porque {{ $company->tradeName }} lo registró como parte de su equipo.@if ($contact) ¿Dudas? Escriba a <a href="mailto:{{ $contact }}">{{ $contact }}</a>.@endif</x-slot:reason>
<h1>{{ $company->tradeName }} quiere conocer su opinión</h1>
<p>Hola, {{ $name }}:</p>
<p>{{ $company->tradeName }} le invita a contestar una encuesta. Le tomará unos minutos.</p>
@include('mail.partials.callout', ['tone' => 'accent', 'icon' => 'lock', 'lines' => [
    e($privacyNotice),
]])
@include('mail.partials.facts', ['facts' => ['Desde' => 'Su celular o computadora', 'Hasta el' => $lastDay]])
<x-mail::action>
<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>
</x-mail::action>
<p class="note">El enlace es personal: no lo reenvíe.</p>
@include('mail.partials.link', ['url' => $actionUrl, 'formal' => true])
</x-mail::message>
