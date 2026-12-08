@extends('emails.text.layout')

@section('body')
{!! $body !!}

{!! $signedOut !!}

{!! __('Open your account') !!}: {!! $accountUrl !!}

{!! $notYou !!}

{!! __('Reset password') !!}: {!! $resetUrl !!}
@endsection
