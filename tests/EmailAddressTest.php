<?php

declare(strict_types=1);

namespace gldstdlib\tests;

use gldstdlib\EmailAddress;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    public function testConstructorStoresNameAndEmail(): void
    {
        $adres = new EmailAddress('Remy Glaser', 'rglaser@gld.nl');

        self::assertSame('Remy Glaser', $adres->name);
        self::assertSame('rglaser@gld.nl', $adres->email);
    }

    public function testFormatReturnsOnlyEmailWhenNameIsEmpty(): void
    {
        $adres = new EmailAddress('', 'rglaser@gld.nl');

        self::assertSame('rglaser@gld.nl', $adres->format());
    }

    public function testFormatReturnsNameAndEmailWhenNameIsNotEmpty(): void
    {
        $adres = new EmailAddress('Remy Glaser', 'rglaser@gld.nl');

        self::assertSame('Remy Glaser <rglaser@gld.nl>', $adres->format());
    }

    public function testCreateAddressListReturnsEmptyStringForEmptyList(): void
    {
        self::assertSame('', EmailAddress::createAddressList([]));
    }

    public function testCreateAddressListWithStringList(): void
    {
        $lijst = [
            'a@example.com',
            'b@example.com',
        ];

        self::assertSame(
            'a@example.com,b@example.com',
            EmailAddress::createAddressList($lijst),
        );
    }

    public function testCreateAddressListWithEmailAddressObjects(): void
    {
        $lijst = [
            new EmailAddress('Remy Glaser', 'rglaser@gld.nl'),
            new EmailAddress('', 'info@example.com'),
        ];

        self::assertSame(
            'Remy Glaser <rglaser@gld.nl>,info@example.com',
            EmailAddress::createAddressList($lijst),
        );
    }

    public function testCreateAddressListWithMixedStringsAndObjects(): void
    {
        $lijst = [
            'plain@example.com',
            new EmailAddress('Remy Glaser', 'rglaser@gld.nl'),
            new EmailAddress('', 'info@example.com'),
        ];

        self::assertSame(
            'plain@example.com,Remy Glaser <rglaser@gld.nl>,info@example.com',
            EmailAddress::createAddressList($lijst),
        );
    }
}
