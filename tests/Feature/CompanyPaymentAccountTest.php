<?php

namespace Tests\Feature;

use App\Enums\CompanyAccountProblem;
use App\Enums\CompanyAccountStatus;
use App\Enums\PublicationIssue;
use App\Filament\Concerns\WritesInTransaction;
use App\Filament\Resources\CompanyResource\Pages\CreateCompany;
use App\Filament\Resources\CompanyResource\Pages\EditCompany;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\FisheryResource\Pages\CreateFishery;
use App\Filament\Resources\FisheryResource\Pages\EditFishery;
use App\Filament\Resources\FisheryResource\Pages\ManageFishery;
use App\Mail\CompanyAccountAdminMail;
use App\Mail\CompanyAccountReadyMail;
use App\Mail\CompanyAccountReminderMail;
use App\Mail\CompanyAccountSubmittedMail;
use App\Mail\CompanyAccountWithdrawnMail;
use App\Models\Company;
use App\Models\CompanyPaymentAccount;
use App\Models\Fishery;
use App\Models\State;
use App\Models\User;
use App\Services\CompanyTaxIdNormalizer;
use App\Services\Orders\OnlineSale;
use App\Services\OrganizationProvisioner;
use App\Services\Payments\Accounts\CompanyAccountReminders;
use App\Services\Payments\Accounts\CompanyPaymentAccounts;
use App\Services\Payments\Accounts\CompanyVerification;
use App\Services\Payments\Accounts\MerchantApiException;
use App\Services\PortalFisheries;
use App\Services\SharedFormComponents;
use Database\Factories\CompanyFactory;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\TpayAccountsFake;

/**
 * Weryfikacja firmy oparta o konto w Tpay (zadanie 089, ADR-041). Odpowiedzi Tpay podstawia `TpayAccountsFake`.
 *
 * ⚠️ Panel ustawiany jawnie — `Livewire::test()` bez tego testuje panel domyślny (`panel-wlasciciela.md` §5).
 */
beforeEach(function () {
    Mail::fake();
    config(['app.admin_email' => 'administracja@example.com']);
});

function tpayOwner(array $attributes = []): User
{
    $owner = User::factory()->create(['name' => 'Jan', 'surname' => 'Kowalski', 'phone' => '+48 600 100 200', ...$attributes]);
    OrganizationProvisioner::forOwner($owner);

    return $owner;
}

function tpayPanel(User $user, string $panel = 'owner'): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel($panel);
}

/** @return array<string, mixed> */
function tpayCompanyData(array $data = []): array
{
    return [
        'name' => 'Pod Lasem',
        'tin' => '526-104-08-28',
        'street' => 'Polna',
        'house_number' => '5',
        'postal_code' => '11-111',
        'city' => 'Kraków',
        'state_id' => State::factory()->create()->id,
        ...$data,
    ];
}

/** Firma zgłoszona do Tpay, w weryfikacji. */
function submittedCompany(User $owner): Company
{
    $company = Company::factory()->forUser($owner)->create();
    app(CompanyPaymentAccounts::class)->register($company, $owner);

    return $company->fresh();
}

function checkAccounts(): void
{
    test()->artisan('companies:check-payment-accounts')->assertSuccessful();
}

function accountStatusOf(Company $company): ?CompanyAccountStatus
{
    return $company->paymentAccount()->first()?->status;
}

function verifiedCompanyWithFishery(TpayAccountsFake $tpay, User $owner): array
{
    $company = submittedCompany($owner);
    $tpay->setStatus(1);
    checkAccounts();

    return [$company->fresh(), Fishery::factory()->create(['company_id' => $company->id, 'published_at' => now()])];
}

test('adding a company in the form sends it to Tpay and mails the instructions', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    tpayPanel($owner);

    Livewire::test(CreateCompany::class)
        ->assertSee(__('Payments are handled by our partner, Tpay.'))
        ->fillForm(tpayCompanyData())->call('create')->assertHasNoFormErrors();

    $company = Company::sole();
    expect($company->tin)->toBe('5261040828')
        ->and(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification)
        ->and($company->paymentAccount->provider_reference)->toBe('ACC-1')
        ->and($tpay->applications)->toHaveCount(1)
        ->and($tpay->applications[0])->toMatchArray(['offerCode' => 'OFFER', 'email' => $owner->email, 'taxId' => '5261040828', 'merchantApiConsent' => false])
        ->and($tpay->applications[0]['contactPerson'][0])->toBe(['name' => 'Jan', 'surname' => 'Kowalski', 'phone' => '+48 600 100 200', 'email' => $owner->email]);
    Mail::assertSent(CompanyAccountSubmittedMail::class, fn ($mail) => $mail->hasTo($owner->email));
    Mail::assertSentCount(1);
});

test('the fishery wizard sends the new company to Tpay', function () {
    $tpay = TpayAccountsFake::start();
    tpayPanel(tpayOwner());

    Livewire::test(CreateFishery::class)
        ->assertSee(__('Payments are handled by our partner, Tpay.'))
        ->fillForm(['company_mode' => 'new', 'company' => tpayCompanyData(), 'name' => 'Leśne', 'state_id' => State::factory()->create()->id, 'town' => 'Kraków', 'area' => 5])
        ->call('create')->assertHasNoFormErrors();

    expect($tpay->applications)->toHaveCount(1)
        ->and(accountStatusOf(Fishery::sole()->company))->toBe(CompanyAccountStatus::InVerification);
});

