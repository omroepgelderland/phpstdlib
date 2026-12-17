<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\Tests;

use OmroepGelderland\Stdlib\EmailAddress;
use OmroepGelderland\Stdlib\exception\PhpErrorException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

use function OmroepGelderland\Stdlib\addMailAttachmentData;
use function OmroepGelderland\Stdlib\addMailAttachmentPaths;
use function OmroepGelderland\Stdlib\array_first;
use function OmroepGelderland\Stdlib\array_last;
use function OmroepGelderland\Stdlib\buildMail;
use function OmroepGelderland\Stdlib\createUrlWithQueryString;
use function OmroepGelderland\Stdlib\formatPhoneNumber;
use function OmroepGelderland\Stdlib\fs;
use function OmroepGelderland\Stdlib\getApacheUser;
use function OmroepGelderland\Stdlib\getPosixUser;
use function OmroepGelderland\Stdlib\guzzleGetContents;
use function OmroepGelderland\Stdlib\guzzleGetSize;
use function OmroepGelderland\Stdlib\ns;
use function OmroepGelderland\Stdlib\parsePhoneNumber;
use function OmroepGelderland\Stdlib\pathJoin;
use function OmroepGelderland\Stdlib\replaceFilenameCharacters;
use function OmroepGelderland\Stdlib\rrmdir;
use function OmroepGelderland\Stdlib\sendMail;
use function OmroepGelderland\Stdlib\setApacheACL;
use function OmroepGelderland\Stdlib\splitEmailAddress;

final class FunctionsTest extends TestCase
{
    public function testRrmdir(): void
    {
        \mkdir('/tmp/rrmdirtest/subdir', recursive:true);
        fs(\file_put_contents('/tmp/rrmdirtest/file1.txt', '1'));
        fs(\file_put_contents('/tmp/rrmdirtest/subdir/file2', 'x'));
        rrmdir('/tmp/rrmdirtest');
        $this->assertDirectoryDoesNotExist('/tmp/rrmdirtest');
    }

    public function testPathJoin(): void
    {
        $this->assertEquals(
            '/',
            pathJoin('/'),
        );
        $this->assertEquals(
            'rel1/rel2',
            pathJoin('rel1', 'rel2'),
        );
        $this->assertEquals(
            '/abs1/file',
            pathJoin('/abs1', 'file'),
        );
        $this->assertEquals(
            '/abs1/dir/',
            pathJoin('/abs1', 'dir/'),
        );
        $this->assertEquals(
            '/p1/p1/p2/p2',
            pathJoin('/p1/p1', 'p2/p2'),
        );
        $this->assertEquals(
            'p1/p2',
            pathJoin('p1/', '/p2'),
        );
    }

    public function testCreateUrlWithQueryString(): void
    {
        $this->assertEquals(
            'https://gld.nl?key0=1&key1=woord%20woord&key2=2.3',
            createUrlWithQueryString('https://gld.nl', [
                'key0' => true,
                'key1' => 'woord woord',
                'key2' => 2.3,
                'nullkey' => null,
            ]),
        );
        $this->assertEquals(
            'https://gld.nl',
            createUrlWithQueryString('https://gld.nl', []),
        );
    }

    public function testArrayFirstAndLast(): void
    {
        $values = ['first' => 'Alice', 'second' => 'Bob', 'third' => 'Charlie'];

        self::assertSame('Alice', array_first($values));
        self::assertSame('Charlie', array_last($values));
        self::assertNull(array_first([]));
        self::assertNull(array_last([]));
    }

    public function testGetPosixUserMatchesSystemUser(): void
    {
        self::assertSame(
            \posix_getpwuid(\posix_geteuid())['name'],
            getPosixUser(),
        );
    }

    public function testGetApacheUserReturnsKnownUserOrThrows(): void
    {
        if (\posix_getpwnam('www-data') !== false) {
            self::assertSame('www-data', getApacheUser());
            return;
        }

        if (\posix_getpwnam('apache') !== false) {
            self::assertSame('apache', getApacheUser());
            return;
        }

        $this->expectException(\RuntimeException::class);
        getApacheUser();
    }

