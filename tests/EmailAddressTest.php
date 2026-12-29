<?php

declare(strict_types=1);

namespace IanFlanagan\PhpEmailAddress\Tests;

use IanFlanagan\PhpEmailAddress\EmailAddress;
use IanFlanagan\PhpEmailAddress\EmailAddressError;
use IanFlanagan\PhpResultType\Failure;
use IanFlanagan\PhpResultType\Success;
use IanFlanagan\PhpValueEquality\Testing\EqualityAssertion;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    public function test_an_address_is_split_at_its_at_sign_into_a_local_part_and_a_domain(): void
    {
        $address = $this->parsed('ian@example.com');

        $this->assertSame('ian', $address->localPart);
        $this->assertSame('example.com', $address->domain);
    }

    public function test_the_text_of_an_address_is_its_local_part_an_at_sign_and_its_domain(): void
    {
        $this->assertSame('ian@example.com', $this->parsed('ian@example.com')->text());
        $this->assertSame('Ian@example.com', $this->parsed('Ian@EXAMPLE.com')->text());
    }

    public function test_the_local_part_keeps_the_case_it_was_typed_in(): void
    {
        $this->assertSame('Ian.Flanagan', $this->parsed('Ian.Flanagan@example.com')->localPart);
    }

    public function test_the_local_part_may_hold_dots_between_its_atoms_and_every_printable_ascii_character_the_standard_allows_in_one(): void
    {
        $this->assertSame('ian.flanagan+news', $this->parsed('ian.flanagan+news@example.com')->localPart);
        $this->assertSame("!#$%&'*+/=?^_`{|}~-", $this->parsed("!#$%&'*+/=?^_`{|}~-@example.com")->localPart);
        $this->assertSame('0123456789', $this->parsed('0123456789@example.com')->localPart);
    }

    public function test_the_local_part_may_hold_letters_of_any_script(): void
    {
        $this->assertSame('用户', $this->parsed('用户@example.com')->localPart);
        $this->assertSame('δοκιμή', $this->parsed('δοκιμή@example.com')->localPart);
        $this->assertSame('josé.núñez', $this->parsed('josé.núñez@example.com')->localPart);
    }

    public function test_the_local_part_is_normalised_to_nfc(): void
    {
        $this->assertSame("jos\u{00E9}", $this->parsed("jose\u{0301}@example.com")->localPart);
        $this->assertSame("jos\u{00E9}", $this->parsed("jos\u{00E9}@example.com")->localPart);
    }

    public function test_the_domain_is_normalised_to_lower_case(): void
    {
        $this->assertSame('example.com', $this->parsed('ian@Example.COM')->domain);
    }

    public function test_a_domain_in_another_script_is_normalised_to_its_ascii_form(): void
    {
        $this->assertSame('xn--mnchen-3ya.de', $this->parsed('ian@münchen.de')->domain);
        $this->assertSame('xn--mnchen-3ya.de', $this->parsed('ian@MÜNCHEN.de')->domain);
        $this->assertSame('xn--mnchen-3ya.de', $this->parsed("ian@mu\u{0308}nchen.de")->domain);
        $this->assertSame('xn--fsqu00a.xn--fiqs8s', $this->parsed('用户@例子.中国')->domain);
        $this->assertSame('xn--strae-oqa.de', $this->parsed('ian@straße.de')->domain);
    }

    public function test_a_domain_already_in_its_ascii_form_is_kept(): void
    {
        $this->assertSame('xn--mnchen-3ya.de', $this->parsed('ian@xn--mnchen-3ya.de')->domain);
        $this->assertSame('xn--mnchen-3ya.de', $this->parsed('ian@XN--MNCHEN-3YA.de')->domain);
        $this->assertSame('a-b.example.co.uk', $this->parsed('ian@a-b.example.co.uk')->domain);
        $this->assertSame('1.example.com', $this->parsed('ian@1.example.com')->domain);
    }

    public function test_two_spellings_of_one_address_parse_to_equal_values(): void
    {
        EqualityAssertion::assertEqual($this->parsed('ian@example.com'), $this->parsed('ian@EXAMPLE.com'));
        EqualityAssertion::assertEqual($this->parsed('ian@xn--mnchen-3ya.de'), $this->parsed('ian@münchen.de'));
        EqualityAssertion::assertEqual(
            expected: $this->parsed("jos\u{00E9}@example.com"),
            actual: $this->parsed("jose\u{0301}@example.com"),
        );
    }

    public function test_the_longest_local_part_and_the_longest_address_are_accepted(): void
    {
        $longestLocalPart = str_repeat(string: 'a', times: 64);
        $domainOf189Bytes = str_repeat(
            string: str_repeat(string: 'b', times: 62) . '.',
            times: 2,
        ) . str_repeat(string: 'c', times: 59) . '.com';

        $this->assertSame($longestLocalPart, $this->parsed($longestLocalPart . '@example.com')->localPart);
        $this->assertSame(254, strlen($this->parsed($longestLocalPart . '@' . $domainOf189Bytes)->text()));
    }

    public function test_text_with_no_at_sign_is_rejected(): void
    {
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::MissingAt), EmailAddress::parse(''));
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::MissingAt), EmailAddress::parse('ian'));
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::MissingAt), EmailAddress::parse('example.com'));
    }

    public function test_text_that_is_not_utf8_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::InvalidEncoding),
            actual: EmailAddress::parse("ia\xFFn@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::InvalidEncoding),
            actual: EmailAddress::parse("ian@exa\xC3mple.com"),
        );
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::InvalidEncoding), EmailAddress::parse("\xFF"));
    }

    public function test_an_empty_local_part_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartEmpty),
            actual: EmailAddress::parse('@example.com'),
        );
    }

    public function test_a_local_part_over_64_bytes_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartTooLong),
            actual: EmailAddress::parse(str_repeat(string: 'a', times: 65) . '@example.com'),
        );
        // 22 letters of three bytes each: 66 bytes.
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartTooLong),
            actual: EmailAddress::parse(str_repeat(string: '用', times: 22) . '@example.com'),
        );
    }

    public function test_a_local_part_with_a_dot_at_either_end_or_two_dots_together_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('.ian@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian.@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian..flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('.@example.com'),
        );
    }

    public function test_a_local_part_with_an_ascii_character_outside_the_allowed_set_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian@home@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('"ian"@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian(work)@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian,flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('<ian>@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian\\flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian:flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian;flanagan@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian[1]@example.com'),
        );
    }

    public function test_a_local_part_with_a_space_or_a_control_character_at_either_end_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse(' ian@example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse('ian @example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ian\n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("\nian@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ian\r\n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("\tian@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("\0ian@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ian\x7F@example.com"),
        );
    }

    public function test_a_local_part_with_a_control_a_space_or_a_separator_beyond_ascii_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{0080}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{0085}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{009F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{00A0}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1680}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2000}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2028}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2029}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{202F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{205F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{3000}n@example.com"),
        );
    }

    public function test_a_local_part_with_a_character_that_shows_nothing_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{00AD}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{034F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{115F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1160}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{17B4}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{17B5}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{180B}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{180F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{200B}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{200D}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2060}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{206F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2800}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{3164}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FE00}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FE0F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FEFF}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FFA0}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1BCA0}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1BCA3}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1D173}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{1D17A}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{E0001}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{E0FFF}n@example.com"),
        );
    }

    public function test_a_local_part_with_a_character_that_changes_the_direction_of_text_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{061C}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{200E}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{200F}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{202A}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{202E}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2066}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{2069}n@example.com"),
        );
    }

    public function test_a_local_part_with_a_private_use_or_a_placeholder_character_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{E000}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{F8FF}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FFF0}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FFFC}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FFFD}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{FFFF}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{F0000}n@example.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::LocalPartInvalid),
            actual: EmailAddress::parse("ia\u{10FFFF}n@example.com"),
        );
    }

    public function test_the_characters_on_either_side_of_each_rejected_range_are_accepted(): void
    {
        $this->assertSame("ia\u{00A1}n", $this->parsed("ia\u{00A1}n@example.com")->localPart);
        $this->assertSame("ia\u{00AC}n", $this->parsed("ia\u{00AC}n@example.com")->localPart);
        $this->assertSame("ia\u{00AE}n", $this->parsed("ia\u{00AE}n@example.com")->localPart);
        $this->assertSame("ia\u{1FFE}n", $this->parsed("ia\u{1FFE}n@example.com")->localPart);
        $this->assertSame("ia\u{2010}n", $this->parsed("ia\u{2010}n@example.com")->localPart);
        $this->assertSame("ia\u{2027}n", $this->parsed("ia\u{2027}n@example.com")->localPart);
        $this->assertSame("ia\u{2030}n", $this->parsed("ia\u{2030}n@example.com")->localPart);
        $this->assertSame("ia\u{205E}n", $this->parsed("ia\u{205E}n@example.com")->localPart);
        $this->assertSame("ia\u{2070}n", $this->parsed("ia\u{2070}n@example.com")->localPart);
        $this->assertSame("ia\u{3001}n", $this->parsed("ia\u{3001}n@example.com")->localPart);
        $this->assertSame("ia\u{D7FF}n", $this->parsed("ia\u{D7FF}n@example.com")->localPart);
        $this->assertSame("ia\u{FDFF}n", $this->parsed("ia\u{FDFF}n@example.com")->localPart);
        $this->assertSame("ia\u{FE10}n", $this->parsed("ia\u{FE10}n@example.com")->localPart);
        $this->assertSame("ia\u{FFEF}n", $this->parsed("ia\u{FFEF}n@example.com")->localPart);
        $this->assertSame("ia\u{10000}n", $this->parsed("ia\u{10000}n@example.com")->localPart);
        $this->assertSame("ia\u{1F600}n", $this->parsed("ia\u{1F600}n@example.com")->localPart);
        $this->assertSame("ia\u{E1000}n", $this->parsed("ia\u{E1000}n@example.com")->localPart);
        $this->assertSame("ia\u{EFFFD}n", $this->parsed("ia\u{EFFFD}n@example.com")->localPart);
    }

    public function test_an_empty_domain_is_rejected(): void
    {
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::DomainEmpty), EmailAddress::parse('ian@'));
    }

    public function test_a_domain_of_one_label_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainNotFullyQualified),
            actual: EmailAddress::parse('ian@localhost'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainNotFullyQualified),
            actual: EmailAddress::parse('ian@com'),
        );
    }

    public function test_a_domain_with_an_empty_label_or_a_dot_at_either_end_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example..com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@.example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com.'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com...'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com。'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@localhost.'),
        );
        EqualityAssertion::assertEqual(Failure::of(EmailAddressError::DomainInvalid), EmailAddress::parse('ian@.'));
    }

    public function test_a_domain_with_a_character_no_host_name_holds_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@ex_ample.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@exam ple.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse("ian@exa\n.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse("ian@example.com\n"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com '),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse("ian@example.com\0"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com/path'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.com:25'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@[192.168.0.1]'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@[IPv6:2001:db8::1]'),
        );
    }

    public function test_a_domain_with_a_label_that_starts_or_ends_with_a_hyphen_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@-example.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example-.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.-com'),
        );
    }

    public function test_a_domain_whose_last_label_is_all_digits_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@127.0.0.1'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@example.123'),
        );
    }

    public function test_a_domain_whose_last_label_holds_a_letter_among_digits_is_accepted(): void
    {
        $this->assertSame('example.a1', $this->parsed('ian@example.a1')->domain);
    }

    public function test_a_domain_with_a_label_over_63_bytes_or_over_253_bytes_in_all_is_rejected(): void
    {
        $domainOf254Bytes = str_repeat(
            string: str_repeat(string: 'b', times: 62) . '.',
            times: 3,
        ) . str_repeat(string: 'c', times: 61) . '.com';

        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@' . str_repeat(string: 'b', times: 64) . '.com'),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('i@' . $domainOf254Bytes),
        );
    }

    public function test_a_domain_whose_ascii_form_does_not_decode_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse('ian@xn--zzzzzz.de'),
        );
    }

    public function test_a_domain_that_mixes_directions_of_text_in_one_label_or_holds_a_joiner_out_of_place_is_rejected(): void
    {
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse("ian@a\u{05D0}1.com"),
        );
        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::DomainInvalid),
            actual: EmailAddress::parse("ian@\u{200D}a.com"),
        );
    }

    public function test_an_address_over_254_bytes_is_rejected(): void
    {
        $domainOf190Bytes = str_repeat(
            string: str_repeat(string: 'b', times: 62) . '.',
            times: 2,
        ) . str_repeat(string: 'c', times: 60) . '.com';

        EqualityAssertion::assertEqual(
            expected: Failure::of(EmailAddressError::TooLong),
            actual: EmailAddress::parse(str_repeat(string: 'a', times: 64) . '@' . $domainOf190Bytes),
        );
    }

    private function parsed(string $text): EmailAddress
    {
        $address = EmailAddress::parse($text);
        if (! $address instanceof Success) {
            $this->fail('Expected an address.');
        }

        return $address->value;
    }
}