test('the notice before saving is translated', function () {
    $key = 'After you add the company, we will send its details and the details of the contact person to Tpay. To start selling, you will have to finish the registration there and confirm the company. You can set up the fishery right away, and publish it once the company is confirmed.';

    expect(trans($key, [], 'pl'))->toContain('dane osoby')->and(trans($key, [], 'en'))->toBe($key);
});

test('an incomplete profile can not add a company', function (string $page, array $form, string $field) {
    $tpay = TpayAccountsFake::start();
    tpayPanel(tpayOwner(['phone' => null]));

    Livewire::test($page)
        ->assertSee(__('Complete your profile first'))
        ->fillForm($form === [] ? tpayCompanyData() : [...$form, 'company' => tpayCompanyData()])
        ->call('create')->assertHasFormErrors([$field]);

    expect(Company::count())->toBe(0)->and($tpay->applications)->toBe([]);
})->with([
    'form' => [CreateCompany::class, [], 'tin'],
    'wizard' => [CreateFishery::class, ['company_mode' => 'new', 'name' => 'Leśne', 'town' => 'Kraków'], 'company.tin'],
]);

test('a company added by the admin is sent with the owner account, not the admin', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $incomplete = tpayOwner(['surname' => '']);
    tpayPanel(test()->createSuperAdmin(), 'admin');

    Livewire::test(CreateCompany::class)->fillForm(tpayCompanyData(['owner_id' => $incomplete->id]))
        ->call('create')->assertHasFormErrors(['owner_id']);
    Livewire::test(CreateCompany::class)->fillForm(tpayCompanyData(['owner_id' => $owner->id]))
        ->call('create')->assertHasNoFormErrors();

    expect(array_column($tpay->applications, 'email'))->toBe([$owner->email])
        ->and(Company::sole()->paymentAccount->email)->toBe($owner->email);
});

test('the TIN is required, checked and unique after normalization, also without Tpay', function (?string $tin) {
    $owner = tpayOwner();
    Company::factory()->forUser($owner)->create(['tin' => '7740001454']);
    tpayPanel($owner);

    Livewire::test(CreateCompany::class)->fillForm(tpayCompanyData(['tin' => $tin]))
        ->call('create')->assertHasFormErrors(['tin']);
})->with(['missing' => null, 'checksum' => '5261040827', 'zeros' => '0000000000', 'letters' => 'AB5261040828', 'taken' => '774-000-14-54']);

test('an unavailable Tpay does not block the company and the retry does not create a second account', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->onCreate = 'timeout';
    $owner = tpayOwner();
    tpayPanel($owner);

    Livewire::test(CreateCompany::class)->fillForm(tpayCompanyData())->call('create')->assertHasNoFormErrors();

    $company = Company::sole();
    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::SubmissionFailed)
        // Wynik nieznany — konto mogło powstać, więc NIP jest już zablokowany.
        ->and($company->hasSubmittedAccount())->toBeTrue();
    Mail::assertNothingSent();

    $tpay->onCreate = null;
    checkAccounts();

    expect($tpay->accounts)->toHaveCount(1)
        ->and($tpay->applications)->toHaveCount(1)
        ->and(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification);
    Mail::assertSent(CompanyAccountSubmittedMail::class, 1);
});

test('a refused application is retried and leaves the TIN editable', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->onCreate = 'refuse';
    $company = submittedCompany(tpayOwner());

    expect($company->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::OperatorRefused)
        ->and($company->hasSubmittedAccount())->toBeFalse();

    $tpay->onCreate = null;
    checkAccounts();

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification);
});

test('an unknown list shape never leads to a new account', function () {
    $tpay = TpayAccountsFake::start();
    // Pierwsze konto bez identyfikatora = odpowiedź, której nie rozumiemy.
    $tpay->accounts['x'] = ['taxId' => '7740001454'];

    $company = submittedCompany(tpayOwner());

    expect($tpay->applications)->toBe([])
        ->and($company->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::OperatorUnavailable);
});

test('a Tpay account with the same TIN but another e-mail or company is not attached automatically', function (bool $attachedElsewhere) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $tpay->account($company->tin, $attachedElsewhere ? $owner->email : 'prawdziwy@example.com', 1, 'REAL');

    if ($attachedElsewhere) {
        $other = submittedCompany(tpayOwner());
        $other->paymentAccount->update(['provider_reference' => 'REAL']);
    }

    $before = count($tpay->applications);
    app(CompanyPaymentAccounts::class)->register($company, $owner);
    checkAccounts();

    expect($company->fresh()->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::AccountExists)
        ->and($company->fresh()->hasVerifiedAccount())->toBeFalse()
        ->and($tpay->applications)->toHaveCount($before);
})->with(['another e-mail' => false, 'another company' => true]);

test('the hourly check verifies the company once and mails once', function () {
    $tpay = TpayAccountsFake::start();
    $company = submittedCompany(tpayOwner());

    checkAccounts();
    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification);

    $tpay->setStatus(1);
    checkAccounts();
    checkAccounts();

    expect($company->fresh()->hasVerifiedAccount())->toBeTrue()
        ->and($company->paymentAccount()->first()->verified_at)->not->toBeNull();
    Mail::assertSent(CompanyAccountReadyMail::class, 1);
});

