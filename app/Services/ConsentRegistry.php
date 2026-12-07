<?php

namespace App\Services;

use App\Enums\ConsentChannel;
use App\Enums\ConsentContext;
use App\Enums\ConsentDecision;
use App\Enums\ConsentKind;
use App\Enums\ConsentSender;
use App\Enums\DocumentType;
use App\Enums\PlatformAudience;
use App\Models\ConsentEvent;
use App\Models\Document;
use App\Models\Fishery;
use App\Models\FisheryAngler;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * JEDYNE wejście do rejestru zgód i akceptacji (zadanie 049, ADR-028) — zapis i odczyt.
 *
 * - **Wymagane dokumenty** to obowiązujące wersje z flagą `required_at_registration`: Fisherya przy
 *   założeniu konta, łowiska przy połączeniu konta z łowiskiem (od 049 to jest znaczenie tej flagi).
 *   ⚠️ Dopóki dokument nie ma wersji obowiązującej, nie ma czego akceptować — pole zgody się nie pojawia.
 * - Regulamin to **akceptacja**, polityka prywatności — **potwierdzenie zapoznania się**
 *   (`ConsentKind::forDocument()`).
 * - Formularze pytają o zgody polami `consents[<id wersji>]`; reguły i komunikaty daje `rules()`/`messages()`.
 *   Identyfikator wersji w nazwie pola sprawia, że wersja zmieniona między wyświetleniem a wysłaniem
 *   formularza nie zostanie zaakceptowana „w ciemno" — pole nowej wersji jest puste i walidacja odmawia.
 * - **Zgody marketingowe** (nadawca + kanał, per łowisko): odczyt `marketingAllowed()` — każda wysyłka marketingowa
 *   pyta tę metodę; zapis zgód Fisherya z profilu wędkarza `recordPlatformMarketing()` (zadanie 066). Link wypisu
 *   i zgody łowisk — kolejne zadania.
 */
final class ConsentRegistry
{
    /**
     * Wersja treści klauzuli marketingu Fisherya (ADR-028 §3) — zapisywana w każdym zdarzeniu. Zmiana treści klauzuli
     * w profilu (`Fisherya may send me marketing information…`) = nowa wartość.
     */
    public const PLATFORM_MARKETING_CLAUSE_VERSION = '2026-12-11';

    /**
     * Kanały zgód marketingowych Fisherya w profilu (zadanie 066, R6, M10) — push dochodzi razem z kanałem push,
     * telefon nie dotyczy Fisherya (system nie dzwoni).
     *
     * @var list<ConsentChannel>
     */
    public const PROFILE_MARKETING_CHANNELS = [ConsentChannel::Email, ConsentChannel::Sms];

    /**
     * Wymagane przy zakładaniu konta dokumenty Fisherya danego adresata (zadanie 065, ADR-035): wędkarza — rejestracja
     * w portalu, Google, konto z linku łowiska; łowiska — „Załóż konto łowiska".
     *
     * @return list<Document>
     */
    public function requiredPlatformDocuments(PlatformAudience $audience = PlatformAudience::Angler): array
    {
        $documents = new PlatformDocuments;

        return $this->required(fn (DocumentType $type): ?Document => $documents->current($type, $audience));
    }

    /**
     * @return list<Document>
     */
    public function requiredFisheryDocuments(Fishery $fishery): array
    {
        $documents = new FisheryDocuments($fishery);

        return $this->required(fn (DocumentType $type): ?Document => $documents->current($type));
    }

    /**
     * Akceptacja (albo zapoznanie się) każdej z podanych wersji — jedno zdarzenie na wersję.
     *
     * @param  iterable<Document>  $documents
     */
    public function recordDocuments(
        User $user,
        iterable $documents,
        ConsentContext $context,
        ?FisheryAngler $angler = null,
        ?string $ipAddress = null,
        ?string $locale = null,
    ): void {
        foreach ($documents as $document) {
            ConsentEvent::query()->create([
                'user_id' => $user->getKey(),
                'kind' => ConsentKind::forDocument($document->type),
                'decision' => ConsentDecision::Granted,
                'context' => $context,
                'document_id' => $document->getKey(),
                // Wariant, który wędkarz zobaczył — tłumaczenie w jego języku albo treść wiążąca.
                'locale' => $document->variantFor($locale ?? app()->getLocale())['locale'],
                'fishery_id' => $document->fishery_id,
                'fishery_angler_id' => $angler?->getKey(),
                'ip_address' => $ipAddress,
                'occurred_at' => CarbonImmutable::now(),
            ]);
        }
    }

