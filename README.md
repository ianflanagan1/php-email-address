# php-email-address

An email address value, `EmailAddress::parse($text)`, which returns the address, or a [php-result-object](https://github.com/ianflanagan1/php-result-object) `Failure` holding an `EmailAddressError`. It is the value object to copy when writing another.

## Email addresses

`EmailAddress::parse()` turns text into an address, or says why it holds none:

```php
use IanFlanagan\PhpEmailAddress\Core\EmailAddress;
use IanFlanagan\PhpResultObject\Core\Results;

$result = EmailAddress::parse('Ian.Flanagan@Example.COM');
if (! Results::isSuccess($result)) {
    // $result->error: EmailAddressError::MissingAt, ::LocalPartInvalid, ::DomainNotFullyQualified, ...
}

$address = $result->value;
$address->localPart; // 'Ian.Flanagan'
$address->domain;    // 'example.com'
$address->text();    // 'Ian.Flanagan@example.com'
```

It accepts the addresses people type into a form, in any script:

- The local part is atoms joined by single dots, of at most 64 bytes. An atom holds letters, digits and ``!#$%&'*+/=?^_`{|}~-``, and any character beyond ASCII but those that show nothing, show as a space or change the direction of the text around them: `用户` is a local part, and one holding a zero-width space is not.
- The domain is a host name of two labels or more, of letters, digits and hyphens, whose last label isn't all digits. A label in another script is accepted and held in its ASCII form: `münchen.de` is held as `xn--mnchen-3ya.de`.
- The address is at most 254 bytes.

It rejects what the standards allow and people don't use: a quoted local part (`"ian"@example.com`), a comment, an IP address for a domain (`ian@[192.168.0.1]`), a domain of one label (`ian@localhost`) and a dot that ends the domain. It rejects text with anything around the address too, a space or a newline included, so a caller that reads a form field trims it first.

`parse()` normalises, so that two spellings of one address are equal values under `Equality::equal()`: the local part to NFC, and the domain to lower case and to its ASCII form. It keeps the local part's case, which the standards leave to the mail server: `Ian@example.com` and `ian@example.com` are two values. Whether they are one mailbox, and what a `+tag` in a local part means, are questions for a project's decision code, each a function with its own name.

An address with a local part beyond ASCII reaches only a mail server that supports SMTPUTF8.

The domain's conversion (UTS #46, with only letters, digits and hyphens in a label) is the `intl` extension's `idn_to_ascii()`, and the local part's NFC its `Normalizer`, so the package requires `ext-intl`. Both use the machine's ICU library, so a character newer than that library's Unicode version can be refused, or converted differently, on one machine and not another; within one run the answer never changes. Symfony's polyfills for both are left out, and `composer.json` replaces `symfony/polyfill-intl-normalizer` so that no dev tool installs it either, because its `Normalizer` caches its tables in static properties, which would make every call that reaches it impure.

## Development

The tools, their settings and the tasks come from php-preset-ianf-strict-2, which `composer.json` requires; PHP and Composer come from the project's devbox. Until the preset is published, `composer.json` names its local checkout, `$HOME/projects/php/presets/php-preset-ianf-strict-2`, in a path repository.

Run `devbox run -- task setup` once after cloning: it installs the dependencies and turns on the git pre-commit hook in `.githooks/`. Before each commit the hook runs `task pre-commit`, which applies Rector and Pint, then runs `composer validate`, `php-ianf-strict-baseline verify`, PHPStan, deptrac, `composer audit` and the unit tests, and adds the fixers' changes to the commit. Stage everything first (`git add -A`): the hook refuses a commit that leaves changes unstaged or files untracked. `devbox run -- task check` is CI's version: it changes nothing, fails where a fixer would change a file, and runs the integration and mutation tests too. `devbox run -- task --list` lists the rest.

To run parallel Claude Code sessions, each in its own worktree, start each with `task agent:start` from the repository root. That needs the agent-worktrees repository checked out at `~/projects/go/agent-worktrees`; the other tasks work without it.
