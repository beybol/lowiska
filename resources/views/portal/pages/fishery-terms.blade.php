{{-- Regulamin dla łowisk — wersja obowiązująca dokumentu Fisherya dla łowisk (zadanie 065, ADR-035) albo treść zastępcza. --}}
@extends('portal.layout')

@section('title', __('Terms for fisheries'))
@section('description', __('Terms for fisheries') . ' · Fisherya')

@section('content')
    @include('portal.partials.page', [
        'eyebrow' => __('Legal documents'),
        'heading' => $document['title'] ?? __('Terms for fisheries'),
        'body' => $document['body'] ?? null,
    ])
@endsection
