<?php

declare(strict_types=1);

namespace gldstdlib\tests;

use gldstdlib\DB;
use gldstdlib\exception\NullException;
use gldstdlib\exception\SQLNoResultException;
use Medoo\Medoo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DBTest extends TestCase
{
    private function getMockDb(MockObject $mock_medoo): MockObject
    {
        $mock_db = $this->getMockBuilder(DB::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_db'])
            ->getMock();
        $mock_db->method('get_db')->willReturn($mock_medoo);
        return $mock_db;
    }

    public function testSelectSingle(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn('foo');
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $actual = $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
        );
        $this->assertEquals('foo', $actual);
    }

    public function testSelectSingleJoin(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn('foo');
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $actual = $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [
                '[>]account' => ['author_id' => 'user_id'],
            ],
        );
        $this->assertEquals('foo', $actual);
    }

    public function testSelectSingleNull(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $actual = $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
        );
        $this->assertNull($actual);
    }

    public function testSelectSingleNullJoin(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $actual = $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [
                '[>]account' => ['author_id' => 'user_id'],
            ],
        );
        $this->assertNull($actual);
    }

    public function testSelectSingleNullException(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $this->expectException(NullException::class);
        $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [],
            false,
        );
    }

    public function testSelectSingleNullExceptionJoin(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(true);
        $mock_db = $this->getMockDb($mock_medoo);

        $this->expectException(NullException::class);
        $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [
                '[>]account' => ['author_id' => 'user_id'],
            ],
            false,
        );
    }

    public function testSelectSingleNoresult(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(false);
        $mock_db = $this->getMockDb($mock_medoo);

        $this->expectException(SQLNoResultException::class);
        $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [],
            false,
        );
    }

    public function testSelectSingleNoresultJoin(): void
    {
        $mock_medoo = $this->createMock(Medoo::class);
        $mock_medoo->method('get')->willReturn(null);
        $mock_medoo->method('has')->willReturn(false);
        $mock_db = $this->getMockDb($mock_medoo);

        $this->expectException(SQLNoResultException::class);
        $mock_db->selectSingle(
            'table',
            'column',
            [
                'id' => 1,
            ],
            [
                '[>]account' => ['author_id' => 'user_id'],
            ],
            false,
        );
    }
}
