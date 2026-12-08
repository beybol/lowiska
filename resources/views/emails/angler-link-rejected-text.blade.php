@extends('emails.text.layout')

@section('body')
{!! __('The owner of the address below has a Fisherya account and says that the reservations and permits entered under this address at :fishery are not theirs.', ['fishery' => $fisheryName]) !!}

@include('emails.text.details', ['details' => $details])

{!! __('Please check whether the address was entered with a typo. Their active reservations and permits are in “To contact”. After you correct the address or enter a new reservation or permit, the angler gets a new confirmation request.') !!}

{!! __('Open the anglers of the fishery') !!}: {!! $panelUrl !!}
@endsection
