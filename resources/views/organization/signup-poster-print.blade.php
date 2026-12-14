{{-- The printed poster of a signup link: for the people of one center, so it names no platform and never prints the keyword. --}}
<x-print.poster :brand="$brand" caption="Alta de personal" :center="$center" :title="'¿Trabaja en '.$center.'?'"
    lead="Regístrese desde su celular."
    :qr="$qr" :qr-alt="'Código QR para registrarse en '.$center" :url="$url" :credit="false"
    :items="['Escanee el código con la cámara de su celular.', 'Escriba su nombre, su celular y su sexo.', 'Cuando Recursos Humanos apruebe su alta, le llegará la invitación por WhatsApp o por correo.']" />
