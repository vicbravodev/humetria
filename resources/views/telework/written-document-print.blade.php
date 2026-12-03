<x-print.document :sheet="$sheet" :title="$document['title']" :subtitle="'Versión '.$document['version'].' · publicada el '.$document['publishedOn']">
    @foreach ($document['sections'] as $section)
        <h2>{{ $section['heading'] }}</h2>
        <p class="pre">{{ $section['text'] }}</p>
    @endforeach
</x-print.document>
