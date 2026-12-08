<?php

namespace App\Services\Orders;

use App\Enums\AnglerDataField;
use App\Enums\ConsentContext;
use App\Models\Document;
use App\Models\Fishery;
use App\Models\Order;
use App\Models\User;
use App\Services\AnglerDataSharing;
use App\Services\ConsentRegistry;
use App\Services\Payments\PaymentCheckout;

/**
 * Warunki przejścia z podsumowania zamówienia do płatności (zadanie 077, R137, R139; 075 R202) — JEDYNE wejście
 * „Przejdź do płatności" i jedyny dom pytań „czego jeszcze brakuje temu zamówieniu".
 *
 * Zanim płatność się zacznie, konto musi mieć: telefon (073 R44), dane dodatkowe wymagane przez łowisko sprzedaży
 * (072, `AnglerDataSharing::missingForPurchase()`) i akceptację wymaganych dokumentów — łowiska oraz Fisherya — w wersji
 * obowiązującej dziś. Dokument raz zaakceptowany w bieżącej wersji nie wraca na podsumowanie
 * (`ConsentRegistry::hasAccepted()`); nowa wersja wraca.
 *
 * ⚠️ **Warunki sprawdza serwer w `pay()`, nie formularz** — bezpośredni POST na adres płatności bez zgód albo bez
 * danych dostaje odmowę i niczego nie zaczyna. Nie wołaj `PaymentCheckout::begin()` z kontrolera z pominięciem tej
 * klasy.
 *
 * Akceptacje zapisują się w chwili „Przejdź do płatności" z kontekstem `Purchase` i BEZ relacji wędkarza z łowiskiem
 * — relacja powstaje dopiero przy realizacji (ADR-036). Wersje obowiązujące w chwili zakupu trafiają też do zamówienia
 * (`orders.documents`).
 */
final class OrderCheckout
{
    public function __construct(
        private readonly ConsentRegistry $consents,
        private readonly PaymentCheckout $payments,
    ) {}

    /**
     * Dokumenty do zaakceptowania na podsumowaniu: wymagane dokumenty łowiska sprzedaży i Fisherya (dla wędkarzy),
     * których bieżącej wersji konto jeszcze nie zaakceptowało.
     *
     * @return list<Document>
     */
    public function documentsToAccept(Order $order, User $user): array
    {
        $fishery = $order->fishery;
        $required = [
            ...($fishery instanceof Fishery ? $this->consents->requiredFisheryDocuments($fishery) : []),
            ...$this->consents->requiredPlatformDocuments(),
        ];

        return array_values(array_filter($required, fn (Document $document): bool => ! $this->consents->hasAccepted($user, $document)));
    }

    /**
     * Dane dodatkowe wymagane przez łowisko sprzedaży, których konto nie ma (072, R135).
     *
     * @return list<AnglerDataField>
     */
    public function missingData(Order $order, User $user): array
    {
        return $order->fishery instanceof Fishery ? AnglerDataSharing::missingForPurchase($user, $order->fishery) : [];
    }

    public function needsPhone(User $user): bool
    {
        return blank($user->phone);
    }

    /**
     * „Przejdź do płatności": braki → odmowa z komunikatami dla pól podsumowania; komplet → zapis akceptacji
     * i rozpoczęcie płatności (`PaymentCheckout::begin()`).
     *
     * @param  array<array-key, mixed>  $accepted  pola `consents[<id wersji>]` z formularza
     */
    public function pay(Order $order, User $user, array $accepted, ?string $ipAddress = null): OrderCheckoutOutcome
    {
        $documents = $this->documentsToAccept($order, $user);
        $errors = $this->blockers($order, $user, $documents, $accepted);

        if ($errors !== []) {
            return new OrderCheckoutOutcome($errors);
        }

        // Zamówienie po terminie albo już zamknięte: odmowę daje rozpoczęcie płatności; akceptacji nie zapisujemy.
        if ($order->isHolding()) {
            $this->consents->recordDocuments($user, $documents, ConsentContext::Purchase, null, $ipAddress);
        }

        return new OrderCheckoutOutcome(payment: $this->payments->begin($order, $this->documentVersions($order)));
    }

    /**
     * @param  list<Document>  $documents
     * @param  array<array-key, mixed>  $accepted
     * @return array<string, string>
     */
    private function blockers(Order $order, User $user, array $documents, array $accepted): array
    {
        $errors = [];

        if ($this->needsPhone($user)) {
            $errors['phone'] = __('Add your phone number — the fishery needs it to contact you.');
        }

        $missing = $this->missingData($order, $user);

        if ($missing !== []) {
            $errors['details'] = __('Add the details required by the fishery: :fields.', [
                'fields' => implode(', ', array_map(fn (AnglerDataField $field): string => $field->label(), $missing)),
            ]);
        }

        $messages = ConsentRegistry::messages($documents);

        foreach ($documents as $document) {
            $key = (string) $document->getKey();

            if (! in_array($accepted[$key] ?? null, ['1', 1, true, 'on', 'yes'], true)) {
                $errors['consents.'.$key] = $messages['consents.'.$key.'.accepted'];
            }
        }

        return $errors;
    }

    /**
     * Wersje dokumentów ZAAKCEPTOWANE przy zakupie: wymagane dokumenty łowiska pod rodzajem, wymagane dokumenty
     * Fisherya pod `platform_<rodzaj>` — dokładnie te, bez których `pay()` nie przepuszcza (zaakceptowane teraz albo
     * wcześniej w tej samej wersji). ⚠️ Dokument łowiska, którego akceptacji łowisko nie wymaga, tu nie trafia:
     * potwierdzenie zakupu nie może twierdzić, że wędkarz zaakceptował coś, o co nikt go nie pytał.
     *
     * @return array<string, int>
     */
    private function documentVersions(Order $order): array
    {
        $versions = [];

        foreach ($order->fishery instanceof Fishery ? $this->consents->requiredFisheryDocuments($order->fishery) : [] as $document) {
            $versions[$document->type->value] = (int) $document->getKey();
        }

        foreach ($this->consents->requiredPlatformDocuments() as $document) {
            $versions['platform_'.$document->type->value] = (int) $document->getKey();
        }

        return $versions;
    }
}