test('an unknown status neither verifies the company nor withdraws its fisheries', function (mixed $unknown) {
    $tpay = TpayAccountsFake::start();
    $waiting = submittedCompany(tpayOwner());
    $tpay->setStatus($unknown);
    checkAccounts();
    expect(accountStatusOf($waiting))->toBe(CompanyAccountStatus::InVerification);

    [$company, $fishery] = verifiedCompanyWithFishery($tpay, tpayOwner());
    $tpay->setStatus($unknown);
    checkAccounts();

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Verified)
        ->and($fishery->fresh()->isPublished())->toBeTrue();
})->with([7, null, 'verified', true]);

test('with the shipped configuration only the initial status is known', function () {
    $shipped = require config_path('services.php');

    expect($shipped['tpay']['account_statuses'])->toBe([0 => 'in_verification']);
});

test('reminders go out after 3 and 7 days, each once, and none after the confirmation', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    submittedCompany($owner);

    $this->travel(2)->days();
    checkAccounts();
    Mail::assertNotSent(CompanyAccountReminderMail::class);

    $this->travel(1)->days();
    checkAccounts();
    checkAccounts();
    Mail::assertSent(CompanyAccountReminderMail::class, 1);
    Mail::assertNotSent(CompanyAccountAdminMail::class);

    $this->travel(4)->days();
    checkAccounts();
    checkAccounts();
    Mail::assertSent(CompanyAccountReminderMail::class, 2);
    Mail::assertSent(CompanyAccountAdminMail::class, 1);
    Mail::assertSent(CompanyAccountAdminMail::class, fn ($mail) => $mail->hasTo('administracja@example.com') && ! $mail->withdrawn);

    submittedCompany(tpayOwner());
    $tpay->setStatus(1);
    $this->travel(8)->days();
    checkAccounts();
    Mail::assertSent(CompanyAccountReminderMail::class, 2);
});

test('a fishery of an unconfirmed company can be edited but not published', function () {
    TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = submittedCompany($owner);
    $fishery = Fishery::factory()->create(['company_id' => $company->id, 'published_at' => null, 'latitude' => 52.1, 'longitude' => 17.1]);
    tpayPanel($owner);

    Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
        ->fillForm(['name' => 'Nowa nazwa'])->call('save')->assertHasNoFormErrors();
    Livewire::test(ManageFishery::class, ['record' => $fishery->getKey()])
        ->mountAction('publish')
        ->assertMountedActionModalSee(PublicationIssue::CompanyNotVerified->label())
        ->callMountedAction();

    expect($fishery->fresh())->name->toBe('Nowa nazwa')->published_at->toBeNull();
});

test('a published fishery can not be moved to an unconfirmed company', function (string $panel) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, $owner);
    $other = Company::factory()->forUser($owner)->create();
    tpayPanel($panel === 'admin' ? test()->createSuperAdmin() : $owner, $panel);

    foreach ([$other->id, null] as $target) {
        Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])
            ->fillForm(['company_id' => $target])->call('save')->assertHasFormErrors(['company_id']);
    }

    expect($fishery->fresh()->company_id)->toBe($company->id);
})->with(['owner', 'admin']);

test('a withdrawn confirmation stops the sale, hides every fishery and mails both sides once', function (int $status) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, $owner);
    $second = Fishery::factory()->create(['company_id' => $company->id, 'published_at' => now()]);
    $trashed = Fishery::factory()->create(['company_id' => $company->id, 'published_at' => now()]);
    $trashed->delete();
    expect(OnlineSale::availableIn($fishery->fresh()))->toBeTrue();

    $tpay->setStatus($status);
    checkAccounts();
    checkAccounts();

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Withdrawn)
        ->and(Fishery::withTrashed()->whereNotNull('published_at')->count())->toBe(0)
        ->and(OnlineSale::availableIn($second->fresh()))->toBeFalse()
        ->and(Activity::query()->where('subject_type', $fishery->getMorphClass())->where('subject_id', $fishery->id)->where('event', 'updated')->exists())->toBeTrue();
    Mail::assertSent(CompanyAccountWithdrawnMail::class, 1);
    Mail::assertSent(CompanyAccountWithdrawnMail::class, fn ($mail) => $mail->hasTo($owner->email));
    Mail::assertSent(CompanyAccountAdminMail::class, 1);

    // Odzyskana weryfikacja nie publikuje łowiska.
    $tpay->setStatus(1);
    checkAccounts();
    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Verified)->and($fishery->fresh()->isPublished())->toBeFalse();
    Mail::assertSent(CompanyAccountReadyMail::class, 2);
})->with(['rejected' => 2, 'back in verification' => 0]);

test('a connection failure withdraws nothing', function () {
    $tpay = TpayAccountsFake::start();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, tpayOwner());
    $tpay->everything = 'down';
    checkAccounts();

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Verified)
        ->and($fishery->fresh()->isPublished())->toBeTrue();
});

test('an unreadable state of a confirmed company withdraws nothing', function () {
    $tpay = TpayAccountsFake::start();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, tpayOwner());
    // Token działa, zawodzi dopiero pytanie o to konto.
    $tpay->broken = [$company->paymentAccount()->first()->provider_reference];
    Exceptions::fake();
    checkAccounts();

    Exceptions::assertReported(MerchantApiException::class);
    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Verified)
        ->and($fishery->fresh()->isPublished())->toBeTrue();
    Mail::assertNotSent(CompanyAccountWithdrawnMail::class);
});

