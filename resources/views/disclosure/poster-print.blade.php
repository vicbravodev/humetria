<x-print.poster :brand="$brand" caption="Para las personas trabajadoras" title="Lo que la empresa le informa sobre su bienestar"
    lead="La política, las medidas y los resultados de la evaluación, en su celular."
    :qr="$qr" :qr-alt="'Código QR de la página de '.($center['name'] ?? $company)" :url="$url" :center="$center['name'] ?? null"
    :items="['No pide cuenta ni contraseña', 'No guardamos quién entra', ...($channel ? ['También ahí puede presentar una queja'] : [])]" />
