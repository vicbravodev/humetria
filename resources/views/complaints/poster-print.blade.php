<x-print.poster :brand="$brand" caption="Quejas y denuncias" title="¿Algo no está bien en su trabajo?"
    :lead="'Cuéntelo de forma anónima o confidencial. Le respondemos en '.$resolveWithinDays.' días.'"
    :qr="$qr" :qr-alt="'Código QR del canal de quejas de '.$company" :url="$url"
    :items="['Mal ambiente de trabajo', 'Violencia laboral', 'Un hecho muy grave que le afectó']" />
