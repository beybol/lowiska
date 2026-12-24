@extends('emails.text.layout')

@section('body')
@foreach ($paragraphs as $paragraph)
{!! $paragraph !!}

@endforeach
{!! $buttonLabel !!}: {!! $panelUrl !!}
@endsection
