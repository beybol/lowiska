<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason" :preheader="__('The fishery :fishery confirms your purchase.', ['fishery' => $fisheryName])">
    <x-mail.text>{{ $greeting }} {{ __('The fishery :fishery confirms your purchase.', ['fishery' => $fisheryName]) }}</x-mail.text>

    <x-mail.lines :lines="$lines" :total-label="__('Amount paid')" :total="$total" />

    @if ($refundRules !== [])
        <x-mail.notice>
            <strong>{{ __('Refund policy for this purchase') }}:</strong><br>
            @foreach ($refundRules as $rule)
                {{ $rule['title'] }}: {{ implode('; ', $rule['rules']) }}<br>
            @endforeach
        </x-mail.notice>
    @endif

    @if ($documents !== [])
        <x-mail.text muted>
            {{ __('Documents accepted with this purchase') }}:
            @foreach ($documents as $document)
                <br>@if ($document['url'])<x-mail.link :href="$document['url']">{{ $document['title'] }}</x-mail.link>@else{{ $document['title'] }}@endif
                @if ($document['version']) — {{ __('version of :date', ['date' => $document['version']]) }}@endif
            @endforeach
        </x-mail.text>
    @endif

    <x-mail.button :href="$accountUrl">{{ __('See it in your account') }}</x-mail.button>

    <x-mail.details :rows="$fisheryDetails" :title="__('Fishery')" />
</x-mail.layout>
