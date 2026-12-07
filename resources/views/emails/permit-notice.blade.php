<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason" :preheader="__('The fishery has entered a fishing permit for you.')">
    <x-mail.text>{{ __('The fishery has entered a fishing permit for you. It is valid in its season — you do not need to do anything.') }}</x-mail.text>

    <x-mail.details :rows="$details" :title="__('Permit details')" />

    <x-mail.text muted>{{ __('If you did not buy this permit, let the fishery know.') }}</x-mail.text>
    <x-mail.button :href="$manageUrl" variant="secondary">{{ $canResign ? __('Cancel / this is not me') : __('This is not me') }}</x-mail.button>
</x-mail.layout>
