{{--
    Pozycje zamówienia z kwotami (zadanie 078) — tabela: nagłówek pozycji, podpis i numer pod spodem, kwota po prawej,
    na końcu wiersz sumy. `lines`: list<{title, subtitle, reference?, amount}>; `totalLabel` i `total` — wiersz sumy.
--}}
@props(['lines' => [], 'totalLabel' => null, 'total' => null])
@php
    $t = \App\Mail\MailTheme::class;
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px; border:1px solid {{ $t::LINE }}; border-radius:8px;">
    @foreach ($lines as $line)
        <tr>
            <td style="padding:10px 14px; font-size:14px; color:{{ $t::INK }}; vertical-align:top; border-bottom:1px solid {{ $t::LINE }};">
                <strong>{{ $line['title'] }}</strong>
                @if (filled($line['subtitle'] ?? null) || filled($line['reference'] ?? null))
                    <br><span style="font-size:13px; color:{{ $t::MUTED }};">{{ collect([$line['subtitle'] ?? null, $line['reference'] ?? null])->filter()->implode(' · ') }}</span>
                @endif
            </td>
            <td align="right" style="padding:10px 14px; font-size:14px; color:{{ $t::INK }}; font-weight:600; white-space:nowrap; vertical-align:top; border-bottom:1px solid {{ $t::LINE }};">{{ $line['amount'] }}</td>
        </tr>
    @endforeach
    @if ($total !== null)
        <tr>
            <td style="padding:10px 14px; font-size:15px; color:{{ $t::INK }}; font-weight:bold;">{{ $totalLabel }}</td>
            <td align="right" style="padding:10px 14px; font-size:15px; color:{{ $t::INK }}; font-weight:bold; white-space:nowrap;">{{ $total }}</td>
        </tr>
    @endif
</table>
