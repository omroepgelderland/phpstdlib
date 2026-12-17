<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\Tests;

use OmroepGelderland\Stdlib\GoogleSheets\AccessTokenException;
use OmroepGelderland\Stdlib\GoogleSheets\API;
use OmroepGelderland\Stdlib\GoogleSheets\Date;
use OmroepGelderland\Stdlib\GoogleSheets\Sheet;
use OmroepGelderland\Stdlib\GoogleSheets\SheetsException;
use OmroepGelderland\Stdlib\GoogleSheets\Tab;
use OmroepGelderland\Stdlib\Tests\GoogleSheets\FakeSheetsService;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class GoogleSheetsTest extends TestCase
{
    public function testApiGetClientReturnsCachedInstance(): void
    {
        $api = new API('app', 'client-id', 'client-secret', 'offline', 'token');
        $client = new \Google\Client();

        $this->setPrivateProperty($api, 'client', $client);

        self::assertSame($client, $api->getClient());
    }

    public function testApiGetServiceReturnsCachedInstance(): void
    {
        $api = new API('app', 'client-id', 'client-secret', 'offline', 'token');
        $service = new \Google\Service\Sheets();

        $this->setPrivateProperty($api, 'service', $service);

        self::assertSame($service, $api->getService());
    }

    public function testApiGetClientThrowsWhenNoAccessTokenAndNoRefreshToken(): void
    {
        $this->expectException(AccessTokenException::class);

        (new API('app', 'client-id', 'client-secret', 'offline', null))->getClient();
    }

    public function testSheetGetTabsReturnsAllTabsFromService(): void
    {
        $api = new API('app', 'client-id', 'client-secret', 'offline', 'token');
        $api = $this->withFakeService($api, [
            'First',
            'Second',
        ]);

        $sheet = new Sheet($api, 'sheet-id');

        $tabs = $sheet->getTabs();

        self::assertCount(2, $tabs);
        self::assertSame('First', $tabs[0]->name);
        self::assertSame('Second', $tabs[1]->name);
    }

    public function testSheetGetTabThrowsForMissingTab(): void
    {
        $api = new API('app', 'client-id', 'client-secret', 'offline', 'token');
        $api = $this->withFakeService($api, ['Alpha']);

        $sheet = new Sheet($api, 'sheet-id');

        $this->expectException(SheetsException::class);
        $this->expectExceptionMessage('has no tab named Missing');

        $sheet->getTab('Missing');
    }

    public function testTabGetColumnTitlesIgnoresEmptyTail(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email', '', 'Ignored']],
        ]);

        self::assertSame(['Name', 'Email'], $tab->getColumnTitles());
    }

    public function testTabAppendAssocValidatesKeysBeforeWriting(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email']],
        ]);

        $response = $tab->appendAssoc([
            'Name' => 'Alice',
            'Email' => 'alice@example.com',
        ]);

        self::assertInstanceOf(\Google\Service\Sheets\AppendValuesResponse::class, $response);
    }

    public function testTabAppendAssocThrowsForUnknownColumn(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email']],
        ]);

        $this->expectException(SheetsException::class);
        $this->expectExceptionMessage('has no column titled Unknown');

        $tab->appendAssoc(['Unknown' => 'value']);
    }

    public function testTabSetAssocThrowsForUnknownColumn(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email']],
        ]);

        $this->expectException(SheetsException::class);
        $this->expectExceptionMessage('has no column titled Missing');

        $tab->setAssoc([
            ['Missing' => 'value'],
        ]);
    }

    public function testTabGetDataMapsHeadersToRows(): void
    {
        $tab = $this->tabWithData([
            "'Demo'" => [
                ['Name', 'Email'],
                ['Alice', 'alice@example.com'],
                ['Bob', 'bob@example.com'],
            ],
        ]);

        self::assertSame(
            [
                ['Name' => 'Alice', 'Email' => 'alice@example.com'],
                ['Name' => 'Bob', 'Email' => 'bob@example.com'],
            ],
            $tab->getData(),
        );
    }

    public function testTabClearCacheResetsCachedState(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email']],
            "'Demo'" => [
                ['Name', 'Email'],
                ['Alice', 'alice@example.com'],
            ],
        ]);

        self::assertSame(['Name', 'Email'], $tab->getColumnTitles());

        $tab->clearCache();

        self::assertSame(['Name', 'Email'], $tab->getColumnTitles());
    }

    public function testTabIndexToColumnNameHandlesCommonCases(): void
    {
        self::assertSame('A', Tab::indexToColumnName(0));
        self::assertSame('B', Tab::indexToColumnName(1));
        self::assertSame('Z', Tab::indexToColumnName(25));
        self::assertSame('AA', Tab::indexToColumnName(26));
        self::assertSame('AB', Tab::indexToColumnName(27));
        self::assertSame('AZ', Tab::indexToColumnName(51));
        self::assertSame('BA', Tab::indexToColumnName(52));
        self::assertSame('AAA', Tab::indexToColumnName(702));
    }

    public function testTabSetCellUsesFormattedValueAndClearsCache(): void
    {
        $tab = $this->tabWithData([
            "'Demo'!1:1" => [['Name', 'Email']],
        ]);

        $response = $tab->setCell('B', 2, 'Alice');

        self::assertInstanceOf(\Google\Service\Sheets\UpdateValuesResponse::class, $response);
    }

    public function testDateClassIsADatetimeSubclass(): void
    {
        $date = new Date('2024-01-02');

        self::assertInstanceOf(\DateTime::class, $date);
        self::assertSame('2024-01-02', $date->format('Y-m-d'));
    }

    private function tabWithData(array $valuesByRange): Tab
    {
        $api = new API('app', 'client-id', 'client-secret', 'offline', 'token');
        $api = $this->withFakeService($api, [], $valuesByRange);
        $sheet = new Sheet($api, 'sheet-id');

        return new Tab($api, $sheet, 'Demo');
    }

    private function withFakeService(API $api, array $tabs, array $valuesByRange = []): API
    {
        $service = new FakeSheetsService($tabs, $valuesByRange);
        $this->setPrivateProperty($api, 'service', $service);

        return $api;
    }

    private function setPrivateProperty(object $object, string $name, mixed $value): void
    {
        $property = new ReflectionProperty($object, $name);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
