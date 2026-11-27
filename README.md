# Visus Admin SSO Login

[![Unit Tests](https://img.shields.io/github/actions/workflow/status/visus-io/magento2-module-admin-sso-login/unit-tests.yml?style=for-the-badge&logo=github&label=unit%20tests)](https://github.com/visus-io/magento2-module-admin-sso-login/actions/workflows/unit-tests.yml)
[![Integration Tests](https://img.shields.io/github/actions/workflow/status/visus-io/magento2-module-admin-sso-login/integration-tests.yml?style=for-the-badge&logo=github&label=integration%20tests)](https://github.com/visus-io/magento2-module-admin-sso-login/actions/workflows/integration-tests.yml)
[![Static Analysis](https://img.shields.io/github/actions/workflow/status/visus-io/magento2-module-admin-sso-login/static-analysis.yml?style=for-the-badge&logo=github&label=static%20analysis)](https://github.com/visus-io/magento2-module-admin-sso-login/actions/workflows/static-analysis.yml)

![PHP Version](https://img.shields.io/packagist/dependency-v/visus/module-admin-sso-login/php?style=for-the-badge)
![Magento Version](https://img.shields.io/badge/magento-2.4.8%2B-orange?style=for-the-badge)
[![Packagist](https://img.shields.io/packagist/v/visus/module-admin-sso-login?style=for-the-badge&logo=packagist&logoColor=white&label=stable)](https://packagist.org/packages/visus/module-admin-sso-login)
![Downloads](https://img.shields.io/packagist/dt/visus/module-admin-sso-login?style=for-the-badge&logo=packagist&logoColor=white&color=8)
![License](https://img.shields.io/badge/license-mit-green?style=for-the-badge)
[![Documentation](https://img.shields.io/badge/docs-m2--admin--sso--login.projects.visus.io-blue?style=for-the-badge&logo=readthedocs&logoColor=white)](https://m2-admin-sso-login.projects.visus.io/)

The Visus Admin SSO Login module (`Visus_AdminSsoLogin`) adds SAML 2.0 single sign-on (SSO) to the Magento admin. An identity provider (IdP), such as Microsoft Entra ID or Okta, authenticates the admin users. Magento is the service provider (SP).

For the full documentation, go to [m2-admin-sso-login.projects.visus.io](https://m2-admin-sso-login.projects.visus.io/).

<details>
<summary>Table of Contents</summary>

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Supported Identity Providers](#supported-identity-providers)
- [Documentation](#documentation)
- [Removal](#removal)
- [Contributing](#contributing)
- [License](#license)

</details>

## Features

- **Multiple identity providers**: Connect more than one IdP. Each identity provider has its own SP entity ID and its own ACS URL.
- **Domain routing**: Admin users with an email address of a verified domain must sign in through the identity provider of that domain. A DNS TXT record proves the ownership of each domain.
- **Strict response validation**: The module checks the signature, the issuer, the audience, the destination and the validity period of each SAML response. It also refuses an assertion that it accepted before.
- **Service provider keys**: Magento signs authentication requests and decrypts encrypted assertions with its own keys. You can rotate the keys. The module sends an email before a certificate expires.
- **User provisioning**: The first SSO login links an existing admin user, or creates a new admin user. Attribute mapping and role mapping keep the user data and the role up to date.
- **Two-factor authentication**: A phishing-resistant sign-in at the IdP, such as a passkey or a security key, replaces the 2FA of Magento. All other logins still use the 2FA of Magento.
- **API tokens**: Admin users that SSO manages can get admin API tokens for the REST, SOAP and GraphQL APIs.
- **Logs and auditing**: The module records each login attempt. Database triggers record all changes to identity providers, domains and service provider keys.
- **Extensibility**: Service contracts and events let other modules extend the SSO login.

## Requirements

The badges at the top of this file show the supported PHP and Magento versions. The module operates with Magento Open Source and Adobe Commerce.

Make sure that:

- The admin uses HTTPS.
- The database user of Magento has the `TRIGGER` privilege.

## Installation

1. Go to the root directory of your Magento installation.

2. Add the module with Composer:

   ```sh
   composer require visus/module-admin-sso-login
   ```

3. Enable the module and update the database:

   ```sh
   bin/magento module:enable Visus_AdminSsoLogin
   bin/magento setup:upgrade
   ```

4. In production mode, compile the code and deploy the static content:

   ```sh
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy
   ```

5. Clean the cache:

   ```sh
   bin/magento cache:flush
   ```

To set up your first SSO login, refer to the [Quick start](https://m2-admin-sso-login.projects.visus.io/getting-started/quick-start/).

## Supported Identity Providers

The module operates with all SAML 2.0 identity providers. The documentation has setup instructions for these identity providers:

- [Microsoft Entra ID](https://m2-admin-sso-login.projects.visus.io/identity-providers/entra-id/)
- [Okta](https://m2-admin-sso-login.projects.visus.io/identity-providers/okta/)
- [Google Workspace](https://m2-admin-sso-login.projects.visus.io/identity-providers/google-workspace/)
- [AD FS](https://m2-admin-sso-login.projects.visus.io/identity-providers/ad-fs/)
- [Auth0](https://m2-admin-sso-login.projects.visus.io/identity-providers/auth0/)
- [AWS IAM Identity Center](https://m2-admin-sso-login.projects.visus.io/identity-providers/aws-iam-identity-center/)
- [Keycloak](https://m2-admin-sso-login.projects.visus.io/identity-providers/keycloak/)
- [PingOne](https://m2-admin-sso-login.projects.visus.io/identity-providers/pingone/)
- [Shibboleth](https://m2-admin-sso-login.projects.visus.io/identity-providers/shibboleth/)
- [Other SAML 2.0 identity providers](https://m2-admin-sso-login.projects.visus.io/identity-providers/generic-saml/)

## Documentation

| Section | Content |
| --- | --- |
| [Getting started](https://m2-admin-sso-login.projects.visus.io/getting-started/overview/) | Overview, installation and quick start |
| [Configuration](https://m2-admin-sso-login.projects.visus.io/configuration/identity-providers/) | Identity providers, domains, service provider keys, attribute and role mapping, permissions |
| [Operations](https://m2-admin-sso-login.projects.visus.io/operations/logs-and-auditing/) | Logs, API tokens, two-factor authentication, email templates, troubleshooting |
| [Developer reference](https://m2-admin-sso-login.projects.visus.io/developer/extending/) | Service contracts, events, cron jobs, database schema |

## Removal

> [!CAUTION]
> Admin users that SSO manages do not know their password. After you remove the module, these users cannot sign in until they set a new password. Tell them to use the forgotten password page.

For the removal procedure, refer to [Remove the module](https://m2-admin-sso-login.projects.visus.io/getting-started/installation/#remove-the-module).

## Contributing

To ask a question, use [Discussions](https://github.com/visus-io/magento2-module-admin-sso-login/discussions). To report a problem or to ask for a feature, open an [issue](https://github.com/visus-io/magento2-module-admin-sso-login/issues). To send a change, open a pull request.

Do not report a security vulnerability in a public issue. Follow the instructions in [SECURITY.md](SECURITY.md).

Before you send a change, read [CONTRIBUTING.md](CONTRIBUTING.md). It tells you how to set up the module, run the tests and write commit messages. This project follows the [Conventional Commits](https://www.conventionalcommits.org/) standard.

## License

This module is available under the MIT license. For more information, refer to [LICENSE](LICENSE).
