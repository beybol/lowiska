@extends('emails.text.layout')

@section('body')
{!! __('The fishery has entered a fishing permit for you. Please confirm it with one click — no account is needed.') !!}

@include('emails.text.details', ['details' => $details])

{!! __('Confirm permit') !!}: {!! $confirmUrl !!}

{!! $canResign ? __('Cancel / this is not me') : __('This is not me') !!}: {!! $manageUrl !!}

{!! __('After confirming, you can sign in to your Fisherya account or create one to keep your permits and reservations in one place.') !!}
@endsection
