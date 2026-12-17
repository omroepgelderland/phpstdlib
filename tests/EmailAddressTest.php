<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\Tests;

use OmroepGelderland\Stdlib\EmailAddress;
use PHPUnit\Framework\TestCase;

final class EmailAddressTest extends TestCase
{
    public function testConstructorStoresNameAndEmail(): void
    {
        $address = new EmailAddress('Remy Glaser', 'rglaser@gld.nl');

        self::assertSame('Remy Glaser', $address->name);
        self::assertSame('rglaser@gld.nl', $address->email);
    }

    public function testFormatReturnsOnlyEmailWhenNameIsEmpty(): void
    {
        $address = new EmailAddress('', 'rglaser@gld.nl');

        self::assertSame('rglaser@gld.nl', $address->format());
    }

    public function testFormatReturnsNameAndEmailWhenNameIsNotEmpty(): void
    {
        $address = new EmailAddress('Remy Glaser', 'rglaser@gld.nl');

        self::assertSame('Remy Glaser <rglaser@gld.nl>', $address->format());
    }

    public function testCreateAddressListReturnsEmptyStringForEmptyList(): void
    {
        self::assertSame('', EmailAddress::createAddressList([]));
    }

    public function testCreateAddressListWithStringList(): void
    {
        $list = [
            'a@example.com',
            'b@example.com',
        ];

        self::assertSame(
            'a@example.com,b@example.com',
            EmailAddress::createAddressList($list),
        );
    }

    public function testCreateAddressListWithEmailAddressObjects(): void
    {
        $list = [
            new EmailAddress('Remy Glaser', 'rglaser@gld.nl'),
            new EmailAddress('', 'info@example.com'),
        ];

        self::assertSame(
            'Remy Glaser <rglaser@gld.nl>,info@example.com',
            EmailAddress::createAddressList($list),
        );
    }

    public function testCreateAddressListWithMixedStringsAndObjects(): void
    {
        $list = [
            'plain@example.com',
            new EmailAddress('Remy Glaser', 'rglaser@gld.nl'),
            new EmailAddress('', 'info@example.com'),
        ];

        self::assertSame(
            'plain@example.com,Remy Glaser <rglaser@gld.nl>,info@example.com',
            EmailAddress::createAddressList($list),
        );
    }
}
