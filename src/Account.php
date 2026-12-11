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
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\Command\ActivateAccount;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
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
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\Attribute\QueryHandler;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * An account: the subject of a trusted OpenID Connect issuer, a person or a machine client, the party it acts for once
 * linked, its status and its grants (ADR 0017). Its id is derived from the issuer and the subject, so registering a
 * subject twice reaches the same account: a registration of a known subject is handled by the account itself and
 * changes nothing, or is refused when it asks for other data.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Account
{
    use WithAggregateVersioning;

    public const string STREAM = 'access_account';

    /** The account's status as it stands, for `ProviderDirectoryCalls`; internal to Access. */
    public const string CURRENT_STATUS = 'access.account.current_status';
    public const string AGGREGATE_TYPE = 'access_account';

    #[Identifier]
    private AccountId $accountId;

    private AccountKind $kind;

    private Issuer $issuer;

    private Subject $subject;

    private AccountStatus $status;

    private ?PartyId $party;

    /** @var list<Grant> */
    private array $grants = [];

    /** @return list<object> */
    #[CommandHandler(AccountGateway::REGISTER)]
    public static function register(#[Payload] RegisterAccount $command, #[Reference] TrustedIssuers $issuers, #[Reference] AccessReferences $references): array
    {
        self::assertTrusted($command->issuer, $issuers);
        if ($command->party !== null) {
            self::assertKnown($command->party, $references);
        }

        return [new AccountRegistered($command->accountId, $command->kind, $command->issuer, $command->subject, AccountStatus::ACTIVE, $command->party, Utc::of($command->registeredAt))];
    }

    /**
     * A known subject registered by an administrator, or invited: the administrator wants the account active, so one
     * awaiting activation since its first sign-in is activated. A suspended account stays suspended; only activating it
     * lifts the suspension.
     *
     * @return list<object>
     */
    #[CommandHandler(AccountGateway::REGISTER)]
    public function registerAgain(#[Payload] RegisterAccount $command): array
    {
        if ($command->kind !== $this->kind || ($command->party !== null && ($this->party === null || !$command->party->equals($this->party)))) {
            throw new AccessRefused(\sprintf('Account %s is already registered with other data', $this->accountId));
        }
        if ($this->status !== AccountStatus::AWAITING_ACTIVATION) {
            return [];
        }

        return [new AccountActivated($this->accountId, $this->kind, $this->issuer, $this->subject, Utc::of($command->registeredAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::REGISTER_ON_SIGN_IN)]
    public static function registerOnSignIn(#[Payload] RegisterOnSignIn $command, #[Reference] TrustedIssuers $issuers): array
    {
        self::assertTrusted($command->issuer, $issuers);
        $status = $issuers->activatesAtOnce($command->issuer) ? AccountStatus::ACTIVE : AccountStatus::AWAITING_ACTIVATION;

        return [new AccountRegistered($command->accountId, AccountKind::PERSON, $command->issuer, $command->subject, $status, null, Utc::of($command->signedInAt))];
    }

    /** @return list<object> a known subject signing in again */
    #[CommandHandler(AccountGateway::REGISTER_ON_SIGN_IN)]
    public function signInAgain(#[Payload] RegisterOnSignIn $command): array
    {
        return [];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::LINK_TO_PARTY)]
    public function linkToParty(#[Payload] LinkAccountToParty $command, #[Reference] AccessReferences $references): array
    {
        if ($this->party !== null && $this->party->equals($command->party)) {
            return [];
        }
        self::assertKnown($command->party, $references);

        return [new AccountLinkedToParty($this->accountId, $command->party, Utc::of($command->linkedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::ACTIVATE)]
    public function activate(#[Payload] ActivateAccount $command): array
    {
        if ($this->status === AccountStatus::ACTIVE) {
            return [];
        }

        return [new AccountActivated($this->accountId, $this->kind, $this->issuer, $this->subject, Utc::of($command->activatedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::SUSPEND)]
    public function suspend(#[Payload] SuspendAccount $command): array
    {
        if ($this->status === AccountStatus::SUSPENDED) {
            return [];
        }

        return [new AccountSuspended($this->accountId, $this->kind, $this->issuer, $this->subject, Utc::of($command->suspendedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::RESET_CREDENTIALS)]
    public function resetCredentials(#[Payload] ResetCredentials $command, #[Reference] ProviderDirectories $directories): array
    {
        if ($this->kind === AccountKind::CLIENT) {
            throw new AccessRefused(\sprintf('Account %s is a machine client: its credentials are managed at the provider', $this->accountId));
        }
        if ($directories->directoryOf($this->issuer) === null) {
            throw new AccessRefused(\sprintf('Issuer %s has no provider directory: its users reset their credentials at the provider', $this->issuer));
        }

        return [new CredentialsResetRequested($this->accountId, $this->kind, $this->issuer, $this->subject, Utc::of($command->requestedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::GRANT)]
    public function grant(#[Payload] GrantRole $command, #[Reference] AccessReferences $references): array
    {
        if ($this->holds($command->grant)) {
            return [];
        }
        if (!$references->isRoleDefined($command->grant->role)) {
            throw new AccessRefused(\sprintf('Role %s is not defined', $command->grant->role));
        }
        if ($command->grantedBy !== null && !$references->holdsPermissionsOf($command->grantedBy, $command->grant)) {
            throw new AccessRefused(\sprintf('Account %s may not grant %s: it does not hold every permission of role %s where it would grant it', $command->grantedBy, $command->grant, $command->grant->role));
        }

        return [new RoleGranted($this->accountId, $command->grant, Utc::of($command->grantedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AccountGateway::REVOKE)]
    public function revoke(#[Payload] RevokeRole $command): array
    {
        if (!$this->holds($command->grant)) {
            return [];
        }

        return [new RoleRevoked($this->accountId, $command->grant, Utc::of($command->revokedAt))];
    }

    #[QueryHandler(self::CURRENT_STATUS)]
    public function status(): AccountStatus
    {
        return $this->status;
    }

    public function party(): ?PartyId
    {
        return $this->party;
    }

    /** @return list<Grant> */
    public function grants(): array
    {
        return $this->grants;
    }

    #[EventSourcingHandler]
    public function applyAccountRegistered(AccountRegistered $event): void
    {
        $this->accountId = $event->accountId;
        $this->kind = $event->kind;
        $this->issuer = $event->issuer;
        $this->subject = $event->subject;
        $this->status = $event->status;
        $this->party = $event->party;
    }

    #[EventSourcingHandler]
    public function applyAccountLinkedToParty(AccountLinkedToParty $event): void
    {
        $this->party = $event->party;
    }

    #[EventSourcingHandler]
    public function applyAccountActivated(AccountActivated $event): void
    {
        $this->status = AccountStatus::ACTIVE;
    }

    #[EventSourcingHandler]
    public function applyAccountSuspended(AccountSuspended $event): void
    {
        $this->status = AccountStatus::SUSPENDED;
    }

    #[EventSourcingHandler]
    public function applyRoleGranted(RoleGranted $event): void
    {
        $this->grants[] = $event->grant;
    }

    #[EventSourcingHandler]
    public function applyRoleRevoked(RoleRevoked $event): void
    {
        $this->grants = array_values(array_filter($this->grants, static fn(Grant $grant): bool => !$grant->equals($event->grant)));
    }

    private function holds(Grant $grant): bool
    {
        return array_any($this->grants, static fn(Grant $held): bool => $held->equals($grant));
    }

    private static function assertTrusted(Issuer $issuer, TrustedIssuers $issuers): void
    {
        if (!$issuers->trusts($issuer)) {
            throw new AccessRefused(\sprintf('Issuer %s is not trusted', $issuer));
        }
    }

    private static function assertKnown(PartyId $party, AccessReferences $references): void
    {
        if (!$references->isPartyKnown($party)) {
            throw new AccessRefused(\sprintf('Party %s is not known (yet) from Party\'s public events', $party));
        }
    }
}
