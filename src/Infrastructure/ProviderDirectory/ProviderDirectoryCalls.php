<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ProviderDirectory;

use ArchIM\Access\Account;
use ArchIM\Access\Event\AccountActivated;
use ArchIM\Access\Event\AccountSuspended;
use ArchIM\Access\Event\CredentialsResetRequested;
use ArchIM\Access\Infrastructure\Config\AccessConfig;
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\Command\InviteAccount;
use ArchIM\Access\PublishedLanguage\Command\RegisterAccount;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use ArchIM\Access\TrustedIssuers;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\QueryBus;

/**
 * Access's calls to the provider directories (ADR 0017). An invitation needs the subject the provider answers before
 * the account is registered, so the provider is called first, once the issuer is known to be trusted: if the
 * registration then fails, the user stays at the provider and a repeated invitation finds them. The other calls follow
 * a change once it is committed: they run on Access's own `access.provider_directory` channel, so a provider that is
 * down delays them without undoing the change, and they are retried. A retry keeps no order with later changes, so
 * disabling and enabling follow the account's status as it stands when the call runs, not the event that asked for it.
 * Machine clients and issuers without a directory are left to the provider's own console.
 */
final class ProviderDirectoryCalls
{
    #[CommandHandler(AccountGateway::INVITE, endpointId: 'access.provider_directory.invite')]
    public function invite(#[Payload] InviteAccount $command, #[Reference] TrustedIssuers $issuers, #[Reference] ProviderDirectories $directories, #[Reference] CommandBus $commandBus): AccountId
    {
        if (!$issuers->trusts($command->issuer)) {
            throw new AccessRefused(\sprintf('Issuer %s is not trusted', $command->issuer));
        }
        $directory = $directories->directoryOf($command->issuer) ?? throw new AccessRefused(\sprintf('Issuer %s has no provider directory; register its subjects instead', $command->issuer));
        $register = new RegisterAccount($command->issuer, $directory->invite($command->email), AccountKind::PERSON, $command->invitedAt, $command->party);
        $commandBus->sendWithRouting(AccountGateway::REGISTER, $register);

        return $register->accountId;
    }

    #[Asynchronous(AccessConfig::PROVIDER_DIRECTORY)]
    #[EventHandler(listenTo: AccountSuspended::NAME, endpointId: 'access.provider_directory.disable')]
    public function whenSuspended(AccountSuspended $event, #[Reference] ProviderDirectories $directories, #[Reference] QueryBus $queryBus): void
    {
        $this->converge($event->accountId, $event->kind, $event->issuer, $event->subject, $directories, $queryBus);
    }

    #[Asynchronous(AccessConfig::PROVIDER_DIRECTORY)]
    #[EventHandler(listenTo: AccountActivated::NAME, endpointId: 'access.provider_directory.enable')]
    public function whenActivated(AccountActivated $event, #[Reference] ProviderDirectories $directories, #[Reference] QueryBus $queryBus): void
    {
        $this->converge($event->accountId, $event->kind, $event->issuer, $event->subject, $directories, $queryBus);
    }

    #[Asynchronous(AccessConfig::PROVIDER_DIRECTORY)]
    #[EventHandler(listenTo: CredentialsResetRequested::NAME, endpointId: 'access.provider_directory.reset_credentials')]
    public function whenCredentialsResetRequested(CredentialsResetRequested $event, #[Reference] ProviderDirectories $directories): void
    {
        $directories->directoryOf($event->issuer)?->sendCredentialsReset($event->subject);
    }

    /**
     * The user at the provider follows the account as it stands, not the event that asked: a call retried after a
     * failure, or replayed from the failed messages, may arrive after a later change, and then sets nothing stale.
     */
    private function converge(AccountId $account, AccountKind $kind, Issuer $issuer, Subject $subject, ProviderDirectories $directories, QueryBus $queryBus): void
    {
        $directory = $directories->directoryOf($issuer);
        if ($kind !== AccountKind::PERSON || $directory === null) {
            return;
        }
        $status = $queryBus->sendWithRouting(Account::CURRENT_STATUS, metadata: ['aggregate.id' => (string) $account]);
        \assert($status instanceof AccountStatus);
        match ($status) {
            AccountStatus::SUSPENDED => $directory->disable($subject),
            AccountStatus::ACTIVE => $directory->enable($subject),
            AccountStatus::AWAITING_ACTIVATION => null,
        };
    }
}
