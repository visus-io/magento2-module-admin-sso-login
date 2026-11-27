# Security Policy

## Supported Versions

Only the latest minor release gets security fixes. We do not backport fixes to earlier releases.

| Version | Supported |
| --- | --- |
| 1.0.x | Yes |

## Reporting a Vulnerability

**Do not open a public GitHub issue for a security vulnerability.**

Send an email to [security@projects.visus.io](mailto:security@projects.visus.io). Include this information:

- The module version, the Magento version and the PHP version.
- The identity provider, if it applies.
- A description of the vulnerability.
- The steps to reproduce it, or a proof of concept.
- The possible impact.

Do not send real private keys, certificates, SAML responses or personal data. Use test data.

We reply in **72 hours** or less. The reply confirms that we received the report, and tells you if the report is in scope.

## Coordinated Disclosure

When we accept a report, we do these steps:

1. We confirm the scope and the severity of the vulnerability.
2. We make and test a fix on a private branch.
3. We release a fixed version. If applicable, we ask for a CVE.
4. We tell you before we make the fix public.

Do not disclose the vulnerability for **90 days** after your first report. If you must disclose it earlier, speak to us before you publish.

## Scope

These are security vulnerabilities in this module:

- A bypass of the SAML response validation. Examples are signature bypass, XML signature wrapping, assertion replay, and incorrect issuer, audience, destination or validity checks.
- XML external entity (XXE) attacks or other XML parser attacks.
- A login that bypasses the domain rules. For example, a password login for a user that SSO manages.
- A login that bypasses the two-factor authentication of Magento.
- Privilege escalation through attribute mapping or role mapping.
- A leak of private keys, assertions, API tokens or personal data in logs, error messages or pages.
- A disclosure of which admin accounts exist.
- Cross-site scripting (XSS) or cross-site request forgery (CSRF) in the pages of the module.
- A dependency with a published CVE that has a direct effect on this module.

## Out of Scope

These are **not** security vulnerabilities in this module:

- A bug that has no security impact. Use the [bug report](https://github.com/visus-io/magento2-module-admin-sso-login/issues/new/choose) form.
- A vulnerability in Magento or Adobe Commerce. Report it to [Magento](https://github.com/magento/magento2/security).
- A vulnerability in an identity provider. Report it to the vendor of the identity provider.
- An attack that needs full administrator access to Magento.
- A problem that occurs only in the test code. The test code is not part of a production installation.

## Language

Write all reports in English.

---

*Last updated: 2026-11-27*