    public function testSetApacheAclSetsAclForCurrentAndApacheUsers(): void
    {
        $setfaclPath = [];
        $getfaclPath = [];
        \exec('command -v setfacl 2>/dev/null', $setfaclPath, $setfaclExitCode);
        \exec('command -v getfacl 2>/dev/null', $getfaclPath, $getfaclExitCode);

        if ($setfaclExitCode !== 0 || $getfaclExitCode !== 0) {
            $this->markTestSkipped('setfacl/getfacl is not installed.');
        }

        if (\posix_getpwnam('www-data') === false && \posix_getpwnam('apache') === false) {
            $this->markTestSkipped('No Apache user exists on this system.');
        }

        $dir = \sys_get_temp_dir() . '/phpstdlib-set-apache-acl-' . \bin2hex(\random_bytes(4));
        \mkdir($dir, 0777, true);

        setApacheACL($dir);

        $output = [];
        \exec('getfacl -cp ' . \escapeshellarg($dir), $output, $exitCode);

        self::assertSame(0, $exitCode);

        $acl = \implode("\n", $output);
        self::assertStringContainsString('user:' . getPosixUser() . ':rwx', $acl);
        self::assertStringContainsString('user:' . getApacheUser() . ':rwx', $acl);
        self::assertStringContainsString('default:user:' . getPosixUser() . ':rwx', $acl);
        self::assertStringContainsString('default:user:' . getApacheUser() . ':rwx', $acl);

        rrmdir($dir);
    }

    public function testGuzzleGetContents(): void
    {
        $data = guzzleGetContents('https://postman-echo.com/get?foo=bar');
        $json = fs(\json_decode($data));
        $this->assertEquals(
            'bar',
            $json->args->foo,
        );
    }

    public function testGuzzleGetContentsFail(): void
    {
        $this->expectException(\GuzzleHttp\Exception\RequestException::class);
        guzzleGetContents('fh9w3yr9w3ywhg');
    }

    public function testGuzzleGetContentsHttpError(): void
    {
        $this->expectException(\GuzzleHttp\Exception\ServerException::class);
        $this->expectExceptionCode(500);
        guzzleGetContents('https://postman-echo.com/status/500');
    }

    public function testGuzzleGetSize(): void
    {
        $this->assertEquals(
            422744,
            guzzleGetSize(
                'https://fastly.picsum.photos/id/10/2500/1667.jpg?hmac=J04WWC_ebchx3WwzbM-Z4_KC_LeLBWr5LZMaAkWkF68',
            ),
        );
    }

    public function testGuzzleGetSizeFail(): void
    {
        $this->expectException(\GuzzleHttp\Exception\RequestException::class);
        guzzleGetSize('fh9w3yr9w3ywhg');
    }

    public function tesCurlGetSizeHttpError(): void
    {
        $this->expectException(\GuzzleHttp\Exception\ServerException::class);
        $this->expectExceptionCode(500);
        guzzleGetSize('https://postman-echo.com/status/500');
    }