test('a company being sent by somebody else is not asked about and the administrator is told so', function () {
    $tpay = TpayAccountsFake::start();
    $company = Company::factory()->forUser(tpayOwner())->create();
    $lock = Cache::lock("company-payment-account:{$company->id}", 60);
    $lock->get();
    expect(app(CompanyPaymentAccounts::class)->submit($company))->toBeNull();

    tpayPanel(test()->createSuperAdmin(), 'admin');
    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->callAction('submit_payment_account')
        ->assertNotified(__('This company is being sent to Tpay right now. Try again in a moment.'));
    expect($tpay->applications)->toBe([]);

    // Zwolniona blokada nie zostaje zajęta po zgłoszeniu.
    $lock->release();
    expect(app(CompanyPaymentAccounts::class)->submit($company))->toBeFalse()
        ->and($tpay->applications)->toHaveCount(1)
        ->and(Cache::lock("company-payment-account:{$company->id}", 60)->get())->toBeTrue();
});

test('fetching the CSO data recognises an entered company also by a TIN with dashes', function () {
    $owner = tpayOwner();
    Company::factory()->forUser($owner)->create(['tin' => '5261040828']);
    tpayPanel($owner);

    Livewire::test(CreateCompany::class)
        ->fillForm(['tin' => '526-104-08-28'])
        ->callAction(TestAction::make('fetch_cso_data')->schemaComponent())
        ->assertSet('data.error', __('You have already entered the company.'));
});

test('online sale requires a confirmed company regardless of publication and asks the database once', function () {
    TpayAccountsFake::start();
    $fishery = Fishery::factory()->create(['company_id' => submittedCompany(tpayOwner())->id, 'published_at' => now()]);
    expect(OnlineSale::availableIn($fishery))->toBeFalse();

    $loaded = PortalFisheries::published()->sole();
    DB::enableQueryLog();
    OnlineSale::availableIn($loaded);
    expect(DB::getQueryLog())->toBe([]);
});

test('the owner can not change the TIN of a submitted company, also with a forged state', function () {
    TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = submittedCompany($owner);
    tpayPanel($owner);

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->assertFormFieldDisabled('tin')
        ->set('data.tin', CompanyFactory::taxId())
        ->set('data.name', 'Inna nazwa')
        ->call('save')->assertHasNoFormErrors();

    expect($company->fresh())->tin->toBe($company->tin)->name->toBe('Inna nazwa');
});

test('data of another company from the CSO are not applied to a submitted company', function () {
    TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = submittedCompany($owner);
    tpayPanel($owner);
    $state = [];
    $set = \Mockery::mock(Set::class);
    $set->shouldReceive('__invoke')->andReturnUsing(function (string $key, mixed $value) use (&$state) {
        $state[$key] = $value;

        return $value;
    });
    $apply = new \ReflectionMethod(SharedFormComponents::class, 'applyCsoAddress');

    $apply->invoke(null, $set, ['tin' => '7740001454', 'name' => 'Obca'], $company);
    expect(array_keys($state))->toBe(['error']);

    $apply->invoke(null, $set, ['tin' => $company->tin, 'name' => 'Własna'], $company);
    expect($state['name'])->toBe('Własna');
});

test('a TIN changed by the admin starts the verification over and withdraws the fisheries', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, $owner);
    $original = $company->tin;
    $changed = CompanyFactory::taxId();
    tpayPanel(test()->createSuperAdmin(), 'admin');
    $save = fn (string $tin) => Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['tin' => $tin])->call('save')->assertHasNoFormErrors();

    $save($changed);

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification)
        ->and($company->paymentAccounts()->count())->toBe(2)
        ->and(array_column($tpay->applications, 'taxId'))->toBe([$original, $changed])
        ->and($tpay->applications[1]['email'])->toBe($owner->email)
        ->and($fishery->fresh()->isPublished())->toBeFalse();
    Mail::assertSent(CompanyAccountWithdrawnMail::class, fn ($mail) => $mail->taxIdChanged);

    // Powrót do poprzedniego numeru przywraca tamto konto, nie zakłada trzeciego.
    $save($original);

    expect($tpay->applications)->toHaveCount(2)
        ->and($company->paymentAccount()->first()->provider_reference)->toBe('ACC-1')
        ->and($company->fresh()->hasVerifiedAccount())->toBeTrue();
});

test('the admin attaches only an account from our list with the same TIN and reads its state from Tpay', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $tpay->account('7740001454', $owner->email, 1, 'OTHER-TIN');
    $tpay->account($company->tin, 'inny@example.com', 1, 'OURS');
    tpayPanel(test()->createSuperAdmin(), 'admin');
    $attach = fn (string $reference) => Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->callAction('attach_payment_account', ['reference' => $reference]);

    $attach('NOT-LISTED');
    $attach('OTHER-TIN');
    expect($company->paymentAccounts()->count())->toBe(0);

    $attach('OURS');
    expect($company->fresh()->hasVerifiedAccount())->toBeTrue();
});

