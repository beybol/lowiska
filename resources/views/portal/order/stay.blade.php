{{--
    Konfigurator rezerwacji — strona przed zamówieniem (zadanie 076, makieta 073 §2). Sama strona to układ portalu
    i tytuł; wybór, podgląd ceny i wejście do zamówienia rysuje komponent Livewire
    `App\Livewire\Portal\StayPurchase` (zadanie 080, ADR-038) — dostaje łowisko i podgląd policzony przez kontroler,
    więc pierwszy render nie liczy niczego drugi raz. GET niczego nie zapisuje; zamówienie tworzy POST „Dalej".
    Dane: `$fishery`, `$configuration`.
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', __('Book a position').' · '.$fishery->name)
@section('description', __('Book a position').' · '.$fishery->name)

@section('content')
    <livewire:portal.stay-purchase :fishery="$fishery" :configuration="$configuration" />
@endsection
