<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib\Tests;

use OmroepGelderland\Stdlib\exception\MxfConverterException;
use OmroepGelderland\Stdlib\FFMpegMxfFormat;
use OmroepGelderland\Stdlib\MxfConverter;
use PHPUnit\Framework\TestCase;

use function OmroepGelderland\Stdlib\pathJoin;

final class MxfConverterTest extends TestCase
{
    private function testCallback(
        \FFMpeg\Media\AdvancedMedia $video,
        FFMpegMxfFormat $format,
        float $percentage,
    ): void {
        $this->assertInstanceOf(\FFMpeg\Media\AdvancedMedia::class, $video);
        $this->assertInstanceOf(FFMpegMxfFormat::class, $format);
        $this->assertIsFloat($percentage);
        $this->assertGreaterThanOrEqual(0, $percentage);
        $this->assertLessThanOrEqual(100, $percentage);
    }

    public function testException(): void
    {
        $converter = new MxfConverter(pathJoin(__DIR__, '../testdata/mxf_single_stereo.mxf'));
        $this->expectException(MxfConverterException::class);
        $converter->convert('/tmp/mxftest.mxf');
    }

    public function testDoubleMono(): void
    {
        $converter = new MxfConverter(pathJoin(__DIR__, '../testdata/mxf_double_mono.mxf'));
        $this->assertTrue($converter->isDoubleMonoMxf());
        $converter->convert('/tmp/mxftest.mxf', $this->testCallback(...));
    }

    public function testDoubleStereo(): void
    {
        $converter = new MxfConverter(pathJoin(__DIR__, '../testdata/mxf_double_stereo.mxf'));
        $this->assertFalse($converter->isDoubleMonoMxf());
    }

    public function testSingleMono(): void
    {
        $converter = new MxfConverter(pathJoin(__DIR__, '../testdata/mxf_single_mono.mxf'));
        $this->assertFalse($converter->isDoubleMonoMxf());
    }

    public function testSingleStereo(): void
    {
        $converter = new MxfConverter(pathJoin(__DIR__, '../testdata/mxf_single_stereo.mxf'));
        $this->assertFalse($converter->isDoubleMonoMxf());
    }
}
