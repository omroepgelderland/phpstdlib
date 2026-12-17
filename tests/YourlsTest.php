<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\Tests;

use OmroepGelderland\Stdlib\Yourls;
use PHPUnit\Framework\TestCase;

final class YourlsTest extends TestCase
{
    private const URI = 'https://ogld.nl/yourls-api.php';

    public function testGetShortUrlExisting(): void
    {
        $yourls = new Yourls(self::URI);
        $short_url = $yourls->getShortUrl(
            'https://www.gld.nl/nieuws/8286931/deze-grote-geldersman-krijgt-na-eeuwen-een-passend-eerbetoon',
        );
        $this->assertEquals('https://ogld.nl/hVDJ', $short_url);
    }
}
