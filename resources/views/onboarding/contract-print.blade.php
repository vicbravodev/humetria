{{-- The contract of art. 25 LFT on paper: every word as the server writes it (ContractDraft::text()), the same the person reads
     in their portal. Nothing is added to it but the sheet; the two lines to sign are the screen's. --}}
<x-print.document :sheet="$sheet" :title="$contract['title']" :subtitle="$contract['employer']">
    <div class="contract">
        <p>{{ $contract['intro'] }}</p>
        <ol>
            @foreach ($contract['fractions'] as $fraction)
                <li><span class="number">{{ $fraction['number'] }}.</span><span class="pre"><b>{{ $fraction['title'] }}.</b> {{ $fraction['body'] }}</span></li>
            @endforeach
        </ol>
    </div>

    <x-slot:close>
        <p class="contract">{{ $contract['closing'] }}</p>
        <div class="sign"><div>Por {{ $contract['employer'] }}</div><div>{{ $worker }}<br>La persona trabajadora</div></div>
    </x-slot:close>
</x-print.document>
