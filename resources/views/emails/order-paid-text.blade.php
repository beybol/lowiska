@extends('emails.text.layout')

@section('body')
{!! $greeting !!} {!! __('The fishery :fishery confirms your purchase.', ['fishery' => $fisheryName]) !!}

@foreach ($lines as $line)
- {!! $line['title'] !!}: {!! $line['amount'] !!}
@if (filled($line['subtitle']) || filled($line['reference']))
  {!! collect([$line['subtitle'], $line['reference']])->filter()->implode(' · ') !!}
@endif
@endforeach
{!! __('Amount paid') !!}: {!! $total !!}
@if ($refundRules !== [])

{!! __('Refund policy for this purchase') !!}:
@foreach ($refundRules as $rule)
- {!! $rule['title'] !!}: {!! implode('; ', $rule['rules']) !!}
@endforeach
@endif
@if ($documents !== [])

{!! __('Documents accepted with this purchase') !!}:
@foreach ($documents as $document)
- {!! $document['title'] !!}@if ($document['version']) — {!! __('version of :date', ['date' => $document['version']]) !!}@endif{!! $document['url'] ? ': '.$document['url'] : '' !!}
@endforeach
@endif

{!! __('See it in your account') !!}: {!! $accountUrl !!}

@include('emails.text.details', ['details' => $fisheryDetails])
@endsection
