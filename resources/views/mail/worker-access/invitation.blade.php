{{--
    RH's invitation to the person's portal, in «usted»: the headline (its subject), the greeting, its lines, the button and the
    fine print, as the fallback view, and the QR of the same link, a picture inside the mail ($qr, its cid:), for whoever reads it
    on a computer and enters with the app or the camera of their phone.
--}}
<x-mail::message :company="$company" :portal-url="$portalUrl ?? null">
<h1>{{ $subject }}</h1>
<p>{{ $greeting }}:</p>
@foreach ($introLines as $line)
<p>{{ $line }}</p>
@endforeach
<x-mail::action>
<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>
</x-mail::action>
@foreach ($outroLines as $line)
<p class="note">{{ $line }}</p>
@endforeach
<p class="note">Si abre este correo en una computadora, también puede escanear este QR con la app de Humetría o con la cámara de su teléfono:</p>
<p><img src="{{ $qr }}" width="180" height="180" alt="Código QR de su invitación"></p>
@include('mail.partials.link', ['url' => $actionUrl, 'formal' => $formal])
</x-mail::message>
