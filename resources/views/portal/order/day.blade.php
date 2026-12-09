{{--
    Konfigurator dniówki albo wejściówki — strona przed zamówieniem (zadanie 086, 086-R5). Sama strona to układ portalu
    i tytuł; wybór, podgląd ceny i wejście do zamówienia rysuje komponent Livewire `App\Livewire\Portal\DayPurchase`
    — dostaje łowisko i podgląd policzony przez kontroler. GET niczego nie zapisuje; zamówienie tworzy POST „Dalej".
    Dane: `$fishery`, `$configuration`.
--}}
@extends('portal.layout', ['noCanonical' => true])

@section('title', $configuration->kind->label().' · '.$fishery->name)
@section('description', $configuration->kind->label().' · '.$fishery->name)

@section('content')
    <livewire:portal.day-purchase :fishery="$fishery" :configuration="$configuration" />
@endsection