test('the account actions belong to the admin and nobody sets the verification by hand', function () {
    TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = submittedCompany($owner);
    tpayPanel($owner);

    $page = Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->assertSee(CompanyAccountStatus::InVerification->label());
    foreach (['check_payment_account', 'submit_payment_account', 'attach_payment_account'] as $action) {
        $page->assertActionHidden($action);
    }

    foreach (['owner' => $owner, 'admin' => test()->createSuperAdmin()] as $panel => $user) {
        tpayPanel($user, $panel);
        Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
            ->set('data.is_verified', true)
            ->set('data.payment_account_status', 'verified')
            ->set('data.paymentAccount.status', 'verified')
            ->call('save');
        expect(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification);
    }

    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->assertActionVisible('check_payment_account')
        ->assertActionHidden('submit_payment_account')
        ->callAction('check_payment_account');
    expect($company->paymentAccount()->first()->last_checked_at)->not->toBeNull()
        ->and(Schema::hasColumn('companies', 'is_verified'))->toBeFalse();
});

test('a submitted company or one with a published fishery can not be deleted', function () {
    TpayAccountsFake::start();
    $owner = tpayOwner();
    $submitted = submittedCompany($owner);
    $published = Company::factory()->forUser($owner)->create();
    $fishery = Fishery::factory()->create(['company_id' => $published->id, 'published_at' => now()]);
    $free = Company::factory()->forUser($owner)->create();
    $admin = test()->createSuperAdmin();
    $owner->givePermissionTo(['delete_any:company']);

    foreach (['owner' => $owner, 'admin' => $admin] as $panel => $user) {
        tpayPanel($user, $panel);
        foreach ([$submitted, $published] as $company) {
            Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])->callAction(DeleteAction::class);
        }
    }

    Livewire::test(ListCompanies::class)
        ->selectTableRecords([$submitted->id, $published->id, $free->id])
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

    expect(Company::query()->pluck('id')->all())->toEqualCanonicalizing([$submitted->id, $published->id])
        ->and($fishery->fresh()->company_id)->toBe($published->id);
});

test('the command sends companies added before the verification and keeps their fisheries published', function () {
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $withoutTin = Company::factory()->forUser($owner)->create(['tin' => null]);
    $incomplete = Company::factory()->forUser(tpayOwner(['phone' => null]))->create();
    $fishery = Fishery::factory()->create(['company_id' => $company->id, 'published_at' => now()]);

    $tpay = TpayAccountsFake::start();
    checkAccounts();

    expect($tpay->applications)->toHaveCount(1)
        ->and($tpay->applications[0]['email'])->toBe($owner->email)
        ->and($fishery->fresh()->isPublished())->toBeTrue()
        ->and(OnlineSale::availableIn($fishery->fresh()))->toBeFalse()
        ->and(CompanyVerification::problem($withoutTin, $owner))->toBe(CompanyAccountProblem::TaxIdInvalid);

    tpayPanel(test()->createSuperAdmin(), 'admin');
    Livewire::test(EditCompany::class, ['record' => $incomplete->getRouteKey()])
        ->assertSee(CompanyAccountProblem::ContactIncomplete->label());
});

test('the condition follows the access to the accounts API, not the payment mode', function () {
    $company = Company::factory()->create();

    // Bez dostępu: demo przepuszcza jak dotąd i niczego nie wysyła.
    expect(CompanyVerification::active())->toBeFalse()
        ->and(CompanyVerification::allows($company))->toBeTrue()
        ->and(CompanyVerification::allows(null))->toBeTrue();

    // Płatności wyłączone (produkcja bez umowy): publikacja zablokowana.
    $this->app['env'] = 'production';
    expect(CompanyVerification::active())->toBeFalse()->and(CompanyVerification::allows($company))->toBeFalse();
    $this->app['env'] = 'testing';

    TpayAccountsFake::start();
    expect(CompanyVerification::active())->toBeTrue()->and(CompanyVerification::allows($company))->toBeFalse();

    // Niekompletne dane dostępu to brak dostępu.
    config(['services.tpay.offer_code' => null]);
    expect(CompanyVerification::active())->toBeFalse();
});

test('no raw account answer reaches the database, the logs or an exception', function () {
    $log = storage_path('logs/tpay-test.log');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $log]);
    app('log')->forgetChannel('single');

    try {
        $tpay = TpayAccountsFake::start();
        verifiedCompanyWithFishery($tpay, tpayOwner());
        $tpay->setStatus(9);
        checkAccounts();
        $tpay->onCreate = 'refuse';
        submittedCompany(tpayOwner());

        $stored = json_encode([DB::table('company_payment_accounts')->get(), DB::table('activity_log')->get()]);
        $logged = (string) file_get_contents($log);

        expect($logged)->toContain('Tpay accounts API')
            ->and($stored.$logged)->not->toContain('44051401359')->not->toContain('activate/secret')->not->toContain('top-secret');
    } finally {
        app('log')->forgetChannel('single');
        @unlink($log);
    }
});

test('hourly checks leave no entries in the activity log', function () {
    TpayAccountsFake::start();
    submittedCompany(tpayOwner());
    $before = Activity::count();
    checkAccounts();

    expect(Activity::count())->toBe($before);
});

test('existing TINs are stored as digits unless they would repeat another company', function () {
    $dashed = Company::factory()->create(['tin' => '526-104-08-28']);
    $taken = Company::factory()->create(['tin' => '7740001454']);
    $repeated = Company::factory()->create(['tin' => '774-000-14-54']);

    CompanyTaxIdNormalizer::run();

    expect($dashed->fresh()->tin)->toBe('5261040828')
        ->and($taken->fresh()->tin)->toBe('7740001454')
        ->and($repeated->fresh()->tin)->toBe('774-000-14-54');
});