    public function testParsePhoneNumber(): void
    {
        $this->assertEquals(
            '+31617777777',
            parsePhoneNumber('+31617777777'),
        );
        $this->assertEquals(
            '+31617777777',
            parsePhoneNumber('06 17777777'),
        );
        $this->assertEquals(
            '+31617777777',
            parsePhoneNumber('0617777777'),
        );
        $this->assertEquals(
            '+31617777777',
            parsePhoneNumber('06-17777777'),
        );
        $this->assertEquals(
            '+31617777777',
            parsePhoneNumber('06-17 77 77 77'),
        );
        $this->assertEquals(
            '+31201234567',
            parsePhoneNumber('020 1234567'),
        );
        $this->assertEquals(
            '+31301234567',
            parsePhoneNumber('030-1234567'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('+31 6 12345678'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('+31612345678'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('0031 6 12345678'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('0031-6-12345678'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('+31 (0)6 1234 5678'),
        );
        $this->assertEquals(
            '+31612345678',
            parsePhoneNumber('06 - 1234 5678'),
        );
    }

    public function testParsePhoneNumberInvalid(): void
    {
        $this->expectException(\RuntimeException::class);
        parsePhoneNumber('123');
    }

    public function testParsePhoneNumberInvalidNl(): void
    {
        $this->expectException(\RuntimeException::class);
        parsePhoneNumber('0601111111');
    }

    public function testParsePhoneNumberInvalidInternational(): void
    {
        $this->expectException(\RuntimeException::class);
        parsePhoneNumber('+485555555555555555');
    }

    public function testFormatPhoneNumber(): void
    {
        // mobiel
        $this->assertEquals(
            '+31 6 17 77 77 77',
            formatPhoneNumber('+31617777777'),
        );
        // viercijferig netnummer
        $this->assertEquals(
            '+31 514 12 34 56',
            formatPhoneNumber('+31514123456'),
        );
        // driecijferig netnummer
        $this->assertEquals(
            '+31 26 371 37 13',
            formatPhoneNumber('+31263713713'),
        );
    }

    public function testReplaceFilenameCharacters(): void
    {
        $this->assertEquals(
            'ac⁄dc fooː ﹤bar﹥﹖.ext',
            replaceFilenameCharacters('ac/dc foo: <bar>?.ext'),
        );
    }

    public function testBlobMimeContentTypeReturnsTextPlainForPlainText(): void
    {
        self::assertSame(
            'text/plain',
            \OmroepGelderland\Stdlib\blobMimeContentType('Hello world'),
        );
    }

    public function testBlobMimeContentTypeReturnsImagePngForPngData(): void
    {
        $pngData = \base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+yZ5kAAAAASUVORK5CYII=',
            true,
        );
        self::assertNotFalse($pngData);

        self::assertSame(
            'image/png',
            \OmroepGelderland\Stdlib\blobMimeContentType($pngData),
        );
    }

    public function testBlobMimeContentTypeReturnsApplicationOctetStreamForBinaryData(): void
    {
        $data = "\x00\x01\x02\x03\x04\x05";

        self::assertSame(
            'application/octet-stream',
            \OmroepGelderland\Stdlib\blobMimeContentType($data),
        );
    }

    public function testNsReturnsValue(): void
    {
        self::assertSame('abc', ns('abc'));
        self::assertSame(123, ns(123));
    }

    public function testNsThrowsOnNull(): void
    {
        $this->expectException(PhpErrorException::class);
        ns(null);
    }

    public function testFsReturnsValue(): void
    {
        self::assertSame('abc', fs('abc'));
        self::assertSame(123, fs(123));
    }

    public function testFsThrowsOnFalse(): void
    {
        $this->expectException(PhpErrorException::class);
        fs(false);
    }

    public function testBuildMailThrowsWhenNoPlaintextOrHtmlMessageIsProvided(): void
    {
        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No plaintext or HTML message provided');

        buildMail(
            mail: $mail,
            to: 'to@example.com',
            from: 'from@example.com',
            subject: 'Subject',
            text_message: null,
            html_message: null,
        );
    }

    public function testBuildMailConfiguresPlaintextEmail(): void
    {
        $calls = [
            'setFrom' => null,
            'addAddress' => [],
            'addCC' => [],
            'addReplyTo' => null,
            'isHTML' => null,
            'isSendmail' => 0,
        ];

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'isSendmail',
                'setFrom',
                'addAddress',
                'addCC',
                'addReplyTo',
                'isHTML',
                'addAttachment',
                'addStringAttachment',
            ])
            ->getMock();

        $mail->method('isSendmail')
            ->willReturnCallback(static function () use (&$calls): void {
                $calls['isSendmail']++;
            });

        $mail->method('setFrom')
            ->willReturnCallback(static function (string $email, string $name = '') use (&$calls): bool {
                $calls['setFrom'] = [$email, $name];
                return true;
            });

        $mail->method('addAddress')
            ->willReturnCallback(static function (string $email, string $name = '') use (&$calls): bool {
                $calls['addAddress'][] = [$email, $name];
                return true;
            });

        $mail->method('addCC')
            ->willReturnCallback(static function (string $email, string $name = '') use (&$calls): bool {
                $calls['addCC'][] = [$email, $name];
                return true;
            });

        $mail->method('addReplyTo')
            ->willReturnCallback(static function (string $email, string $name = '') use (&$calls): bool {
                $calls['addReplyTo'] = [$email, $name];
                return true;
            });

        $mail->method('isHTML')
            ->willReturnCallback(static function (bool $isHtml) use (&$calls): void {
                $calls['isHTML'] = $isHtml;
            });

        buildMail(
            mail: $mail,
            to: [
                'alice@example.com',
                $this->createEmailAddress('bob@example.com', 'Bob Example'),
            ],
            from: $this->createEmailAddress('sender@example.com', 'Sender Name'),
            subject: 'Test subject',
            text_message: 'Plain text body',
            cc: [
                'cc1@example.com',
                $this->createEmailAddress('cc2@example.com', 'CC Two'),
            ],
            reply_to: $this->createEmailAddress('reply@example.com', 'Reply Name'),
        );

        self::assertSame(1, $calls['isSendmail']);
        self::assertSame(['sender@example.com', 'Sender Name'], $calls['setFrom']);
        self::assertSame(
            [
                ['alice@example.com', ''],
                ['bob@example.com', 'Bob Example'],
            ],
            $calls['addAddress'],
        );
        self::assertSame(
            [
                ['cc1@example.com', ''],
                ['cc2@example.com', 'CC Two'],
            ],
            $calls['addCC'],
        );
        self::assertSame(['reply@example.com', 'Reply Name'], $calls['addReplyTo']);
        self::assertFalse($calls['isHTML']);

        self::assertSame('UTF-8', $mail->CharSet);
        self::assertSame('7bit', $mail->Encoding);
        self::assertSame('Test subject', $mail->Subject);
        self::assertSame('Plain text body', $mail->Body);
        self::assertSame('Plain text body', $mail->AltBody);
    }

    public function testBuildMailGeneratesPlaintextFromHtmlString(): void
    {
        $isHtml = null;

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'isSendmail',
                'setFrom',
                'addAddress',
                'addCC',
                'addReplyTo',
                'isHTML',
                'addAttachment',
                'addStringAttachment',
            ])
            ->getMock();

        $mail->method('isSendmail')->willReturn(null);
        $mail->method('setFrom')->willReturn(true);
        $mail->method('addAddress')->willReturn(true);
        $mail->method('addCC')->willReturn(true);
        $mail->method('addReplyTo')->willReturn(true);
        $mail->method('isHTML')
            ->willReturnCallback(static function (bool $value) use (&$isHtml): void {
                $isHtml = $value;
            });

        buildMail(
            mail: $mail,
            to: 'to@example.com',
            from: 'from@example.com',
            subject: 'HTML subject',
            text_message: null,
            html_message: '<html><body><h1>Hello</h1><p>World</p></body></html>',
        );

        self::assertTrue($isHtml);
        self::assertStringContainsString('<h1>Hello</h1>', $mail->Body);
        self::assertSame('HelloWorld', \preg_replace('/\s+/', '', $mail->AltBody));
    }

