<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\PublishedLanguage\Command\ActivateAccount;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
use ArchIM\Access\PublishedLanguage\Command\InviteAccount;
use ArchIM\Access\PublishedLanguage\Command\LinkAccountToParty;
use ArchIM\Access\PublishedLanguage\Command\RegisterAccount;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Command\ResetCredentials;
use ArchIM\Access\PublishedLanguage\Command\RevokeRole;
use ArchIM\Access\PublishedLanguage\Command\SuspendAccount;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Accounts and their grants. Read them from `AccessQueriesGateway`. A gateway call does not go through the command
 * bus, so `#[DbalTransaction]` makes the change and its outbox rows one transaction. A command Access does not carry
 * out throws `Exception\AccessRefused`.
 */
#[DbalTransaction]
interface AccountGateway
{
    final public const string REGISTER = 'access.account.register';
    final public const string REGISTER_ON_SIGN_IN = 'access.account.register_on_sign_in';
    final public const string INVITE = 'access.account.invite';
    final public const string LINK_TO_PARTY = 'access.account.link_to_party';
    final public const string ACTIVATE = 'access.account.activate';
    final public const string SUSPEND = 'access.account.suspend';
    final public const string RESET_CREDENTIALS = 'access.account.reset_credentials';
    final public const string GRANT = 'access.account.grant';
    final public const string REVOKE = 'access.account.revoke';

    #[BusinessMethod(self::REGISTER)]
    public function register(#[Payload] RegisterAccount $command): void;

    #[BusinessMethod(self::REGISTER_ON_SIGN_IN)]
    public function registerOnSignIn(#[Payload] RegisterOnSignIn $command): void;

    /** @return AccountId the account of the subject the provider answered */
    #[BusinessMethod(self::INVITE)]
    public function invite(#[Payload] InviteAccount $command): AccountId;

    #[BusinessMethod(self::LINK_TO_PARTY)]
    public function linkToParty(#[Payload] LinkAccountToParty $command): void;

    #[BusinessMethod(self::ACTIVATE)]
    public function activate(#[Payload] ActivateAccount $command): void;

    #[BusinessMethod(self::SUSPEND)]
    public function suspend(#[Payload] SuspendAccount $command): void;

    #[BusinessMethod(self::RESET_CREDENTIALS)]
    public function resetCredentials(#[Payload] ResetCredentials $command): void;

    #[BusinessMethod(self::GRANT)]
    public function grant(#[Payload] GrantRole $command): void;

    #[BusinessMethod(self::REVOKE)]
    public function revoke(#[Payload] RevokeRole $command): void;
}
