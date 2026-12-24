# Weryfikacja firmy i uruchomienie sprzedaży

## W skrócie

Pieniądze za zakupy online trafiają wprost do firmy łowiska, więc firmę sprawdza operator płatności — **Tpay**. Dopóki
jej nie potwierdzi, łowisko można konfigurować, ale nie można go opublikować ani sprzedawać online.

- **Dodanie firmy** wymaga poprawnego NIP oraz nazwiska i telefonu w profilu osoby, która ją dodaje. System od razu
  zgłasza firmę do Tpay i wysyła łowisku mail z instrukcją. Awaria Tpay nie blokuje dodania firmy — zgłoszenie ponawia się samo.
- **Rejestrację łowisko kończy w Tpay.** Fisherya nie zbiera dokumentów.
- **Co godzinę** system sprawdza stan zgłoszonych firm. Po potwierdzeniu łowisko dostaje mail i samo publikuje łowisko.
- **Gdy weryfikacja się przeciąga**, po 3 i po 7 dniach wychodzi przypomnienie; po 7 dniach także do administracji Fisherya.
- **Gdy Tpay cofnie potwierdzenie**, wszystkie łowiska firmy znikają z portalu, a sprzedaż staje. Rezerwacje i pozwolenia
  zostają. Po odzyskaniu potwierdzenia właściciel publikuje łowiska ponownie.
- **NIP zgłoszonej firmy** zmienia tylko administrator; weryfikacja zaczyna się wtedy od nowa.
- **Gdy w Tpay jest już konto z tym NIP**, a nie da się potwierdzić, że należy do tej osoby, sprawę rozstrzyga administrator.

```mermaid
flowchart TD
    A[Dodanie firmy] --> B{Czy w Tpay jest konto z tym NIP?}
    B -- nie --> C[Zgłoszenie do Tpay]
    B -- tak, ten sam e-mail i wolne --> D
    B -- tak, inne --> X[Zgłoszenie nieudane: decyduje administrator]
    X -- przypięcie konta --> D
    C -- brak odpowiedzi lub odmowa --> R[Ponowienie co godzinę]
    R --> B
    C -- przyjęte --> D[W weryfikacji: mail z instrukcją]
    D -- 3 i 7 dni --> P[Przypomnienia]
    P --> D
    D -- odrzucona --> O[Odrzucona]
    O -- potwierdzona później --> V
    D -- potwierdzona --> V[Zweryfikowana: mail o gotowości]
    V --> L[Właściciel publikuje łowisko]
    V -- Tpay cofa --> W[Cofnięta: łowiska znikają z portalu]
    W -- potwierdzona ponownie --> V
    V -- admin zmienia NIP --> B
```

## Dla zespołu

| Krok | Kod | Źródło |
|---|---|---|
| Czy weryfikacja działa i czy firma spełnia warunek | `CompanyVerification` | 089-R16 |
| Zgłoszenie po dodaniu firmy | `CreateCompany`, `CreateFishery` → `CompanyPaymentAccounts::register()` → `submit()` | 089-R3, R7 |
| Rozpoznanie istniejącego konta | `CompanyPaymentAccounts::ownAccount()`, `attach()` | 089-R8, R17 |
| Pytania do Tpay, znaczenie statusu | `TpayAccounts`, `config/services.php` (`tpay`) | 089-R1 |
| Sprawdzanie, ponowienia, przypomnienia | `companies:check-payment-accounts` | 089-R3, R11 |
| Cofnięcie weryfikacji, zmiana NIP | `CompanyPaymentAccounts::refresh()`, `taxIdChanged()` | 089-R6, R9, R10 |
| Blokada publikacji i sprzedaży | `FisheryPublicationReadiness`, `PublishedFisheryKeepsVerifiedCompany`, `OnlineSale::availableIn()` | 089-R2, R4, R5 |
| Zakaz usunięcia firmy | `Company::isDeletable()` | 089-R15 |

Decyzja o zapisie: [ADR-041](../adr/ADR-041-konto-sprzedawcy-u-operatora-platnosci.md). Konwencje:
[`integracje.md`](../conventions/integracje.md) §5. Wdrożenie:
[`obraz-produkcyjny.md`](../operations/obraz-produkcyjny.md) §15.
