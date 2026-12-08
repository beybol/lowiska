import PhotoSwipeLightbox from 'photoswipe/lightbox';
import 'photoswipe/style.css';

/*
 * Skrypt portalu wędkarza — wyłącznie w układzie portalu (zadanie 032).
 *
 * Zakładki strony łowiska: obie treści są w jednym dokumencie HTML (indeksowane, 027 pkt 9.4).
 * Bez skryptu stoją jedna pod drugą; skrypt chowa nieaktywną i otwiera tę z kotwicy adresu
 * (`#szczegoly` / `#details` — kotwica zależy od języka strony), także na `hashchange`.
 *
 * Kontrakt znaczników:
 *   [data-tabs]                     — kontener zakładek
 *   [data-tab-link="<kotwica>"]     — link zakładki, `href="#<kotwica>"`
 *   [data-tab-panel="<kotwica>"]    — treść zakładki, `id="<kotwica>"`
 *   [data-tab-open="<kotwica>"]     — przycisk w treści: przełącza zakładkę bez przewijania
 * Pierwszy panel jest domyślny.
 */
function initTabs(root) {
    const links = Array.from(root.querySelectorAll('[data-tab-link]'));
    const panels = Array.from(root.querySelectorAll('[data-tab-panel]'));

    if (panels.length === 0) {
        return;
    }

    const show = (name) => {
        const target = panels.find((panel) => panel.dataset.tabPanel === name) ?? panels[0];

        panels.forEach((panel) => {
            panel.hidden = panel !== target;
        });

        links.forEach((link) => {
            const active = link.dataset.tabLink === target.dataset.tabPanel;
            link.setAttribute('aria-selected', active ? 'true' : 'false');
            link.classList.toggle('is-active', active);
        });
    };

    const fromHash = () => decodeURIComponent(window.location.hash.replace(/^#/, ''));

    root.classList.add('tabs-ready');
    show(fromHash());

    links.forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const name = link.dataset.tabLink;
            // Pierwsza zakładka nie zostawia kotwicy — adres łowiska zostaje kanoniczny.
            const hash = name === panels[0].dataset.tabPanel ? ' ' : `#${name}`;
            history.replaceState(null, '', hash === ' ' ? window.location.pathname + window.location.search : hash);
            show(name);
        });
    });

    // Przyciski wewnątrz treści (np. „Szczegóły →" pod opisem) przełączają zakładkę BEZ przewijania
    // i bez kotwicy w adresie — kotwica powodowała skok strony. Bez skryptu są ukryte (`hidden`),
    // bo obie treści i tak stoją jedna pod drugą.
    root.querySelectorAll('[data-tab-open]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => show(button.dataset.tabOpen));
    });

    window.addEventListener('hashchange', () => show(fromHash()));
}

document.querySelectorAll('[data-tabs]').forEach(initTabs);

/*
 * Przełącznik języka a komponenty Livewire portalu (zadanie 080, ADR-038).
 *
 * Kalendarz strony łowiska i konfigurator rezerwacji trzymają stan w adresie, ale układ strony renderuje się tylko
 * raz — przełącznik PL · EN w nagłówku i stopce niósłby stan sprzed kliknięć. Komponent po każdej zmianie wysyła
 * zdarzenie `portal-language-urls` z adresami bieżącego stanu w każdym języku; tutaj trafiają one do linków.
 * Interakcję komponentów obsługuje wyłącznie Livewire — ten plik nie zna ani kalendarza, ani konfiguratora.
 *
 * Kontrakt znaczników:
 *   a[data-language-link="<język>"]  — link przełącznika języka
 */
window.addEventListener('portal-language-urls', (event) => {
    const urls = event.detail?.urls ?? {};

    document.querySelectorAll('a[data-language-link]').forEach((link) => {
        const url = urls[link.dataset.languageLink];

        if (typeof url === 'string') {
            link.href = url;
        }
    });
});

/*
 * Podgląd pełnoekranowy zdjęć i mapy łowiska (zadanie 036, R2) — PhotoSwipe, wyłącznie w układzie portalu.
 *
 * Kontrakt znaczników:
 *   [data-gallery]                                   — kontener jednej galerii (nagłówek, sekcja na telefonie, mapa)
 *   a[href][data-pswp-width][data-pswp-height]       — zdjęcie: odsyłacz do największego wariantu z wymiarami
 * Odsyłacze ukryte (`hidden`) też należą do galerii — dzięki nim licznik mówi „3 / 12".
 * Strzałki, klawiatura, gesty, licznik, Esc i powrót fokusu daje PhotoSwipe. Moduł podgląd ładuje się
 * dopiero przy pierwszym otwarciu, więc strona bez kliknięcia nie płaci za jego kod.
 * Bez skryptu odsyłacz otwiera sam wariant — zdjęcie nadal da się obejrzeć.
 */

document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const lightbox = new PhotoSwipeLightbox({
        gallery,
        children: 'a[data-pswp-width]',
        pswpModule: () => import('photoswipe'),
        showHideAnimationType: 'fade',
    });

    lightbox.init();
});
