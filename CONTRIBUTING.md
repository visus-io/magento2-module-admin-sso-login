# Contributing to Visus Admin SSO Login

This document tells you how to report problems, suggest features and send changes to the Visus Admin SSO Login module.

## Table of Contents

- [Code of Conduct](#code-of-conduct)
- [Questions, Bugs and Features](#questions-bugs-and-features)
- [Getting Started](#getting-started)
- [Testing](#testing)
- [Code Style](#code-style)
- [Commit Messages](#commit-messages)
- [Developer Certificate of Origin](#developer-certificate-of-origin)
- [Submitting a Pull Request](#submitting-a-pull-request)
- [License](#license)

## Code of Conduct

This project follows the [Contributor Covenant Code of Conduct](CODE_OF_CONDUCT.md). When you take part in this project, you agree to obey its rules.

## Questions, Bugs and Features

- **Security vulnerabilities:** Do not open a public issue. Follow the instructions in [SECURITY.md](SECURITY.md).
- **Questions:** Use [Discussions](https://github.com/visus-io/magento2-module-admin-sso-login/discussions).
- **Bugs:** Search the [existing issues](https://github.com/visus-io/magento2-module-admin-sso-login/issues) first. Then use the [bug report](https://github.com/visus-io/magento2-module-admin-sso-login/issues/new/choose) form.
- **Features:** Open a [feature request](https://github.com/visus-io/magento2-module-admin-sso-login/issues/new/choose) before you write code. We can then agree on the design before you start. We can close a large pull request that has no related issue.

Do not put secrets or personal data in an issue or a pull request. This includes private keys, certificates, SAML responses, email addresses and host names.

## Getting Started

### Prerequisites

- A Magento Open Source 2.4.8 (or later) installation in developer mode
- PHP 8.4 or 8.5
- Composer and Git
- MariaDB, OpenSearch and RabbitMQ, for the integration tests
- Node.js, for ESLint
- Optional: a test tenant of a SAML 2.0 identity provider, for manual tests

### Install the Module From Source

1. Fork the repository on GitHub.

2. Clone your fork into the `app/code` directory of your Magento installation:

   ```sh
   git clone https://github.com/YOUR_USERNAME/magento2-module-admin-sso-login.git app/code/Visus/AdminSsoLogin
   ```

3. Enable the module and update the database:

   ```sh
   bin/magento module:enable Visus_AdminSsoLogin
   bin/magento setup:upgrade
   ```

4. Compile the code:

   ```sh
   bin/magento setup:di:compile
   ```

> [!IMPORTANT]
> When `generated/metadata` exists, Magento ignores changes to `di.xml`, even in developer mode. The integration tests also read the compiled configuration. Run `bin/magento setup:di:compile` after you change `di.xml`, a plugin, a virtual type or a controller.

## Testing

CI runs all tests on these two combinations. Your tests must pass on both:

| Magento | PHP | PHPUnit |
| --- | --- | --- |
| 2.4.8-p5 | 8.4 | 10 |
| 2.4.9 | 8.5 | 12 |

### Run the Unit Tests

Run this command from the `dev/tests/unit` directory of Magento:

```sh
../../../vendor/bin/phpunit -c phpunit.xml.dist ../../../app/code/Visus/AdminSsoLogin/Test/Unit
```

### Run the Integration Tests

1. Go to the `dev/tests/integration` directory of Magento.

2. Copy `etc/install-config-mysql.php.dist` to `etc/install-config-mysql.php`. Then enter the connection data of your database, OpenSearch and RabbitMQ.

3. Run the tests:

   ```sh
   ../../../vendor/bin/phpunit -c phpunit.xml.dist ../../../app/code/Visus/AdminSsoLogin/Test/Integration
   ```

The full run takes approximately 2 to 3 minutes. If a run takes much longer, make sure that `app/code/Magento` has no `TestModule*` directories. An interrupted run can leave these directories. They break `setup:di:compile`.

### Test Rules

- Use integration tests for controllers, UI components and services. Add a unit test only for logic that an integration test cannot easily reach.
- Do not add unit tests for behavior that integration tests already cover.
- Use `createStub()` for a test double. Use `createMock()` only when the test calls `expects()` or `with()`. PHPUnit 12 shows a notice for a mock that has no expectations.
- Do not use `MockBuilder::addMethods()`. PHPUnit 12 does not have this method.
- Test the failure cases and the success cases.

## Code Style

### Run the Checks

CI runs these checks. Run them before you push.

**PHP_CodeSniffer**, from the module directory. You must install [magento/magento-coding-standard](https://github.com/magento/magento-coding-standard) first. Only errors cause a failure:

```sh
vendor/bin/phpcs --standard=Magento2 --runtime-set testVersion 8.4- --runtime-set ignore_warnings_on_exit 1 .
```

**PHPStan 2**, from the Magento root directory. The PHPStan version that Magento supplies cannot read PHP 8.4 syntax. Install PHPStan 2 separately:

```sh
phpstan analyse -c app/code/Visus/AdminSsoLogin/phpstan.neon.dist
```

**ESLint**, from the module directory, with the configuration of the Magento coding standard:

```sh
eslint -c /path/to/magento-coding-standard/eslint/eslint.config.mjs view
```

### Rules

- Add `declare(strict_types=1);` to each PHP file.
- Declare all parameter types, property types and return types.
- Do not use `final`. The Magento2 coding standard does not allow it.
- Use `readonly class` for value objects. PHP_CodeSniffer shows a `PHPCompatibility.Classes.NewReadonlyClasses` error for these classes. This error is expected, because the module needs PHP 8.4 or later. Do not use `readonly class` in these two cases:
  - Magento generates an interceptor for the class. This applies to all controllers.
  - A unit test makes a mock of the class.

  In these cases, use `private readonly` properties and add `@noinspection PhpClassCanBeReadonlyInspection` to the class docblock.
- Do not give an injected constructor parameter a default value such as `new Foo()`. Compiled DI cannot load this value, and all `bin/magento` commands then fail.
- Add each new text string to `i18n/en_US.csv`.
- When you change `etc/db_schema.xml`, update `etc/db_schema_whitelist.json`.

## Commit Messages

This project uses [Conventional Commits](https://www.conventionalcommits.org/):

```
<type>(<scope>): <description>
```

- Use one of these types: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore` or `revert`.
- The scope is optional. Use the affected area, for example `domains` or `events`.
- Start the description with a lowercase letter.

Examples:

```
feat(domains): add ownership verification checks
fix: identity checks for mass sso actions
refactor: limit Model to persistence classes
```

The pull request title must also use this format. CI rejects a pull request with an incorrect title. If the pull request has only one commit, the commit message must be the same as the title.

## Developer Certificate of Origin

Each commit must have a [Developer Certificate of Origin (DCO)](https://developercertificate.org/) sign-off. The sign-off certifies that you wrote the change, or that you have the right to send it under the license of this project.

To add the sign-off, use the `-s` option of `git commit`:

```sh
git commit -s -m "fix(domains): refuse an empty TXT record"
```

Git adds this line to the commit message:

```
Signed-off-by: Your Name <your@email.com>
```

The name and the email address come from your Git configuration. The DCO check blocks a pull request that has a commit with no sign-off.

To add a sign-off to the commits that you already made on your branch, do this command. Then push the branch again with `--force-with-lease`:

```sh
git rebase --signoff main
```

To add the signature and the sign-off to these commits in one step, use `git rebase --exec "git commit --amend --no-edit -S -s" main`.

### Signed Commits

Each commit must also have a signature from a GPG key or an SSH key. A signature proves that the commit comes from you. GitHub then shows the commit as **Verified**. The `main` branch does not accept a commit that has no signature.

A signature is not a replacement for the DCO sign-off. Each commit must have both.

To set up a signature, follow the GitHub instructions to [sign commits](https://docs.github.com/en/authentication/managing-commit-signature-verification/signing-commits). Then use the `-S` option (uppercase) together with the `-s` option (lowercase):

```sh
git commit -S -s -m "fix(domains): refuse an empty TXT record"
```

To sign all commits automatically, do this command:

```sh
git config --global commit.gpgsign true
```

## Submitting a Pull Request

1. Make a branch from `main`. Give it a short name, for example `fix/spkey-rotation`.
2. Make your changes. Follow the [Code Style](#code-style) rules.
3. Add or update the tests.
4. Run the tests and the code style checks.
5. Commit with a [DCO sign-off and a signature](#developer-certificate-of-origin).
6. Push the branch to your fork. Then open a pull request against `main`.
7. Complete the pull request template.

Make one logical change in each pull request. If your work has more than one subject, send more than one pull request.

The documentation is in a different repository. If your change needs a documentation update, tell us the page in the pull request.

## License

When you send a contribution, you agree that it is available under the [MIT License](LICENSE) of this project.
