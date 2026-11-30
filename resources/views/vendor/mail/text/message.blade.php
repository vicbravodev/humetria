@props(['preheader' => null, 'reason' => null, 'company' => null, 'confidential' => false])
<x-mail::layout>
{!! $slot !!}
<x-slot:footer>
{!! $reason !!}

hecho con humetría{{ $company ? '' : ' · Humetría'.(config('mail.legal.address') ? ' · '.config('mail.legal.address') : '') }}: {{ url('/') }}/?utm_source=sello&utm_medium=correo&utm_campaign=hecho-con&utm_content=correo
</x-slot:footer>
</x-mail::layout>
