<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

use OmroepGelderland\Stdlib\exception\MxfConverterException;

/**
 * Converts an MXF file with two mono audio streams for the left and right
 * channels into a stereo channel.
 *
 * @phpstan-type ProgressCallbackType callable(
 *     \FFMpeg\Media\AdvancedMedia,
 *     FFMpegMxfFormat,
 *     float
 * ): void
 */
class MxfConverter
{
    private string $audio_codec_name;
    private ?bool $is_double_mono_mxf = null;

    /**
     * @param $path Path to the video.
     */
    public function __construct(
        private string $path,
    ) {
    }

    /**
     * Checks whether the video meets the conversion requirements:
     *
     * - There is one video channel.
     * - There are two or more audio channels.
     * - The first two audio channels are mono.
     */
    public function isDoubleMonoMxf(): bool
    {
        return $this->is_double_mono_mxf ??= $this->isDoubleMonoMxfCheck();
    }

    private function isDoubleMonoMxfCheck(): bool
    {
        $ffprobe = \FFMpeg\FFProbe::create();
        $streams = $ffprobe->streams($this->path);
        $video_streams = $streams->videos();
        if ($video_streams->count() !== 1) {
            return false;
        }
        $audio_streams = $streams->audios();
        if ($audio_streams->count() < 2) {
            return false;
        }
        // $video_stream = $video_streams->first();
        // if ($video_stream->get('codec_name') !== 'mpeg2video') {
        //     return false;
        // }
        [$left_audio, $right_audio] = $audio_streams->all();
        if (
            !(
            $left_audio instanceof \FFMpeg\FFProbe\DataMapping\Stream
            && $right_audio instanceof \FFMpeg\FFProbe\DataMapping\Stream
            )
        ) {
            throw new \RuntimeException('ffmpeg stream verwacht');
        }
        $audio_codec_name = $left_audio->get('codec_name');
        if (!\is_string($audio_codec_name)) {
            throw new \RuntimeException('string verwacht');
        }
        $this->audio_codec_name = $audio_codec_name;
        if ($left_audio->get('channels') !== 1 || $right_audio->get('channels') !== 1) {
            return false;
        }
        return true;
    }

    /**
     * Converts the audio to one stereo channel. The first channel in the source
     * file becomes the left channel and the second becomes the right channel.
     * Any additional audio channels are omitted from the result.
     *
     * @param $destination Path where the converted file will be saved.
     * @param ProgressCallbackType $progress_callback Optional function for tracking
     *   conversion progress. Callback parameters are:
     *   \FFMpeg\Media\AdvancedMedia $video,
     *   \io_nimbus\FFMpegMxfFormat $format,
     *   float $percentage
     *
     * @throws MxfConverterException If the input file is not in the correct format.
     *
     * ffmpeg
     *     -y
     *     -i mxf.mxf
     *     -filter_complex "[0:1][0:2] amerge=inputs=2[a]"
     *     -c:v copy
     *     -c:a pcm_s24le
     *     -map 0:0
     *     -map "[a]"
     *     stereo.mkv
     * ffmpeg
     *     -y
     *     -i mxf.mxf
     *     -filter_complex "[0:1][0:2] join=inputs=2:channel_layout=stereo:map=0.0-FL|1.0-FR[a]"
     *     -c:v copy
     *     -c:a pcm_s24le
     *     -map 0:0
     *     -map "[a]"
     *     stereo.mkv
     */
    public function convert(string $destination, ?callable $progress_callback = null): void
    {
        if (!$this->isDoubleMonoMxf()) {
            throw new MxfConverterException("{$this->path} is not an MXF file with separate mono channels");
        }
        $ffmpeg = \FFMpeg\FFMpeg::create();
        $advanced_media = $ffmpeg->openAdvanced([$this->path]);
        $advanced_media->filters()->custom(
            '[0:1][0:2]',
            'join=inputs=2:channel_layout=stereo:map=0.0-FL|1.0-FR',
            '[a]',
        );
        $format = $this->getFormat($progress_callback);
        if (isset($progress_callback)) {
            // Call the callback at 0% because ffmpeg does not do so at the start
            // or end.
            $progress_callback($advanced_media, $format, (float)0);
        }
        $advanced_media->map(['0:0', '[a]'], $format, $destination);
        try {
            $advanced_media->save();
        } catch (\Throwable $e) {
            // Opruimen bij errors.
            unlinkSafe($destination);
            throw $e;
        }
        if (isset($progress_callback)) {
            // Call the callback at 100% because ffmpeg does not do so at the start
            // or end.
            $progress_callback($advanced_media, $format, (float)100);
        }
    }

    /**
     * @param ?ProgressCallbackType $progress_callback
     */
    private function getFormat(?callable $progress_callback = null): FFMpegMxfFormat
    {
        $format = new FFMpegMxfFormat($this->audio_codec_name, 'copy');
        if (isset($progress_callback)) {
            $format->on('progress', $progress_callback);
        }
        return $format;
    }
}