test('a TIN corrected after a conflict in Tpay is sent right away', function (string $panel) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $tpay->account($company->tin, 'obcy@example.com');
    app(CompanyPaymentAccounts::class)->register($company, $owner);
    expect($company->fresh()->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::AccountExists);

    $corrected = CompanyFactory::taxId();
    tpayPanel($panel === 'admin' ? test()->createSuperAdmin() : $owner, $panel);
    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm(['tin' => $corrected])->call('save')->assertHasNoFormErrors();

    expect(array_column($tpay->applications, 'taxId'))->toBe([$corrected])
        ->and($company->paymentAccounts()->count())->toBe(1)
        ->and($company->paymentAccount()->first())->status->toBe(CompanyAccountStatus::InVerification)->failure_reason->toBeNull();
})->with(['owner', 'admin']);

test('correcting a rejected TIN keeps the fisheries of a company added before the verification', function () {
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $fishery = Fishery::factory()->create(['company_id' => $company->id, 'published_at' => now()]);
    $tpay = TpayAccountsFake::start();
    $tpay->account($company->tin, 'obcy@example.com');
    checkAccounts();

    $company->update(['tin' => CompanyFactory::taxId()]);

    expect(accountStatusOf($company))->toBe(CompanyAccountStatus::InVerification)
        ->and($fishery->fresh()->isPublished())->toBeTrue();
});

test('going back from a conflicting TIN restores the confirmed account', function () {
    $tpay = TpayAccountsFake::start();
    [$company] = verifiedCompanyWithFishery($tpay, tpayOwner());
    $original = $company->tin;
    $conflicting = CompanyFactory::taxId();
    $tpay->account($conflicting, 'obcy@example.com');

    $company->update(['tin' => $conflicting]);
    expect($company->paymentAccount()->first()->failure_reason)->toBe(CompanyAccountProblem::AccountExists);

    $company->update(['tin' => $original]);
    expect($company->fresh()->hasVerifiedAccount())->toBeTrue()->and($tpay->applications)->toHaveCount(1);
});

test('a refusal does not erase an earlier attempt with an unknown result', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->onCreate = 'timeout';
    $company = submittedCompany(tpayOwner());

    // Lista jeszcze nie pokazuje konta, które powstało mimo przekroczonego czasu, a ponowienie dostaje odmowę.
    $tpay->accounts = [];
    $tpay->onCreate = 'refuse';
    checkAccounts();

    expect($company->fresh()->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::OperatorRefused)
        ->and($company->hasSubmittedAccount())->toBeTrue()
        ->and($company->isDeletable())->toBeFalse();
});

test('a failed save of the fishery leaves neither the company nor the application', function () {
    $tpay = TpayAccountsFake::start();
    tpayPanel(tpayOwner());
    Fishery::creating(fn () => throw new \RuntimeException('fishery not saved'));

    expect(fn () => Livewire::test(CreateFishery::class)
        ->fillForm(['company_mode' => 'new', 'company' => tpayCompanyData(), 'name' => 'Leśne', 'state_id' => State::factory()->create()->id, 'town' => 'Kraków', 'area' => 5])
        ->call('create'))->toThrow(\RuntimeException::class, 'fishery not saved');

    expect(Company::count())->toBe(0)->and($tpay->applications)->toBe([]);
});

test('a repeated TIN left with dashes is reported in the panel and skipped by the command', function () {
    $tpay = TpayAccountsFake::start();
    $company = Company::factory()->forUser(tpayOwner())->create(['tin' => '774-000-14-54']);
    Exceptions::fake();
    checkAccounts();

    Exceptions::assertNothingReported();
    expect($tpay->applications)->toBe([])->and($company->paymentAccounts()->count())->toBe(0);

    tpayPanel(test()->createSuperAdmin(), 'admin');
    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->assertSee(CompanyAccountProblem::TaxIdInvalid->label());
});

test('an account from a further page of the list is found', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->pageSize = 1;
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $tpay->account('7740001454', 'inny@example.com');
    $tpay->account($company->tin, $owner->email, 0, 'SECOND-PAGE');

    app(CompanyPaymentAccounts::class)->register($company, $owner);

    expect($tpay->applications)->toBe([])
        ->and($company->fresh()->paymentAccount->provider_reference)->toBe('SECOND-PAGE');
});

test('a list without the number of pages never leads to a new account', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->withoutPages = true;
    $company = submittedCompany(tpayOwner());

    expect($tpay->applications)->toBe([])
        ->and($company->paymentAccount->failure_reason)->toBe(CompanyAccountProblem::OperatorUnavailable);
});

test('a TIN changed while Tpay is being asked is never sent with the old number', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $changed = CompanyFactory::taxId();
    $tpay->duringList = fn () => Company::find($company->id)->update(['tin' => $changed]);

    app(CompanyPaymentAccounts::class)->register($company, $owner);
    expect($tpay->applications)->toBe([]);

    checkAccounts();
    expect(array_column($tpay->applications, 'taxId'))->toBe([$changed])
        ->and($company->paymentAccounts()->count())->toBe(1);
});

test('the command stops sending companies after a few without an answer', function () {
    $owner = tpayOwner();
    Company::factory()->count(5)->forUser($owner)->create();
    $tpay = TpayAccountsFake::start();
    $tpay->withoutPages = true;
    checkAccounts();

    expect(CompanyPaymentAccount::query()->count())->toBe(3);

    $tpay->withoutPages = false;
    checkAccounts();
    expect($tpay->applications)->toHaveCount(5);
});

