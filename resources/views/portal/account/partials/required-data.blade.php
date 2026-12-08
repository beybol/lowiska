{{--
    Dane dodatkowe, których łowisko wymaga — na ekranie połączenia konta z łowiskiem (049, 067; zadanie 072, R25/R97):
    połączenie jest zgodą na udostępnienie pól wymaganych dziś i uzupełnionych w koncie. Pole nieuzupełnione nie blokuje
    połączenia — udostępni się przy zakupie online (R34). Wejście: `$requiredData` z `AnglerDataSharing::linkPreview()`.
--}}
@if ($requiredData !== [])
    <div class="contents" data-link-required-data>
        @foreach ($requiredData as $row)
            <dt class="text-muted">{{ $row['field']->label() }}</dt>
            <dd>
                @if ($row['value'] === null)
                    <span class="text-muted">{{ __('not provided — you will add it in your account or with your next online purchase') }}</span>
                @elseif ($row['field'] === \App\Enums\AnglerDataField::Photo)
                    {{ __('added') }}
                @else
                    {{ $row['value'] }}
                @endif
            </dd>
        @endforeach
    </div>
@endif
