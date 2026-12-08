<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\ParallelTesting;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    /**
     * Deklaruje język klienta testowego (zadanie 009).
     *
     * `phpunit.xml` wymusza `APP_LOCALE=pl` (zadanie 006), ale od
     * filament-language-switch 5.x o locale ŻĄDANIA decyduje middleware
     * `SwitchLanguageLocale`, który czyta m.in. nagłówek `Accept-Language`.
     * Klient testowy Symfony wysyła domyślnie `en-us,en;q=0.5`, więc panele
     * renderowały się po angielsku wbrew wymuszeniu z `phpunit.xml` — a wtedy
     * `assertDontSee(__('Fish'))` pęka, bo „Fish" jest podciągiem „Fisheries"
     * (po polsku „Ryby" i „Łowiska" nie kolidują).
     *
     * ⚠️ To nie jest obejście testu: aplikacja ma honorować `Accept-Language`
     * i w przeglądarce robi to poprawnie. Brakowało wyłącznie tego, żeby sam
     * pakiet testów powiedział, w jakim języku rozmawia.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Accept-Language', 'pl');
    }

    /**
     * Trzecia z pięciu warstw izolacji pakietu testów (ADR-001).
     *
     * Sprawdza ROZWIĄZANE połączenie, nie same zmienne środowiskowe — dopiero
     * po zbudowaniu aplikacji widać, w którą bazę naprawdę pójdą zapytania.
     *
     * Niezgodność przerywa CAŁY pakiet przez exit(1): nieudana asercja
     * przerwałaby tylko jeden test i wpuściła następny na złą bazę, a
     * RefreshDatabase czyści tę bazę, do której akurat wskazuje połączenie.
     *
     * ⚠️ Kontrole są DWIE, obie na jednej funkcji (`TestDatabaseGuard::isAllowed()`, zadanie 026):
     * - tutaj — konfiguracja tuż po zbudowaniu aplikacji;
     * - w callbacku `ParallelTesting::setUpTestCase` — schemat FAKTYCZNIE używany przez
     *   połączenie. W przebiegu równoległym Laravel przełącza schemat na `lowiska_test_test_{N}`
     *   dopiero w swoim callbacku, czyli PO tej metodzie; tu widać jeszcze `lowiska_test`.
     *   Nasz callback jest rejestrowany po callbacku Laravela (ten powstaje przy starcie
     *   aplikacji), więc widzi już przełączony schemat, a Laravel wywołuje oba PRZED traitami —
     *   czyli przed jakimkolwiek `migrate:fresh`. Poza przebiegiem równoległym callbacki
     *   w ogóle się nie wykonują.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $environment = $app->environment();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($environment !== 'testing' || ! TestDatabaseGuard::isAllowed($database)) {
            self::stopSuite($environment, $connection, $database);
        }

        $app->make(ParallelTesting::class)->setUpTestCase(function () use ($app): void {
            $connection = $app['config']->get('database.default');
            $database = $app['db']->connection($connection)->selectOne('select database() as name')?->name;

            if (! TestDatabaseGuard::isAllowed($database)) {
                self::stopSuite($app->environment(), $connection, $database);
            }
        });

        return $app;
    }

    private static function stopSuite(string $environment, ?string $connection, ?string $database): never
    {
        fwrite(STDERR, PHP_EOL.implode(PHP_EOL, [
            '╔════════════════════════════════════════════════════════════════════╗',
            '║  PAKIET TESTÓW ZATRZYMANY — połączenie wskazuje niewłaściwą bazę.  ║',
            '╚════════════════════════════════════════════════════════════════════╝',
            '',
            "  Środowisko:  {$environment}  (wymagane: testing)",
            "  Połączenie:  {$connection}",
            "  Baza:        {$database}  (dozwolone: ".TestDatabaseGuard::TEST_DATABASE
                .' albo '.TestDatabaseGuard::TEST_DATABASE.'_test_{N})',
            '',
            '  Uruchomienie testów na tej bazie skasowałoby jej zawartość',
            '  (RefreshDatabase). Sprawdź, czy zmienne DB_* ze środowiska nie',
            '  przesłaniają deklaracji z phpunit.xml — patrz docs/operations/docker.md.',
            '',
        ]).PHP_EOL);

        exit(1);
    }

    private array $companyPermissions = [
        'view_any:company',
        'view:company',
        'create:company',
        'update:company',
        'delete:company',
    ];

    private array $fisheryPermissions = [
        'view_any:fishery',
        'view:fishery',
        'create:fishery',
        'update:fishery',
        'delete:fishery',
    ];

    private array $conveniencePermissions = [
        'view_any:convenience',
        'view:convenience',
        'create:convenience',
        'update:convenience',
        'delete:convenience',
    ];

    /**
     * ⚠️ Nowy zasób Filamenta MUSI dopisać tu swoje uprawnienia. Ta lista jest ręczna
     * (`docs/conventions/autoryzacja.md` §2) i nic jej nie generuje — bez wpisu super
     * admin dostaje 403 na stronie, która w przeglądarce działa, a objaw wygląda na
     * błąd uprawnień produkcyjnych, nie na brak w teście.
     */
    private array $positionAttributePermissions = [
        'view_any:position_attribute',
        'view:position_attribute',
        'create:position_attribute',
        'update:position_attribute',
        'delete:position_attribute',
    ];

    private array $availabilityBlockPermissions = [
        'view_any:availability_block',
        'view:availability_block',
        'create:availability_block',
        'update:availability_block',
        'delete:availability_block',
    ];

    private array $reservationPermissions = [
        'view_any:reservation',
        'view:reservation',
        'create:reservation',
        'update:reservation',
    ];

    private array $permitPurchasePermissions = [
        'view_any:permit_purchase',
        'view:permit_purchase',
        'create:permit_purchase',
        'update:permit_purchase',
    ];

    private array $positionGroupPermissions = [
        'view_any:position_group',
        'view:position_group',
        'create:position_group',
        'update:position_group',
        'delete:position_group',
    ];

    private array $countryPermissions = [
        'view_any:country',
        'view:country',
        'create:country',
        'update:country',
        'delete:country',
    ];

    /**
     * Zadanie 011: brakowało w tej klasie od zawsze — `CurrencyResource` istniało,
     * ale nikt nigdy nie dopisał jego uprawnień tutaj, więc `createSuperAdmin()`
     * nie dawał dostępu do tworzenia walut. Ujawniło się dopiero przy pisaniu
     * testu na redirect dla tego zasobu (403 zamiast oczekiwanego przekierowania).
     */
    private array $currencyPermissions = [
        'view_any:currency',
        'view:currency',
        'create:currency',
        'update:currency',
        'delete:currency',
    ];

    private array $fishPermissions = [
        'view_any:fish',
        'view:fish',
        'create:fish',
        'update:fish',
        'delete:fish',
    ];

    private array $fisheryTypePermissions = [
        'view_any:fishery_type',
        'view:fishery_type',
        'create:fishery_type',
        'update:fishery_type',
        'delete:fishery_type',
    ];

    private array $fishingMethodPermissions = [
        'view_any:fishing_method',
        'view:fishing_method',
        'create:fishing_method',
        'update:fishing_method',
        'delete:fishing_method',
    ];

    private array $statePermissions = [
        'view_any:state',
        'view:state',
        'create:state',
        'update:state',
        'delete:state',
    ];

    private array $documentTemplatePermissions = [
        'view_any:document_template',
        'view:document_template',
        'create:document_template',
        'update:document_template',
        'delete:document_template',
        'delete_any:document_template',
    ];

    private array $platformDocumentPermissions = [
        'view_any:platform_document',
        'view:platform_document',
        'create:platform_document',
        'update:platform_document',
        'delete:platform_document',
    ];

    private array $orderPermissions = [
        'view_any:order',
        'view:order',
    ];

    private array $userPermissions = [
        'view_any:user',
        'view:user',
        'create:user',
        'update:user',
        'delete:user',
    ];

    protected function createSuperAdmin(array $attributes = []): User
    {
        $superAdminRole = Role::firstOrCreate(['name' => config('filament-shield.super_admin.name')]);
        $requiredPermissions = array_merge(
            $this->companyPermissions,
            $this->fisheryPermissions,
            $this->conveniencePermissions,
            $this->positionAttributePermissions,
            $this->positionGroupPermissions,
            $this->availabilityBlockPermissions,
            $this->reservationPermissions,
            $this->permitPurchasePermissions,
            $this->countryPermissions,
            $this->currencyPermissions,
            $this->fishPermissions,
            $this->fisheryTypePermissions,
            $this->fishingMethodPermissions,
            $this->statePermissions,
            $this->userPermissions,
            $this->documentTemplatePermissions,
            $this->platformDocumentPermissions,
            $this->orderPermissions,
        );

        foreach ($requiredPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $allPermissions = Permission::all();
        $superAdminRole->syncPermissions($allPermissions);
        $defaultAttributes = ['is_admin' => 1];
        $admin = User::factory()->create(
            array_merge($defaultAttributes, $attributes),
        );
        $admin->assignRole($superAdminRole);

        return $admin;
    }
}
