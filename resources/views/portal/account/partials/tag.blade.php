{{-- Etykieta statusu w koncie wędkarza. Parametry: `$label`, `$tone` (ok · warn · err · muted). --}}
<span @class([
    'inline-flex items-center rounded-full px-2.5 py-0.5 text-[12px] font-semibold',
    'bg-ok-bg text-ok' => $tone === 'ok',
    'bg-warn-bg text-warn' => $tone === 'warn',
    'bg-err-bg text-err' => $tone === 'err',
    'bg-line2 text-muted' => $tone === 'muted',
])>{{ $label }}</span>
