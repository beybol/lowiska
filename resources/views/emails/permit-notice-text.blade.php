@extends('emails.text.layout')

@section('body')
{!! __('The fishery has entered a fishing permit for you. It is valid in its season — you do not need to do anything.') !!}

@include('emails.text.details', ['details' => $details])

{!! __('If you did not buy this permit, let the fishery know.') !!}

{!! $canResign ? __('Cancel / this is not me') : __('This is not me') !!}: {!! $manageUrl !!}
@endsection
