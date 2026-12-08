<x-mail.layout :title="$subjectLine" :reason="$reason" :preheader="__('An angler has paid an online order at :fishery.', ['fishery' => $fisheryName])">
    <x-mail.text>{{ __('An angler has paid an online order at :fishery.', ['fishery' => $fisheryName]) }}</x-mail.text>

    <x-mail.details :rows="$details" />

    <x-mail.lines :lines="$lines" :total-label="__('Amount paid')" :total="$total" />

    <x-mail.button :href="$panelUrl">{{ __('Open in the panel') }}</x-mail.button>
</x-mail.layout>
