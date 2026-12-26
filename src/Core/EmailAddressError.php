<?php

declare(strict_types=1);

namespace IanFlanagan\PhpEmailAddress\Core;

use IanFlanagan\PhpResultObject\Core\ResultErrorInterface;

/**
 * Why text isn't an email address: what the Failure that EmailAddress::parse() returns holds.
 */
enum EmailAddressError implements ResultErrorInterface
{
    /** The text isn't UTF-8. */
    case InvalidEncoding;

    /** The text has no @. */
    case MissingAt;

    /** Nothing comes before the last @. */
    case LocalPartEmpty;

    /** The local part, normalised, is over 64 bytes. */
    case LocalPartTooLong;

    /**
     * The local part holds a character an address may not, a second @ among them, or has a dot
     * at either end or two together.
     */
    case LocalPartInvalid;

    /** Nothing comes after the last @. */
    case DomainEmpty;

    /** The domain is no host name, or its last label is all digits, as an IP address's is. */
    case DomainInvalid;

    /** The domain is one label, such as localhost. */
    case DomainNotFullyQualified;

    /** The address, normalised, is over 254 bytes. */
    case TooLong;
}