    public function testBuildMailWithDomDocumentUsesSavedHtmlAndTextContent(): void
    {
        $isHtml = null;

        $dom = new \DOMDocument();
        $dom->loadHTML('<html><body><p>Hello <strong>world</strong></p></body></html>');

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'isSendmail',
                'setFrom',
                'addAddress',
                'addCC',
                'addReplyTo',
                'isHTML',
                'addAttachment',
                'addStringAttachment',
            ])
            ->getMock();

        $mail->method('isSendmail')->willReturn(null);
        $mail->method('setFrom')->willReturn(true);
        $mail->method('addAddress')->willReturn(true);
        $mail->method('addCC')->willReturn(true);
        $mail->method('addReplyTo')->willReturn(true);
        $mail->method('isHTML')
            ->willReturnCallback(static function (bool $value) use (&$isHtml): void {
                $isHtml = $value;
            });

        buildMail(
            mail: $mail,
            to: 'to@example.com',
            from: 'from@example.com',
            subject: 'DOM subject',
            text_message: null,
            html_message: $dom,
        );

        self::assertTrue($isHtml);
        self::assertIsString($mail->Body);
        self::assertStringContainsString('<strong>world</strong>', $mail->Body);
        self::assertStringContainsString('Hello', $mail->AltBody);
        self::assertStringContainsString('world', $mail->AltBody);
    }

    public function testBuildMailAddsAttachmentPathsAndAttachmentData(): void
    {
        $pathCalls = [];
        $dataCalls = [];

        $path = $this->createTempFile('attachment contents');

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'isSendmail',
                'setFrom',
                'addAddress',
                'addCC',
                'addReplyTo',
                'isHTML',
                'addAttachment',
                'addStringAttachment',
            ])
            ->getMock();

        $mail->method('isSendmail')->willReturn(null);
        $mail->method('setFrom')->willReturn(true);
        $mail->method('addAddress')->willReturn(true);
        $mail->method('addCC')->willReturn(true);
        $mail->method('addReplyTo')->willReturn(true);
        $mail->method('isHTML')->willReturn(null);

        $mail->method('addAttachment')
            ->willReturnCallback(
                static function (
                    string $attachmentPath,
                    string $name = '',
                    string $encoding = 'base64',
                    string $type = '',
                    string $disposition = 'attachment',
                ) use (&$pathCalls): bool {
                    $pathCalls[] = [
                        'path' => $attachmentPath,
                        'name' => $name,
                        'encoding' => $encoding,
                        'type' => $type,
                        'disposition' => $disposition,
                    ];
                    return true;
                },
            );

        $mail->method('addStringAttachment')
            ->willReturnCallback(
                static function (
                    string $string,
                    string $filename,
                    string $encoding = 'base64',
                    string $type = '',
                    string $disposition = 'attachment',
                ) use (&$dataCalls): bool {
                    $dataCalls[] = [
                        'data' => $string,
                        'filename' => $filename,
                        'encoding' => $encoding,
                        'type' => $type,
                        'disposition' => $disposition,
                    ];
                    return true;
                },
            );

        buildMail(
            mail: $mail,
            to: 'to@example.com',
            from: 'from@example.com',
            subject: 'Attachment subject',
            text_message: 'Body',
            html_message: null,
            attachment_paths: [
                [
                    'path' => $path,
                    'filename' => 'custom-name.txt',
                    'mimetype' => 'text/plain',
                ],
            ],
            attachment_data: [
                [
                    'data' => 'raw-data',
                    'filename' => 'raw.txt',
                    'mimetype' => 'text/plain',
                ],
            ],
        );

        self::assertCount(1, $pathCalls);
        self::assertSame($path, $pathCalls[0]['path']);
        self::assertSame('custom-name.txt', $pathCalls[0]['name']);
        self::assertSame('text/plain', $pathCalls[0]['type']);

        self::assertCount(1, $dataCalls);
        self::assertSame('raw-data', $dataCalls[0]['data']);
        self::assertSame('raw.txt', $dataCalls[0]['filename']);
        self::assertSame('text/plain', $dataCalls[0]['type']);
    }

    public function testSendMailWrapsBuildMailException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to send email:');

        sendMail(
            to: 'to@example.com',
            from: 'from@example.com',
            subject: 'Subject',
            text_message: null,
            html_message: null,
        );
    }

    public function testAddMailAttachmentPathsWithStringPath(): void
    {
        $path = $this->createTempFile('hello world');

        $expectedMimeType = \mime_content_type($path);
        if ($expectedMimeType === false) {
            $expectedMimeType = 'application/octet-stream';
        }

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addAttachment'])
            ->getMock();

        $mail->expects($this->once())
            ->method('addAttachment')
            ->with(
                $path,
                '',
                $this->anything(),
                $expectedMimeType,
                'attachment',
            );

        addMailAttachmentPaths($mail, [$path]);
    }

    public function testAddMailAttachmentPathsWithExplicitFilenameAndMimetype(): void
    {
        $path = $this->createTempFile('hello world');

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addAttachment'])
            ->getMock();

        $mail->expects($this->once())
            ->method('addAttachment')
            ->with(
                $path,
                'report.txt',
                $this->anything(),
                'text/custom',
                'attachment',
            );

        addMailAttachmentPaths($mail, [
            [
                'path' => $path,
                'filename' => 'report.txt',
                'mimetype' => 'text/custom',
            ],
        ]);
    }

    public function testAddMailAttachmentPathsWithExplicitFilenameAndDetectedMimetype(): void
    {
        $path = $this->createTempFile('hello world');

        $expectedMimeType = \mime_content_type($path);
        if ($expectedMimeType === false) {
            $expectedMimeType = 'application/octet-stream';
        }

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addAttachment'])
            ->getMock();

        $mail->expects($this->once())
            ->method('addAttachment')
            ->with(
                $path,
                'report.txt',
                $this->anything(),
                $expectedMimeType,
                'attachment',
            );

        addMailAttachmentPaths($mail, [
            [
                'path' => $path,
                'filename' => 'report.txt',
            ],
        ]);
    }

    public function testAddMailAttachmentDataWithExplicitMimetype(): void
    {
        $captured = null;

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addStringAttachment'])
            ->getMock();

        $mail->expects($this->once())
            ->method('addStringAttachment')
            ->willReturnCallback(
                static function (
                    string $data,
                    string $filename,
                    string $encoding = 'base64',
                    string $type = '',
                    string $disposition = 'attachment',
                ) use (&$captured): bool {
                    $captured = [
                        'data' => $data,
                        'filename' => $filename,
                        'encoding' => $encoding,
                        'type' => $type,
                        'disposition' => $disposition,
                    ];

                    return true;
                },
            );

        addMailAttachmentData($mail, [
            [
                'data' => 'hello world',
                'filename' => 'greeting.txt',
                'mimetype' => 'text/plain',
            ],
        ]);

        self::assertSame(
            [
                'data' => 'hello world',
                'filename' => 'greeting.txt',
                'encoding' => 'base64',
                'type' => 'text/plain',
                'disposition' => 'attachment',
            ],
            $captured,
        );
    }

    public function testAddMailAttachmentDataWithDetectedMimetype(): void
    {
        $captured = null;
        $data = 'hello world';

        $mail = $this->getMockBuilder(PHPMailer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addStringAttachment'])
            ->getMock();

        $mail->expects($this->once())
            ->method('addStringAttachment')
            ->willReturnCallback(
                static function (
                    string $arg_data,
                    string $filename,
                    string $encoding = 'base64',
                    string $type = '',
                    string $disposition = 'attachment',
                ) use (&$captured): bool {
                    $captured = [
                        'data' => $arg_data,
                        'filename' => $filename,
                        'encoding' => $encoding,
                        'type' => $type,
                        'disposition' => $disposition,
                    ];

                    return true;
                },
            );

        addMailAttachmentData($mail, [
            [
                'data' => $data,
                'filename' => 'greeting.txt',
            ],
        ]);

        self::assertSame($data, $captured['data']);
        self::assertSame('greeting.txt', $captured['filename']);
        self::assertSame('base64', $captured['encoding']);
        self::assertSame('attachment', $captured['disposition']);
        self::assertIsString($captured['type']);
        self::assertNotSame('', $captured['type']);
    }

    public function testSplitEmailAddressWithString(): void
    {
        self::assertSame(
            ['user@example.com', ''],
            splitEmailAddress('user@example.com'),
        );
    }

    public function testSplitEmailAddressWithEmailAddressObject(): void
    {
        $address = $this->createEmailAddress('user@example.com', 'John Doe');

        self::assertSame(
            ['user@example.com', 'John Doe'],
            splitEmailAddress($address),
        );
    }

    public function testIsReturnsSameObjectForMatchingClass(): void
    {
        $object = new \stdClass();

        self::assertSame(
            $object,
            \OmroepGelderland\Stdlib\is($object, \stdClass::class),
        );
    }

    public function testIsThrowsForMismatchedClass(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Object is not an instance of stdClass');

        \OmroepGelderland\Stdlib\is(new \DateTime(), \stdClass::class);
    }

    private function createTempFile(string $contents): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'phpunit-mail-');
        self::assertNotFalse($path);

        fs(\file_put_contents($path, $contents));

        $this->addToAssertionCount(1);

        return $path;
    }

    private function createEmailAddress(string $email, string $name): EmailAddress
    {
        $reflection = new \ReflectionClass(EmailAddress::class);
        /** @var EmailAddress $address */
        $address = $reflection->newInstanceWithoutConstructor();

        $address->email = $email;
        $address->name = $name;

        return $address;
    }
}
