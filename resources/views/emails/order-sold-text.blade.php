@extends('emails.text.layout')

@section('body')
{!! __('An angler has paid an online order at :fishery.', ['fishery' => $fisheryName]) !!}

@include('emails.text.details', ['details' => $details])

@foreach ($lines as $line)
- {!! $line['title'] !!}: {!! $line['amount'] !!}
@if (filled($line['subtitle']) || filled($line['reference']))
  {!! collect([$line['subtitle'], $line['reference']])->filter()->implode(' · ') !!}
@endif
@endforeach
{!! __('Amount paid') !!}: {!! $total !!}

{!! __('Open in the panel') !!}: {!! $panelUrl !!}
@endsection