/** Cofa weryfikację w chwili założenia blokady wiersza firmy — czyli PO sprawdzeniach zrobionych przed blokadą. */
function withdrawWhenCompanyIsLocked(Company $company): void
{
    $done = false;
    DB::listen(function ($query) use ($company, &$done): void {
        if (! $done && str_contains($query->sql, 'from `companies`') && str_contains($query->sql, 'for update')) {
            $done = true;
            DB::table('company_payment_accounts')->where('company_id', $company->id)->update(['status' => CompanyAccountStatus::Withdrawn->value]);
        }
    });
}

test('a confirmation withdrawn while publishing stops the publication', function (bool $withdrawn) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, $owner);
    $fishery->update(['published_at' => null, 'latitude' => 52.1, 'longitude' => 17.1]);
    tpayPanel($owner);

    $page = Livewire::test(ManageFishery::class, ['record' => $fishery->getKey()])->mountAction('publish');
    $withdrawn && withdrawWhenCompanyIsLocked($company);
    $page->callMountedAction();

    expect($fishery->fresh()->isPublished())->toBe(! $withdrawn);
})->with([true, false]);

test('a confirmation withdrawn while a published fishery is being moved stops the move', function (bool $withdrawn) {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    [$company, $fishery] = verifiedCompanyWithFishery($tpay, $owner);
    [$target] = verifiedCompanyWithFishery($tpay, $owner);
    tpayPanel($owner);

    $page = Livewire::test(EditFishery::class, ['record' => $fishery->getRouteKey()])->fillForm(['company_id' => $target->id]);
    $withdrawn && withdrawWhenCompanyIsLocked($target);
    $page->call('save');

    $withdrawn ? $page->assertHasFormErrors(['company_id']) : $page->assertHasNoFormErrors();
    expect($fishery->fresh()->company_id)->toBe($withdrawn ? $company->id : $target->id);
})->with([true, false]);

test('one account with a lasting error does not stop the check of the others', function () {
    $tpay = TpayAccountsFake::start();
    $broken = submittedCompany(tpayOwner());
    $others = [submittedCompany(tpayOwner()), submittedCompany(tpayOwner())];
    $tpay->broken = [$broken->paymentAccount->provider_reference];
    $tpay->setStatus(1);
    checkAccounts();

    expect(accountStatusOf($broken))->toBe(CompanyAccountStatus::InVerification);
    foreach ($others as $company) {
        expect(accountStatusOf($company))->toBe(CompanyAccountStatus::Verified);
    }
});

test('several accounts with lasting errors do not cut off the companies after them', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->broken = array_map(fn (): string => submittedCompany(tpayOwner())->paymentAccount->provider_reference, range(1, 3));
    $healthy = submittedCompany(tpayOwner());
    $tpay->setStatus(1);

    // Zdrowa firma ma najwyższe `id`: w stałej kolejności nie doczekałaby się nigdy, w losowej czeka do końca
    // z prawdopodobieństwem 1/4 na przebieg — po 20 przebiegach poniżej jednej bilionowej.
    for ($run = 0; $run < 20 && accountStatusOf($healthy) !== CompanyAccountStatus::Verified; $run++) {
        checkAccounts();
    }

    expect(accountStatusOf($healthy))->toBe(CompanyAccountStatus::Verified);
});

test('an account is not attached when the TIN changes in the meantime', function () {
    $tpay = TpayAccountsFake::start();
    $company = Company::factory()->forUser(tpayOwner())->create();
    $tpay->account($company->tin, 'inny@example.com', 1, 'OLD-TIN');
    $tpay->duringList = fn () => Company::find($company->id)->update(['tin' => CompanyFactory::taxId()]);

    expect(app(CompanyPaymentAccounts::class)->attach($company, 'OLD-TIN'))->not->toBeNull()
        ->and($company->fresh()->hasVerifiedAccount())->toBeFalse()
        ->and($company->paymentAccounts()->count())->toBe(0);
});

test('an account attached by the admin during an application is not overwritten', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = Company::factory()->forUser($owner)->create();
    $tpay->account($company->tin, 'inny@example.com', 1, 'ATTACHED');
    $tpay->duringList = fn () => app(CompanyPaymentAccounts::class)->attach($company, 'ATTACHED');

    app(CompanyPaymentAccounts::class)->register($company, $owner);

    expect($company->fresh()->hasVerifiedAccount())->toBeTrue()
        ->and($company->paymentAccount()->first()->failure_reason)->toBeNull();
    Mail::assertSent(CompanyAccountReadyMail::class, 1);
    Mail::assertNotSent(CompanyAccountSubmittedMail::class);
});

test('pages writing companies and fisheries run in a transaction with fresh reads', function (string $page) {
    expect(class_uses($page))->toContain(WritesInTransaction::class)
        ->and((new $page)->hasDatabaseTransactions())->toBeTrue();
})->with([CreateCompany::class, EditCompany::class, CreateFishery::class, EditFishery::class]);

test('the contact e-mail follows the owner until an attempt, then stays with the application', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $tpay->withoutPages = true;
    $company = submittedCompany($owner);
    $owner->update(['email' => 'przed-proba@example.com']);
    $tpay->withoutPages = false;
    $tpay->onCreate = 'timeout';
    checkAccounts();
    expect($company->paymentAccount()->first()->email)->toBe('przed-proba@example.com');

    $owner->update(['email' => 'po-probie@example.com']);
    checkAccounts();

    // Konto założone mimo przekroczonego czasu rozpoznaje tylko adres z tamtej próby.
    expect($company->paymentAccount()->first())
        ->email->toBe('przed-proba@example.com')
        ->status->toBe(CompanyAccountStatus::InVerification)
        ->and($tpay->applications)->toHaveCount(1);
});

