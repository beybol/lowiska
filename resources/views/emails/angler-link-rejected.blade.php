<x-mail.layout :title="$subjectLine" :reason="$reason" :preheader="__('Please check the email address of this angler.')">
    <x-mail.text>{{ __('The owner of the address below has a Fisherya account and says that the reservations and permits entered under this address at :fishery are not theirs.', ['fishery' => $fisheryName]) }}</x-mail.text>

    <x-mail.details :rows="$details" :title="__('Angler details entered by the fishery')" />

    <x-mail.notice>{{ __('Please check whether the address was entered with a typo. Their active reservations and permits are in “To contact”. After you correct the address or enter a new reservation or permit, the angler gets a new confirmation request.') }}</x-mail.notice>

    <x-mail.button :href="$panelUrl">{{ __('Open the anglers of the fishery') }}</x-mail.button>
</x-mail.layout>
