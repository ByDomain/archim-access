<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\AccountActivated;
use ArchIM\Access\Event\AccountLinkedToParty;
use ArchIM\Access\Event\AccountRegistered;
use ArchIM\Access\Event\AccountSuspended;
use ArchIM\Access\Event\CredentialsResetRequested;
use ArchIM\Access\Event\RoleGranted;
use ArchIM\Access\Event\RoleRevoked;
use ArchIM\Access\Fixtures\InMemoryAccessReferences;
use ArchIM\Access\Infrastructure\ProviderDirectory\InMemoryProviderDirectory;
use ArchIM\Access\PublishedLanguage\AccessPermissions;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\Command\ActivateAccount;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
use ArchIM\Access\PublishedLanguage\Command\InviteAccount;
use ArchIM\Access\PublishedLanguage\Command\LinkAccountToParty;
use ArchIM\Access\PublishedLanguage\Command\RegisterAccount;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Command\ResetCredentials;
use ArchIM\Access\PublishedLanguage\Command\RevokeRole;
use ArchIM\Access\PublishedLanguage\Command\SuspendAccount;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PublicEvent;
use ArchIM\Access\PublishedLanguage\Resource;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\MessageHeaders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AccountTest extends TestCase
{
    private const string AT = '2026-12-04T09:00:00+00:00';

    #[Test]
    public function a_person_signing_in_at_a_trusted_issuer_gets_an_account_awaiting_activation(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $issuer = Issuer::of(AccessTestSupport::ISSUER);

        AccessTestSupport::accounts($ecotone)->registerOnSignIn(new RegisterOnSignIn($issuer, Subject::of('anna'), self::date('2026-12-04T10:00:00+01:00')));

        $recorded = $ecotone->getRecordedEvents();
        $id = AccountId::of($issuer, Subject::of('anna'));
        self::assertEquals([new AccountRegistered($id, AccountKind::PERSON, $issuer, Subject::of('anna'), AccountStatus::AWAITING_ACTIVATION, null, self::date(self::AT))], self::ofClass($recorded, AccountRegistered::class));
        self::assertSame('+00:00', self::ofClass($recorded, AccountRegistered::class)[0]->registeredAt->format('P'), 'in UTC');
        self::assertEquals([new PublicEvent\AccountRegistered((string) $id, 1, 'person', AccessTestSupport::ISSUER, 'anna', 'awaiting_activation', null)], self::ofClass($recorded, PublicEvent\AccountRegistered::class));
    }

    #[Test]
    public function an_issuer_configured_so_activates_the_accounts_of_its_sign_ins_at_once(): void
    {
        $ecotone = AccessTestSupport::bootstrap();

        AccessTestSupport::accounts($ecotone)->registerOnSignIn(new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER_ACTIVE_AT_ONCE), Subject::of('anna'), self::date(self::AT)));

        self::assertSame(AccountStatus::ACTIVE, self::recorded($ecotone, AccountRegistered::class)[0]->status);
    }

    #[Test]
    public function signing_in_again_changes_nothing(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->registerOnSignIn($signIn = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date(self::AT)));
        $ecotone->getRecordedEvents();

        $accounts->registerOnSignIn($signIn);

        self::assertSame([], $ecotone->getRecordedEvents());
        self::assertSame(AccountStatus::AWAITING_ACTIVATION, self::account($ecotone, $signIn->accountId)->status());
    }

    /** @return iterable<string, array{\Closure(): object}> */
    public static function untrusted_provider(): iterable
    {
        $issuer = Issuer::of('https://unknown.example.com');
        yield 'a sign-in' => [static fn(): object => new RegisterOnSignIn($issuer, Subject::of('anna'), self::date(self::AT))];
        yield 'an administrator\'s registration' => [static fn(): object => new RegisterAccount($issuer, Subject::of('anna'), AccountKind::PERSON, self::date(self::AT))];
    }

    /** @param \Closure(): object $command */
    #[Test]
    #[DataProvider('untrusted_provider')]
    public function a_subject_of_an_issuer_not_trusted_is_refused(\Closure $command): void
    {
        $accounts = AccessTestSupport::accounts(AccessTestSupport::bootstrap());
        $command = $command();

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Issuer https://unknown.example.com is not trusted');
        $command instanceof RegisterOnSignIn ? $accounts->registerOnSignIn($command) : $accounts->register($command);
    }

    #[Test]
    public function an_administrator_registers_a_machine_client_active_for_a_known_party(): void
    {
        $references = new InMemoryAccessReferences();
        $references->know($party = PartyId::random());
        $ecotone = AccessTestSupport::bootstrap($references);
        $issuer = Issuer::of(AccessTestSupport::ISSUER);

        AccessTestSupport::accounts($ecotone)->register($register = new RegisterAccount($issuer, Subject::of('service-account-erp'), AccountKind::CLIENT, self::date(self::AT), $party));

        self::assertEquals([new AccountRegistered($register->accountId, AccountKind::CLIENT, $issuer, Subject::of('service-account-erp'), AccountStatus::ACTIVE, $party, self::date(self::AT))], self::recorded($ecotone, AccountRegistered::class));
    }

    #[Test]
    public function an_account_is_registered_for_a_party_only_once_access_knows_it(): void
    {
        $accounts = AccessTestSupport::accounts(AccessTestSupport::bootstrap());
        $unknown = PartyId::random();

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Party %s is not known (yet)', $unknown));
        $accounts->register(new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), AccountKind::PERSON, self::date(self::AT), $unknown));
    }

    /** @return iterable<string, array{AccountKind, ?string, bool}> */
    public static function registered_again_provider(): iterable
    {
        yield 'the same data' => [AccountKind::PERSON, 'known', false];
        yield 'without a party' => [AccountKind::PERSON, null, false];
        yield 'as another kind' => [AccountKind::CLIENT, 'known', true];
        yield 'for another party' => [AccountKind::PERSON, 'other', true];
    }

    #[Test]
    #[DataProvider('registered_again_provider')]
    public function registering_a_subject_again_changes_nothing_or_is_refused_with_other_data(AccountKind $kind, ?string $party, bool $refused): void
    {
        $references = new InMemoryAccessReferences();
        $references->know($known = PartyId::random(), $other = PartyId::random());
        $ecotone = AccessTestSupport::bootstrap($references);
        $accounts = AccessTestSupport::accounts($ecotone);
        $issuer = Issuer::of(AccessTestSupport::ISSUER);
        $accounts->register(new RegisterAccount($issuer, Subject::of('anna'), AccountKind::PERSON, self::date(self::AT), $known));
        $ecotone->getRecordedEvents();

        if ($refused) {
            $this->expectException(AccessRefused::class);
            $this->expectExceptionMessage(\sprintf('Account %s is already registered with other data', AccountId::of($issuer, Subject::of('anna'))));
        }
        $accounts->register(new RegisterAccount($issuer, Subject::of('anna'), $kind, self::date(self::AT), match ($party) {
            'known' => $known,
            'other' => $other,
            null => null,
        }));

        self::assertSame([], $ecotone->getRecordedEvents());
    }

    #[Test]
    public function an_administrator_registering_a_subject_awaiting_activation_activates_it(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $id = self::signedIn($ecotone);

        AccessTestSupport::accounts($ecotone)->register(new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), AccountKind::PERSON, self::date('2026-12-05T09:00:00+01:00')));

        self::assertEquals([new AccountActivated($id, AccountKind::PERSON, Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date('2026-12-05T08:00:00+00:00'))], $activated = self::recorded($ecotone, AccountActivated::class));
        self::assertSame('2026-12-05T08:00:00+00:00', $activated[0]->activatedAt->format(\DATE_ATOM), 'in UTC');
        self::assertSame(AccountStatus::ACTIVE, self::account($ecotone, $id)->status());
    }

    #[Test]
    public function inviting_a_person_awaiting_activation_activates_the_account_and_its_user(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessTestSupport::bootstrap(directory: $directory);
        $accounts = AccessTestSupport::accounts($ecotone);
        $subject = $directory->invite('anna@example.com');
        $directory->disable($subject);
        $accounts->registerOnSignIn($signIn = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), $subject, self::date(self::AT)));

        $accounts->invite(new InviteAccount(Issuer::of(AccessTestSupport::ISSUER), 'anna@example.com', self::date(self::AT)));
        AccessTestSupport::callProviderDirectory($ecotone);

        self::assertSame(AccountStatus::ACTIVE, self::account($ecotone, $signIn->accountId)->status());
        self::assertTrue($directory->isEnabled($subject));
    }

    #[Test]
    public function registering_a_suspended_subject_again_leaves_it_suspended(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->register($register = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), AccountKind::PERSON, self::date(self::AT)));
        $accounts->suspend(new SuspendAccount($register->accountId, self::date(self::AT)));
        $ecotone->getRecordedEvents();

        $accounts->register($register);

        self::assertSame([], $ecotone->getRecordedEvents());
        self::assertSame(AccountStatus::SUSPENDED, self::account($ecotone, $register->accountId)->status());
    }

    #[Test]
    public function an_account_is_linked_to_a_known_party_and_to_another_later(): void
    {
        $references = new InMemoryAccessReferences();
        $references->know($first = PartyId::random(), $second = PartyId::random());
        $ecotone = AccessTestSupport::bootstrap($references);
        $accounts = AccessTestSupport::accounts($ecotone);
        $id = self::signedIn($ecotone);

        $accounts->linkToParty(new LinkAccountToParty($id, $first, self::date(self::AT)));
        $accounts->linkToParty(new LinkAccountToParty($id, $first, self::date(self::AT)));
        $accounts->linkToParty(new LinkAccountToParty($id, $second, self::date('2026-12-05T09:00:00+00:00')));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([new AccountLinkedToParty($id, $first, self::date(self::AT)), new AccountLinkedToParty($id, $second, self::date('2026-12-05T09:00:00+00:00'))], self::ofClass($recorded, AccountLinkedToParty::class), 'the same party again changes nothing');
        self::assertEquals([new PublicEvent\AccountLinkedToParty((string) $id, 2, (string) $first), new PublicEvent\AccountLinkedToParty((string) $id, 3, (string) $second)], self::ofClass($recorded, PublicEvent\AccountLinkedToParty::class));
        self::assertTrue($second->equals(self::account($ecotone, $id)->party()));
    }

    #[Test]
    public function an_account_is_linked_only_to_a_party_access_knows(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $id = self::signedIn($ecotone);
        $unknown = PartyId::random();

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Party %s is not known (yet) from Party\'s public events', $unknown));
        AccessTestSupport::accounts($ecotone)->linkToParty(new LinkAccountToParty($id, $unknown, self::date(self::AT)));
    }

    #[Test]
    public function an_account_is_activated_suspended_and_activated_again_once_each(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $id = self::signedIn($ecotone);

        $accounts->activate(new ActivateAccount($id, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($id, self::date(self::AT)));
        $accounts->suspend(new SuspendAccount($id, self::date('2026-12-05T09:00:00+00:00')));
        $accounts->suspend(new SuspendAccount($id, self::date('2026-12-05T09:00:00+00:00')));
        $accounts->activate(new ActivateAccount($id, self::date('2026-12-06T09:00:00+00:00')));

        $recorded = $ecotone->getRecordedEvents();
        $issuer = Issuer::of(AccessTestSupport::ISSUER);
        self::assertEquals(
            [
                new AccountActivated($id, AccountKind::PERSON, $issuer, Subject::of('anna'), self::date(self::AT)),
                new AccountSuspended($id, AccountKind::PERSON, $issuer, Subject::of('anna'), self::date('2026-12-05T09:00:00+00:00')),
                new AccountActivated($id, AccountKind::PERSON, $issuer, Subject::of('anna'), self::date('2026-12-06T09:00:00+00:00')),
            ],
            array_values(array_filter($recorded, static fn(object $event): bool => $event instanceof AccountActivated || $event instanceof AccountSuspended)),
        );
        self::assertEquals(
            [new PublicEvent\AccountActivated((string) $id, 2), new PublicEvent\AccountSuspended((string) $id, 3), new PublicEvent\AccountActivated((string) $id, 4)],
            array_values(array_filter($recorded, static fn(object $event): bool => $event instanceof PublicEvent\AccountActivated || $event instanceof PublicEvent\AccountSuspended)),
        );
        self::assertSame(AccountStatus::ACTIVE, self::account($ecotone, $id)->status());
    }

    #[Test]
    public function an_account_awaiting_activation_may_be_suspended(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $id = self::signedIn($ecotone);

        AccessTestSupport::accounts($ecotone)->suspend(new SuspendAccount($id, self::date(self::AT)));

        self::assertSame(AccountStatus::SUSPENDED, self::account($ecotone, $id)->status());
    }

    #[Test]
    public function a_role_is_granted_everywhere_or_on_a_resource_once_and_revoked(): void
    {
        $ecotone = self::withShippedRoles();
        $accounts = AccessTestSupport::accounts($ecotone);
        $id = self::signedIn($ecotone);
        $everywhere = Grant::everywhere(RoleName::of(RoleName::ADMINISTRATOR));
        $onChannel = Grant::on(RoleName::of(RoleName::ADMINISTRATOR), Resource::of(ResourceKind::of('channel'), 'web-shop'));

        $accounts->grant(new GrantRole($id, $everywhere, self::date(self::AT)));
        $accounts->grant(new GrantRole($id, $onChannel, self::date(self::AT)));
        $accounts->grant(new GrantRole($id, $onChannel, self::date(self::AT)));
        $accounts->revoke(new RevokeRole($id, $everywhere, self::date('2026-12-05T09:00:00+00:00')));
        $accounts->revoke(new RevokeRole($id, $everywhere, self::date('2026-12-05T09:00:00+00:00')));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([new RoleGranted($id, $everywhere, self::date(self::AT)), new RoleGranted($id, $onChannel, self::date(self::AT))], self::ofClass($recorded, RoleGranted::class), 'a grant held changes nothing');
        self::assertEquals([new RoleRevoked($id, $everywhere, self::date('2026-12-05T09:00:00+00:00'))], self::ofClass($recorded, RoleRevoked::class), 'a grant not held changes nothing');
        self::assertEquals(
            [new PublicEvent\RoleGranted((string) $id, 2, 'administrator', null), new PublicEvent\RoleGranted((string) $id, 3, 'administrator', ['kind' => 'channel', 'id' => 'web-shop'])],
            self::ofClass($recorded, PublicEvent\RoleGranted::class),
        );
        self::assertEquals([new PublicEvent\RoleRevoked((string) $id, 4, 'administrator', null)], self::ofClass($recorded, PublicEvent\RoleRevoked::class));
        self::assertEquals([$onChannel], self::account($ecotone, $id)->grants());
    }

    #[Test]
    public function only_a_defined_role_is_granted(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $id = self::signedIn($ecotone);

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Role auditor is not defined');
        AccessTestSupport::accounts($ecotone)->grant(new GrantRole($id, Grant::everywhere(RoleName::of('auditor')), self::date(self::AT)));
    }

    #[Test]
    public function an_account_granting_a_role_grants_only_what_it_holds_itself(): void
    {
        $ecotone = self::withShippedRoles();
        $accounts = AccessTestSupport::accounts($ecotone);
        AccessTestSupport::roles($ecotone)->define(new DefineRole(RoleName::of('granter'), [Permission::of(AccessPermissions::GRANT)], self::date(self::AT)));
        $gil = self::registered($ecotone, 'gil');
        $ewa = self::registered($ecotone, 'ewa');
        $accounts->grant(new GrantRole($gil, Grant::everywhere(RoleName::of('granter')), self::date(self::AT)));

        $accounts->grant(new GrantRole($ewa, Grant::everywhere(RoleName::of('granter')), self::date(self::AT), grantedBy: $gil));

        $administrator = Grant::everywhere(RoleName::of(RoleName::ADMINISTRATOR));
        foreach ([$gil, $ewa] as $to) {
            AccessTestSupport::assertRefused(
                static fn() => $accounts->grant(new GrantRole($to, $administrator, self::date(self::AT), grantedBy: $gil)),
                \sprintf('Account %s may not grant administrator: it does not hold every permission of role administrator where it would grant it', $gil),
            );
        }
        self::assertEquals([Grant::everywhere(RoleName::of('granter'))], self::account($ecotone, $ewa)->grants());
        self::assertEquals([Grant::everywhere(RoleName::of('granter'))], self::account($ecotone, $gil)->grants());
    }

    #[Test]
    public function an_account_holding_a_role_on_a_resource_grants_it_on_that_resource_only(): void
    {
        $ecotone = self::withShippedRoles();
        $accounts = AccessTestSupport::accounts($ecotone);
        $webShop = Resource::of(ResourceKind::of('channel'), 'web-shop');
        $ada = self::registered($ecotone, 'ada');
        $ewa = self::registered($ecotone, 'ewa');
        $accounts->grant(new GrantRole($ada, Grant::on(RoleName::of(RoleName::ADMINISTRATOR), $webShop), self::date(self::AT)));

        $accounts->grant(new GrantRole($ewa, Grant::on(RoleName::of(RoleName::ADMINISTRATOR), $webShop), self::date(self::AT), grantedBy: $ada));

        foreach ([Grant::everywhere(RoleName::of(RoleName::ADMINISTRATOR)), Grant::on(RoleName::of(RoleName::ADMINISTRATOR), Resource::of(ResourceKind::of('channel'), 'b2b'))] as $beyond) {
            AccessTestSupport::assertRefused(
                static fn() => $accounts->grant(new GrantRole($ewa, $beyond, self::date(self::AT), grantedBy: $ada)),
                \sprintf('Account %s may not grant %s: it does not hold every permission of role administrator where it would grant it', $ada, $beyond),
            );
        }
        self::assertEquals([Grant::on(RoleName::of(RoleName::ADMINISTRATOR), $webShop)], self::account($ecotone, $ewa)->grants());
    }

    #[Test]
    public function an_administrator_invites_a_person_through_the_provider_directory_of_the_issuer(): void
    {
        $directory = new InMemoryProviderDirectory();
        $references = new InMemoryAccessReferences();
        $references->know($party = PartyId::random());
        $ecotone = AccessTestSupport::bootstrap($references, $directory);
        $issuer = Issuer::of(AccessTestSupport::ISSUER);

        $id = AccessTestSupport::accounts($ecotone)->invite(new InviteAccount($issuer, 'anna@example.com', self::date(self::AT), $party));

        $subject = $directory->invite('anna@example.com');
        self::assertTrue(AccountId::of($issuer, $subject)->equals($id));
        self::assertEquals([new AccountRegistered($id, AccountKind::PERSON, $issuer, $subject, AccountStatus::ACTIVE, $party, self::date(self::AT))], self::recorded($ecotone, AccountRegistered::class));
        self::assertSame(['anna@example.com', 'anna@example.com'], $directory->invitationsSent);
    }

    #[Test]
    public function an_invitation_repeated_after_the_account_was_registered_changes_nothing(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $invitation = new InviteAccount(Issuer::of(AccessTestSupport::ISSUER), 'anna@example.com', self::date(self::AT));
        $first = $accounts->invite($invitation);
        $ecotone->getRecordedEvents();

        self::assertTrue($first->equals($accounts->invite($invitation)));
        self::assertSame([], $ecotone->getRecordedEvents());
    }

    #[Test]
    public function an_invitation_needs_a_provider_directory_for_the_issuer(): void
    {
        $accounts = AccessTestSupport::accounts(AccessTestSupport::bootstrap());

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Issuer https://partners.example.com has no provider directory; register its subjects instead');
        $accounts->invite(new InviteAccount(Issuer::of(AccessTestSupport::ISSUER_ACTIVE_AT_ONCE), 'anna@example.com', self::date(self::AT)));
    }

    #[Test]
    public function suspending_and_activating_a_person_disables_and_enables_their_user_at_the_provider_once_committed(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessTestSupport::bootstrap(directory: $directory);
        $accounts = AccessTestSupport::accounts($ecotone);
        $id = $accounts->invite(new InviteAccount(Issuer::of(AccessTestSupport::ISSUER), 'anna@example.com', self::date(self::AT)));
        $subject = $directory->invite('anna@example.com');

        $accounts->suspend(new SuspendAccount($id, self::date(self::AT)));
        self::assertTrue($directory->isEnabled($subject), 'not before the call runs on its channel');
        AccessTestSupport::callProviderDirectory($ecotone);
        self::assertFalse($directory->isEnabled($subject));

        $accounts->activate(new ActivateAccount($id, self::date(self::AT)));
        AccessTestSupport::callProviderDirectory($ecotone);
        self::assertTrue($directory->isEnabled($subject));
    }

    #[Test]
    public function a_stale_call_to_the_provider_follows_the_account_as_it_stands(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessTestSupport::bootstrap(directory: $directory);
        $accounts = AccessTestSupport::accounts($ecotone);
        $id = $accounts->invite(new InviteAccount(Issuer::of(AccessTestSupport::ISSUER), 'anna@example.com', self::date(self::AT)));
        $subject = $directory->invite('anna@example.com');
        $accounts->suspend(new SuspendAccount($id, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($id, self::date('2026-12-05T09:00:00+00:00')));
        AccessTestSupport::callProviderDirectory($ecotone);

        // the disabling retried, or replayed from the failed messages, after the account was activated again
        $ecotone->publishEventWithRoutingKey(
            AccountSuspended::NAME,
            new AccountSuspended($id, AccountKind::PERSON, Issuer::of(AccessTestSupport::ISSUER), $subject, self::date(self::AT)),
            metadata: [MessageHeaders::EVENT_AGGREGATE_ID => (string) $id, MessageHeaders::EVENT_AGGREGATE_VERSION => 3, MessageHeaders::TIMESTAMP => time()],
        );
        AccessTestSupport::callProviderDirectory($ecotone);

        self::assertTrue($directory->isEnabled($subject));
    }

    #[Test]
    public function a_person_of_an_issuer_not_trusted_is_never_invited_at_its_provider(): void
    {
        $directory = new InMemoryProviderDirectory();
        $accounts = AccessTestSupport::accounts(AccessTestSupport::bootstrap(directory: $directory, issuers: TrustedIssuers::of([AccessTestSupport::ISSUER_ACTIVE_AT_ONCE => true])));

        AccessTestSupport::assertRefused(
            static fn() => $accounts->invite(new InviteAccount(Issuer::of(AccessTestSupport::ISSUER), 'anna@example.com', self::date(self::AT))),
            'Issuer https://id.example.com/realms/archim is not trusted',
        );
        self::assertSame([], $directory->invitationsSent);
    }

    #[Test]
    public function a_machine_client_and_an_issuer_without_a_directory_are_left_to_the_provider(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessTestSupport::bootstrap(directory: $directory);
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->register($client = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of('service-account-erp'), AccountKind::CLIENT, self::date(self::AT)));
        $accounts->register($partner = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER_ACTIVE_AT_ONCE), Subject::of('anna'), AccountKind::PERSON, self::date(self::AT)));

        $accounts->suspend(new SuspendAccount($client->accountId, self::date(self::AT)));
        $accounts->suspend(new SuspendAccount($partner->accountId, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($client->accountId, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($partner->accountId, self::date(self::AT)));
        AccessTestSupport::callProviderDirectory($ecotone);

        self::assertNull($directory->isEnabled(Subject::of('service-account-erp')));
        self::assertNull($directory->isEnabled(Subject::of('anna')));
        self::assertSame([], $directory->resetsSent);
    }

    /** A reset nobody would send is refused, as an invitation is: the person resets their credentials at the provider. */
    #[Test]
    public function the_credentials_of_a_person_of_an_issuer_without_a_directory_are_not_reset_by_access(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->register($partner = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER_ACTIVE_AT_ONCE), Subject::of('anna'), AccountKind::PERSON, self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Issuer %s has no provider directory: its users reset their credentials at the provider', AccessTestSupport::ISSUER_ACTIVE_AT_ONCE));
        $accounts->resetCredentials(new ResetCredentials($partner->accountId, self::date(self::AT)));
    }

    #[Test]
    public function the_provider_sends_a_person_a_credentials_reset(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessTestSupport::bootstrap(directory: $directory);
        $id = self::signedIn($ecotone);

        AccessTestSupport::accounts($ecotone)->resetCredentials(new ResetCredentials($id, self::date(self::AT)));
        AccessTestSupport::callProviderDirectory($ecotone);

        self::assertEquals([new CredentialsResetRequested($id, AccountKind::PERSON, Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date(self::AT))], self::recorded($ecotone, CredentialsResetRequested::class));
        self::assertSame(['anna'], $directory->resetsSent);
    }

    #[Test]
    public function the_credentials_of_a_machine_client_are_not_reset_by_access(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->register($client = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of('service-account-erp'), AccountKind::CLIENT, self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Account %s is a machine client: its credentials are managed at the provider', $client->accountId));
        $accounts->resetCredentials(new ResetCredentials($client->accountId, self::date(self::AT)));
    }

    private static function signedIn(FlowTestSupport $ecotone): AccountId
    {
        AccessTestSupport::accounts($ecotone)->registerOnSignIn($signIn = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date(self::AT)));
        $ecotone->getRecordedEvents();

        return $signIn->accountId;
    }

    /** Access with the catalogue of its own permissions, so the shipped administrator role is defined. */
    private static function registered(FlowTestSupport $ecotone, string $subject): AccountId
    {
        AccessTestSupport::accounts($ecotone)->register($register = new RegisterAccount(Issuer::of(AccessTestSupport::ISSUER), Subject::of($subject), AccountKind::PERSON, self::date(self::AT)));

        return $register->accountId;
    }

    private static function withShippedRoles(): FlowTestSupport
    {
        $ecotone = AccessTestSupport::bootstrap();
        AccessTestSupport::catalogues($ecotone)->replace(AccessPermissions::catalogue(self::date(self::AT)));
        $ecotone->getRecordedEvents();

        return $ecotone;
    }

    private static function account(FlowTestSupport $ecotone, AccountId $id): Account
    {
        return $ecotone->getAggregate(Account::class, $id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function recorded(FlowTestSupport $ecotone, string $class): array
    {
        return self::ofClass($ecotone->getRecordedEvents(), $class);
    }

    /**
     * @template T of object
     *
     * @param list<object>    $events
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function ofClass(array $events, string $class): array
    {
        return array_values(array_filter($events, static fn(object $event): bool => $event instanceof $class));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
