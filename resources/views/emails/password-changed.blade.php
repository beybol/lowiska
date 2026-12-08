<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason">
    <x-mail.text>{{ $body }}</x-mail.text>

    <x-mail.text>{{ $signedOut }}</x-mail.text>

    <x-mail.button :href="$accountUrl">{{ __('Open your account') }}</x-mail.button>

    <x-mail.text muted>{{ $notYou }} <x-mail.link :href="$resetUrl">{{ __('Reset password') }}</x-mail.link></x-mail.text>
</x-mail.layout>
