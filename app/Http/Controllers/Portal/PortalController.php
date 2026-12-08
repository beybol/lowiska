<?php

namespace App\Http\Controllers\Portal;

use App\Enums\DocumentType;
use App\Enums\PlatformAudience;
use App\Http\Controllers\Controller;
use App\Models\Fishery;
use App\Services\Permits\PermitOffer;
use App\Services\PlatformDocuments;
use App\Services\PortalFisheries;
use App\Services\PortalFisheryPage;
use App\Services\PortalLocale;
use App\Services\PortalRoutes;
use App\Services\PortalSlugs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Strony portalu wędkarza — zadanie 031, adresy wg ADR-021 (opcja B).
 *
 * ⚠️ **Portal niczego nie liczy.** Cena, sprzedawalność i zasady pochodzą z warstwy oferty
 * (032/033); tutaj są wyłącznie trasy, lista łowisk opublikowanych i strony informacyjne.
 */
class PortalController extends Controller
{
    /** `/` → strona główna w języku wędkarza (cookie → `Accept-Language` → PL). */
    public function root(Request $request): RedirectResponse
    {
        return redirect()->to(PortalRoutes::homeUrl(PortalLocale::resolve($request)), 302);
    }

    public function home(): View
    {
        $fisheries = PortalFisheries::listed();

        return view('portal.home', [
            'cards' => $fisheries->map(fn (Fishery $fishery): array => PortalFisheries::card($fishery))->all(),
        ]);
    }

    public function page(Request $request): View
    {
        $page = (string) $request->route()?->defaults['page'];

        return view("portal.pages.{$page}", [
            'page' => $page,
            'fisheryNames' => $page === 'for-fisheries'
                ? PortalFisheries::listed()->pluck('name')->all()
                : [],
            'document' => $this->platformDocument($page),
        ]);
    }

    /**
     * Regulamin i polityka prywatności portalu — dla wędkarzy i dla łowisk (zadanie 065, ADR-035) — wersja
     * obowiązująca dokumentu Fisherya w języku odwiedzającego (zadanie 049, ADR-028), treść przez `Str::sanitizeHtml()`. `null` = „Treść w przygotowaniu".
     *
     * @return array{title: string, body: string}|null
     */
    private function platformDocument(string $page): ?array
    {
        $document = null;

        foreach (PlatformAudience::cases() as $audience) {
            foreach ([DocumentType::Terms, DocumentType::PrivacyPolicy] as $type) {
                if (PortalRoutes::platformDocumentPage($type, $audience) === $page) {
                    $document = (new PlatformDocuments)->current($type, $audience);
                }
            }
        }

        if ($document === null) {
            return null;
        }

        $variant = $document->variantFor(app()->getLocale());

        return [
            'title' => $variant['title'],
            'body' => '<div class="prose-portal">'.Str::sanitizeHtml($variant['content']).'</div>',
        ];
    }

    /** `/{język}/{województwo}` — strona regionu „na później" (portal-v3 §5.2); do tego czasu 302. */
    public function region(string $locale): RedirectResponse
    {
        return redirect()->to(PortalRoutes::homeUrl($locale), 302);
    }

    /**
     * Strona łowiska pod adresem kanonicznym — zakładki „Mapa i terminy" i „Szczegóły" (032).
     *
     * ⚠️ Łowisko szukane **wyłącznie po slugu**; segment województwa jest ozdobą sprawdzaną
     * przekierowaniem 301 — korekta województwa łowiska nie psuje żadnego linku (ADR-021).
     */
    public function fishery(Request $request, string $locale, string $state, string $fishery): RedirectResponse|Response
    {
        $record = $this->publishedFishery($fishery);
        $canonical = $record !== null ? PortalRoutes::fisheryUrl($record, $locale) : null;

        if ($record === null || $canonical === null) {
            return self::notFound();
        }

        if ($record->state?->slug !== $state) {
            return redirect()->to($canonical, 301);
        }

        $loaded = PortalFisheryPage::load($record);

        // Kalendarz to komponent Livewire (`Livewire\Portal\FisheryCalendar`, ADR-038): stan czyta z adresu sam,
        // a od strony dostaje wczytane łowisko i wyciąg zasad — ta sama instancja w kalendarzu i w Cenniku (038).
        return response()->view('portal.fishery', [
            'fishery' => $loaded,
            'page' => new PortalFisheryPage($loaded),
            // Oferta pozwoleń (zadanie 077) — pusta tam, gdzie nie działa zakup online: zakładki wtedy nie ma.
            'permitOffer' => PermitOffer::for($loaded, $request->user()),
        ]);
    }

    /**
     * Krótki adres łowiska wprost pod domeną (`/klasztorne`) i 404 portalu dla każdego innego
     * nieznanego adresu.
     *
     * ⚠️ To jest `Route::fallback()`, NIE trasa `/{slug}` — fallback jest zawsze ostatni, niezależnie
     * od kolejności rejestracji tras pakietów. Trasa `/{slug}` zarejestrowana przed Filamentem
     * przejęłaby `/admin` i zwracała 404, zamiast przepuścić żądanie do panelu (ADR-021).
     */
    public function fallback(Request $request): RedirectResponse|Response
    {
        $path = trim($request->path(), '/');
        $lower = strtolower($path);

        if (! str_contains($path, '/') && preg_match(PortalSlugs::PATTERN, $lower) === 1) {
            if ($path !== $lower) {
                return redirect()->to(url($lower), 301);
            }

            $record = $this->publishedFishery($lower);
            $locale = PortalLocale::resolve($request);
            $canonical = $record !== null ? PortalRoutes::fisheryUrl($record, $locale) : null;

            if ($canonical !== null) {
                return redirect()->to($canonical, 302);
            }
        }

        App::setLocale(PortalLocale::resolve($request));

        // ⚠️ Brakujący plik (adres z rozszerzeniem — obrazek, skrypt, `/storage/*`) albo żądanie nie od
        // przeglądarki dostaje LEKKIE 404, bez listy łowisk: lista to zapytania i warianty zdjęć na każde
        // trafienie bota czy zepsuty adres obrazka (038).
        if (str_contains((string) last(explode('/', $path)), '.') || ! $request->accepts('text/html')) {
            return response(__('Page not found'), 404)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return self::notFound();
    }

    public static function notFound(): Response
    {
        return response()->view('portal.not-found', [
            'cards' => PortalFisheries::listed()->map(fn (Fishery $fishery): array => PortalFisheries::card($fishery))->all(),
        ], 404);
    }

    private function publishedFishery(string $slug): ?Fishery
    {
        return PortalFisheries::published()->where('slug', $slug)->first();
    }
}
