<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason">
    @foreach ($paragraphs as $paragraph)
        <x-mail.text>{{ $paragraph }}</x-mail.text>
    @endforeach

    <x-mail.button :href="$panelUrl">{{ $buttonLabel }}</x-mail.button>
</x-mail.layout>