test('mails go to the current owner once the person from the application has left', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    $company = submittedCompany($owner);
    $company->paymentAccount->update(['contact_user_id' => tpayOwner()->id, 'email' => 'poprzedni@example.com']);
    $tpay->setStatus(1);
    checkAccounts();

    Mail::assertSent(CompanyAccountReadyMail::class, fn ($mail) => $mail->hasTo($owner->email));
});

test('the administration learns about the withdrawal and whom to contact', function () {
    $tpay = TpayAccountsFake::start();
    $owner = tpayOwner();
    verifiedCompanyWithFishery($tpay, $owner);
    $tpay->setStatus(2);
    checkAccounts();

    Mail::assertSent(CompanyAccountAdminMail::class, fn ($mail) => $mail->withdrawn && $mail->contactEmail === $owner->email);
});

test('an unknown status is reported and told apart from a known one', function () {
    $tpay = TpayAccountsFake::start();
    $account = submittedCompany(tpayOwner())->paymentAccount;
    Exceptions::fake();

    expect(app(CompanyPaymentAccounts::class)->refresh($account))->toBeTrue();
    Exceptions::assertNothingReported();

    $tpay->setStatus(9);
    expect(app(CompanyPaymentAccounts::class)->refresh($account))->toBeFalse();
    Exceptions::assertReported(fn (\RuntimeException $exception): bool => str_contains($exception->getMessage(), 'unknown verification status'));
});

test('a lasting refusal is reported once, not every hour', function () {
    $tpay = TpayAccountsFake::start();
    $tpay->onCreate = 'refuse';
    Exceptions::fake();
    submittedCompany(tpayOwner());
    checkAccounts();

    expect($tpay->applications)->toHaveCount(2);
    Exceptions::assertReportedCount(1);
});

test('attaching another account keeps the previous one in the history', function () {
    $tpay = TpayAccountsFake::start();
    $company = submittedCompany(tpayOwner());
    $tpay->account($company->tin, 'inny@example.com', 1, 'OTHER');

    expect(app(CompanyPaymentAccounts::class)->attach($company, ' OTHER '))->toBeNull()
        ->and($company->paymentAccounts()->orderBy('sequence')->pluck('provider_reference')->all())->toBe(['ACC-1', 'OTHER'])
        ->and($company->paymentAccount()->first())->email->toBe('inny@example.com')->tax_id->toBe($company->tin)->driver->toBe('tpay');
});

test('an account of another company or for an already confirmed company is not attached', function () {
    $tpay = TpayAccountsFake::start();
    $taken = submittedCompany(tpayOwner());
    $company = Company::factory()->forUser(tpayOwner())->create();
    $tpay->accounts['ACC-1']['taxId'] = $company->tin;
    expect(app(CompanyPaymentAccounts::class)->attach($company, 'ACC-1'))->not->toBeNull()
        ->and($company->paymentAccounts()->count())->toBe(0)
        ->and($taken->paymentAccount()->first()->provider_reference)->toBe('ACC-1');

    [$confirmed] = verifiedCompanyWithFishery($tpay, tpayOwner());
    $tpay->account($confirmed->tin, 'inny@example.com', 1, 'SPARE');
    expect(app(CompanyPaymentAccounts::class)->attach($confirmed, 'SPARE'))->not->toBeNull()
        ->and($confirmed->paymentAccounts()->count())->toBe(1);
});

test('each reminder leaves exactly at its day and only once', function () {
    TpayAccountsFake::start();
    $this->freezeSecond();
    $account = submittedCompany(tpayOwner())->paymentAccount;
    $reminders = app(CompanyAccountReminders::class);

    foreach ([3 => 'first_reminder_at', 4 => 'second_reminder_at'] as $days => $column) {
        $sent = Mail::sent(CompanyAccountReminderMail::class)->count();
        $this->travel($days)->days();
        $reminders->remind($account);
        Mail::assertSent(CompanyAccountReminderMail::class, $sent + 1);
        expect($account->fresh()->{$column})->not->toBeNull();

        // Nieodświeżony model, czyli równoległy przebieg.
        $reminders->remind($account);
        Mail::assertSent(CompanyAccountReminderMail::class, $sent + 1);
    }
});

test('an account restored with the earlier TIN starts its deadlines over', function () {
    TpayAccountsFake::start();
    $company = submittedCompany(tpayOwner());
    $original = $company->tin;
    $this->travel(8)->days();
    checkAccounts();

    $company->update(['tin' => CompanyFactory::taxId()]);
    $company->update(['tin' => $original]);

    $account = $company->paymentAccount()->first();
    expect($account->provider_reference)->toBe('ACC-1')
        ->and($account->submitted_at->diffInDays(now()))->toBeLessThan(1)
        ->and($account->second_reminder_at)->toBeNull();
    // Firma nie miała łowiska w portalu, więc nie ma o czym zawiadamiać.
    Mail::assertNotSent(CompanyAccountWithdrawnMail::class);
});

test('every missing field of the contact person is named', function () {
    expect(CompanyVerification::missingContactFields(new User))->toBe([__('Name'), __('Surname'), __('Phone')]);
});