    public function hasAccepted(User $user, Document $document): bool
    {
        return ConsentEvent::query()
            ->where('user_id', $user->getKey())
            ->where('document_id', $document->getKey())
            ->where('decision', ConsentDecision::Granted->value)
            ->exists();
    }

    /**
     * Czy nadawca może wysłać wędkarzowi wiadomość marketingową tym kanałem — ostatnie zdarzenie dla tej
     * pary decyduje; brak zdarzeń = brak zgody. Zgoda łowiska jest per łowisko (ADR-028 §3).
     */
    public function marketingAllowed(User $user, ConsentSender $sender, ConsentChannel $channel, ?Fishery $fishery = null): bool
    {
        $latest = ConsentEvent::query()
            ->where('user_id', $user->getKey())
            ->where('kind', ConsentKind::Marketing->value)
            ->where('sender', $sender->value)
            ->where('channel', $channel->value)
            ->when(
                $sender === ConsentSender::Fishery,
                fn ($query) => $query->where('fishery_id', $fishery?->getKey()),
                fn ($query) => $query->whereNull('fishery_id'),
            )
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        return $latest instanceof ConsentEvent && $latest->decision === ConsentDecision::Granted;
    }

    /**
     * Decyzja wędkarza o marketingu Fisherya danym kanałem (zadanie 066, R6) — NOWE zdarzenie `granted` albo
     * `withdrawn`; rejestr nigdy nie nadpisuje historii. Decyzja równa bieżącemu stanowi niczego nie zapisuje.
     *
     * @return bool czy powstało zdarzenie
     */
    public function recordPlatformMarketing(User $user, ConsentChannel $channel, bool $granted, ConsentContext $context, ?string $ipAddress = null): bool
    {
        if ($this->marketingAllowed($user, ConsentSender::Fisherya, $channel) === $granted) {
            return false;
        }

        ConsentEvent::query()->create([
            'user_id' => $user->getKey(),
            'kind' => ConsentKind::Marketing,
            'decision' => $granted ? ConsentDecision::Granted : ConsentDecision::Withdrawn,
            'context' => $context,
            'sender' => ConsentSender::Fisherya,
            'channel' => $channel,
            'clause_version' => self::PLATFORM_MARKETING_CLAUSE_VERSION,
            'locale' => app()->getLocale(),
            'ip_address' => $ipAddress,
            'occurred_at' => CarbonImmutable::now(),
        ]);

        return true;
    }

    /**
     * Zaakceptowane dokumenty konta (Fisherya i łowisk) — od najnowszych, do odczytu w profilu (zadanie 066).
     *
     * @return list<ConsentEvent>
     */
    public function acceptedDocuments(User $user): array
    {
        return ConsentEvent::query()
            ->with(['document.fishery'])
            ->where('user_id', $user->getKey())
            ->whereNotNull('document_id')
            ->where('decision', ConsentDecision::Granted->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    /**
     * @param  list<Document>  $documents
     * @return array<string, array<int, string>>
     */
    public static function rules(array $documents): array
    {
        $rules = [];

        foreach ($documents as $document) {
            $rules['consents.'.$document->getKey()] = ['accepted'];
        }

        return $rules;
    }

    /**
     * @param  list<Document>  $documents
     * @return array<string, string>
     */
    public static function messages(array $documents): array
    {
        $messages = [];

        foreach ($documents as $document) {
            $messages['consents.'.$document->getKey().'.accepted'] = __('Confirm: :document.', [
                'document' => $document->variantFor(app()->getLocale())['title'],
            ]);
        }

        return $messages;
    }

    /** Etykieta pola zgody — „Akceptuję…" przy regulaminie, „Zapoznałem się…" przy polityce prywatności. */
    public static function label(Document $document): string
    {
        $title = $document->variantFor(app()->getLocale())['title'];

        return ConsentKind::forDocument($document->type) === ConsentKind::Acknowledgement
            ? __('I have read: :document', ['document' => $title])
            : __('I accept: :document', ['document' => $title]);
    }

    /**
     * @param  callable(DocumentType): ?Document  $current
     * @return list<Document>
     */
    private function required(callable $current): array
    {
        $required = [];

        foreach (DocumentType::cases() as $type) {
            $document = $current($type);

            if ($document instanceof Document && $document->required_at_registration) {
                $required[] = $document;
            }
        }

        return $required;
    }
}
