# archim/access

Accounts and permissions in [ArchIM](https://github.com/ByDomain/ArchIM): who may call a module's API, on behalf of
which party, and what they may do. Sign-in stays with any OpenID Connect provider; Access keeps the accounts, the
roles and the grants, and tells every module through its public events.

## What it answers

- Which account signs in with this issuer and subject, is it active, and which party does it act for?
- Which roles does an account hold, everywhere or on one resource, and which permissions do they give?
- Which permissions does each module define, and which roles hold them?

## What it provides

- Accounts of people and machine clients, identified by their issuer and subject, registered by an administrator, by
  invitation through the issuer's provider directory or on first sign-in at a trusted issuer (awaiting activation
  unless the issuer activates its accounts at once); activated, suspended and linked to a party Access knows from
  Party's public events. Event sourced.
- Roles as named sets of permissions, the shipped `administrator`, `editor` and `viewer` among them, and grants of a
  role everywhere or on one resource.
- The modules' permission catalogues, received over the Distributed Bus at every deploy: a permission new to a module
  joins its default roles, a permission no longer in a catalogue leaves every role.
- The provider directory as a port (invite, disable, enable, credentials reset) with an in-memory adapter; Keycloak's
  adapter is [`archim/access-keycloak`](https://github.com/ByDomain/ArchIM/tree/master/packages/access-keycloak).
- Read models of accounts, grants, roles and catalogues, and public events of accounts, grants and roles.

## Documentation

- [Identity and access in the target model][card]: model, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/access-contract`][contract]: the JSON Schemas of its messages.
- Decision: [Access, accounts and permissions with any OpenID Connect provider][adr-0017].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[card]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/identity-and-access.md
[contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/access-contract
[adr-0017]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0017-access-module.md
