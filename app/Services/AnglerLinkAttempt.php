<?php

namespace App\Services;

use App\Enums\ConfirmationSource;
use App\Models\Document;
use App\Models\User;

/**
 * Parametry jednego połączenia relacji z kontem (`AnglerLinking::attach()`) — wspólne dla linku z maila (049)
 * i „Przekaż dane do łowiska" z konta (067). Różni je wyłącznie wejście, zdarzenie w dzienniku i źródło
 * potwierdzenia oczekujących rekordów. Zakup online (077) łączy relację bez potwierdzania czegokolwiek —
 * `confirmationSource` jest wtedy `null`.
 */
final readonly class AnglerLinkAttempt
{
    /**
     * @param  list<Document>  $fisheryDocuments  wymagane dokumenty łowiska zaakceptowane w formularzu
     * @param  string  $phoneChoice  przy konflikcie telefonu: `profile` · `save` · `fishery`
     */
    public function __construct(
        public User $user,
        public array $fisheryDocuments,
        public string $phoneChoice,
        public ?string $ipAddress,
        public string $event,
        public ?ConfirmationSource $confirmationSource,
    ) {}
}
