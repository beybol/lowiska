<x-mail.layout :title="$subjectLine" :fishery="$fishery" :reason="$reason" :preheader="__('The fishery has entered a fishing permit for you — confirm it with one click.')">
    <x-mail.text>{{ __('The fishery has entered a fishing permit for you. Please confirm it with one click — no account is needed.') }}</x-mail.text>

    <x-mail.details :rows="$details" :title="__('Permit details')" />

    <x-mail.button :href="$confirmUrl">{{ __('Confirm permit') }}</x-mail.button>
    <x-mail.button :href="$manageUrl" variant="secondary">{{ $canResign ? __('Cancel / this is not me') : __('This is not me') }}</x-mail.button>

    <x-mail.text muted>{{ __('After confirming, you can sign in to your Fisherya account or create one to keep your permits and reservations in one place.') }}</x-mail.text>
</x-mail.layout>
