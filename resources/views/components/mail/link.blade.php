{{-- Odnośnik w treści maila (zadanie 078) — kolor z `MailTheme`, bez stylu wpisanego w widok wiadomości. --}}
@props(['href'])
<a href="{{ $href }}" style="color:{{ \App\Mail\MailTheme::PRIMARY }};">{{ $slot }}</a>
