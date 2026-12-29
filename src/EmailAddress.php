<?php

declare(strict_types=1);

namespace IanFlanagan\PhpEmailAddress;

use IanFlanagan\PhpResultType\Failure;
use IanFlanagan\PhpResultType\Success;
use IanFlanagan\PhpResultType\Value;
use Normalizer;

/**
 * An email address of the kind a person types into a form: a local part of atoms joined by dots,
 * in any script, and a domain that is a host name of two labels or more. It has no quoted local
 * part, no comment and no IP address in place of a domain, which the standards allow and people
 * don't use.
 *
 * Two spellings of one address parse to equal values, since parse() normalises both parts: the
 * local part to NFC, and the domain to its lower-case ASCII form. The local part keeps its case,
 * which the standards leave to the mail server that holds the mailbox. Whether two addresses
 * differing only in that case are one mailbox is a question for decision code, not for equality.
 */
final readonly class EmailAddress implements Value
{
    private const int LOCAL_PART_MAX_BYTES = 64;

    private const int MAX_BYTES = 254;

    /** The ASCII characters an atom may hold: RFC 5322's atext. */
    private const string ATOM_ASCII = 'A-Za-z0-9!#$%&\'*+\/=?^_`{|}~-';

    /**
     * What an atom may not hold: the rest of ASCII, and beyond it every character that shows
     * nothing, shows as a space or changes how the text around it is shown, so that no two
     * addresses that look the same differ. In order: the C1 controls and the no-break space; the
     * soft hyphen; the combining grapheme joiner; the Arabic letter mark; the Hangul fillers; the
     * Ogham space; the Khmer inherent vowels; the Mongolian variation selectors and vowel
     * separator; the spaces, zero-width characters and direction marks; the line and paragraph
     * separators, direction embeddings and overrides and the narrow no-break space; the
     * mathematical space, word joiner, invisible operators and direction isolates; the blank
     * Braille pattern; the ideographic space; the Hangul filler; the private use area; the
     * variation selectors; the byte order mark; the halfwidth Hangul filler; the specials, the
     * replacement character among them; the shorthand format controls; the musical format
     * controls; the tags and the variation selectors supplement; and the private use planes.
     */
    private const string ATOM_REJECTED = '\x{0}-\x{A0}\x{AD}\x{34F}\x{61C}\x{115F}\x{1160}\x{1680}\x{17B4}\x{17B5}'
        . '\x{180B}-\x{180F}\x{2000}-\x{200F}\x{2028}-\x{202F}\x{205F}-\x{206F}\x{2800}\x{3000}\x{3164}'
        . '\x{E000}-\x{F8FF}\x{FE00}-\x{FE0F}\x{FEFF}\x{FFA0}\x{FFF0}-\x{FFFF}\x{1BCA0}-\x{1BCA3}'
        . '\x{1D173}-\x{1D17A}\x{E0000}-\x{E0FFF}\x{F0000}-\x{10FFFF}';

    private const string ATOM = '(?:[' . self::ATOM_ASCII . ']|[^' . self::ATOM_REJECTED . '])+';

    /** Atoms joined by single dots. It ends with \z, since $ also matches before a last newline. */
    private const string LOCAL_PART = '/\A' . self::ATOM . '(?:\.' . self::ATOM . ')*\z/u';

    /** A last label that is empty, as after a dot that ends the domain, or all digits. */
    private const string NO_TOP_LEVEL_DOMAIN = '/\A[0-9]*\z/';

    /**
     * UTS #46 as host names need it: only letters, digits and hyphens in a label, no mixing of
     * directions within one, joiners only where a script uses them, and ß and ς kept as they are.
     */
    private const int DOMAIN_OPTIONS = IDNA_USE_STD3_RULES
        | IDNA_CHECK_BIDI
        | IDNA_CHECK_CONTEXTJ
        | IDNA_NONTRANSITIONAL_TO_ASCII;

    /**
     * @param  string  $localPart  What comes before the @, in NFC and in the case it was typed in:
     *                             "Ian.Flanagan+news", "用户".
     * @param  string  $domain  What comes after it, in lower-case ASCII, with a label in another
     *                          script in its xn-- form: "example.com", "xn--mnchen-3ya.de".
     */
    private function __construct(
        public string $localPart,
        public string $domain,
    ) {
    }

    /**
     * Returns a Success holding the address that the text holds, or a Failure holding why it
     * holds none. The text is the address alone, with nothing around it: a caller that reads a
     * form field trims it first.
     *
     * @return Success<self>|Failure<EmailAddressError>
     */
    public static function parse(string $text): Success|Failure
    {
        if (preg_match('//u', $text) !== 1) {
            return Failure::of(EmailAddressError::InvalidEncoding);
        }

        $at = strrpos($text, '@');
        if ($at === false) {
            return Failure::of(EmailAddressError::MissingAt);
        }

        $localPartResult = self::localPart(substr(
            string: $text,
            offset: 0,
            length: $at,
        ));
        if (! $localPartResult instanceof Success) {
            return $localPartResult;
        }

        $domainResult = self::domain(substr($text, $at + 1));
        if (! $domainResult instanceof Success) {
            return $domainResult;
        }

        if (strlen($localPartResult->value) + 1 + strlen($domainResult->value) > self::MAX_BYTES) {
            return Failure::of(EmailAddressError::TooLong);
        }

        return Success::of(new self($localPartResult->value, $domainResult->value));
    }

    /**
     * The address as it is written: the local part, an @ and the domain.
     */
    public function text(): string
    {
        return $this->localPart . '@' . $this->domain;
    }

    /**
     * @return Success<string>|Failure<EmailAddressError>
     */
    private static function localPart(string $typed): Success|Failure
    {
        if ($typed === '') {
            return Failure::of(EmailAddressError::LocalPartEmpty);
        }

        // It returns false for text that isn't valid UTF-8.
        $normalised = Normalizer::normalize($typed, Normalizer::FORM_C);
        if (! is_string($normalised)) {
            return Failure::of(EmailAddressError::LocalPartInvalid);
        }

        if (strlen($normalised) > self::LOCAL_PART_MAX_BYTES) {
            return Failure::of(EmailAddressError::LocalPartTooLong);
        }

        if (preg_match(self::LOCAL_PART, $normalised) !== 1) {
            return Failure::of(EmailAddressError::LocalPartInvalid);
        }

        return Success::of($normalised);
    }

    /**
     * @return Success<string>|Failure<EmailAddressError>
     */
    private static function domain(string $typed): Success|Failure
    {
        if ($typed === '') {
            return Failure::of(EmailAddressError::DomainEmpty);
        }

        $ascii = idn_to_ascii(
            domain: $typed,
            flags: self::DOMAIN_OPTIONS,
            variant: INTL_IDNA_VARIANT_UTS46,
        );
        if ($ascii === false) {
            return Failure::of(EmailAddressError::DomainInvalid);
        }

        $lastDot = strrpos($ascii, '.');
        if ($lastDot === false) {
            return Failure::of(EmailAddressError::DomainNotFullyQualified);
        }

        if (preg_match(
            pattern: self::NO_TOP_LEVEL_DOMAIN,
            subject: substr($ascii, $lastDot + 1),
        ) === 1) {
            return Failure::of(EmailAddressError::DomainInvalid);
        }

        return Success::of($ascii);
    }
}
