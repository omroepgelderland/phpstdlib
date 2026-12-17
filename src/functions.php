<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

use OmroepGelderland\Stdlib\exception\NullException;
use OmroepGelderland\Stdlib\exception\PhpErrorException;
use OmroepGelderland\Stdlib\exception\TypeException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Recursively removes a directory.
 *
 * @param $dir Directory path
 */
function rrmdir(string $dir): void
{
    if (\is_dir($dir)) {
        $objects = fs(\scandir($dir));
        foreach ($objects as $object) {
            if ($object != '.' && $object != '..') {
                if (\is_dir($dir . '/' . $object)) {
                    rrmdir($dir . '/' . $object);
                } else {
                    \unlink($dir . '/' . $object);
                }
            }
        }
        \rmdir($dir);
    }
}

/**
 * Joins paths together with slashes.
 *
 * @param ...$paths Multiple paths to join.
 *
 * @return string The resulting path.
 */
function pathJoin(string ...$paths): string
{
    $path = '';
    foreach ($paths as $i => $arg) {
        if ($i == 0) {
            // first parameter
            $path = \rtrim($arg, '/') . '/';
        } elseif ($i == \count($paths) - 1) {
            // last parameter
            $path .= \ltrim($arg, '/');
        } else {
            $path .= \trim($arg, '/') . '/';
        }
    }
    return $path;
}

/**
 * Returns the contents of a directory and its subdirectories.
 *
 * @param $path Directory to scan
 *
 * @return list<string>|string Array containing the contents. When $path is a file,
 * a string containing the filename is returned.
 */
function scandirRecursive(string $path): array|string
{
    if (\is_dir($path)) {
        $list = [];
        foreach (fs(\scandir($path)) as $subdir) {
            if ($subdir != '.' && $subdir != '..') {
                $sublist = scandirRecursive(pathJoin($path, $subdir));
                if (\is_array($sublist)) {
                    $list = \array_merge($list, $sublist);
                } else {
                    $list[] = $sublist;
                }
            }
        }
        return $list;
    } else {
        return $path;
    }
}

/**
 * Returns whether the script was invoked manually (not via cron or similar)
 * from the command line.
 */
function isCli(): bool
{
    return \php_sapi_name() === 'cli' && (isset($_SERVER['TERM']) || isset($_SERVER['VSCODE_CWD']));
}

/**
 * Returns whether the script is being invoked via a browser.
 */
function isBrowser(): bool
{
    return \php_sapi_name() !== 'cli';
}

/**
 * Returns whether the script was invoked non-interactively from the command line.
 */
function isCron(): bool
{
    return \php_sapi_name() === 'cli' && !isset($_SERVER['TERM']);
}

/**
 * Converts a two-digit year to a four-digit year.
 * Thirty or higher is interpreted as the twentieth century; otherwise,
 * as the twenty-first century.
 *
 * @param $year Input year
 *
 * @return int Four-digit year
 *
 * @throws \RuntimeException If $year is not between 0 and 99.
 */
function y2k(int $year): int
{
    if ($year < 0 || $year > 99) {
        throw new \RuntimeException(\sprintf(
            '%s is not a two-digit year',
            $year,
        ));
    }
    if ($year >= 30) {
        return 1900 + $year;
    } else {
        return 2000 + $year;
    }
}

/**
 * Returns whether a file is being written by another process.
 * This is intended for files that are being copied or uploaded.
 *
 * @param $path Path to the file
 *
 * @return bool True if the file's size is no longer changing.
 *
 * @throws \Exception If the file does not exist or its size cannot be determined.
 */
function isFileReady(string $path): bool
{
    \clearstatcache(true, $path);
    $size_before = fs(\filesize($path));
    \sleep(1);
    \clearstatcache(true, $path);
    $size_after = fs(\filesize($path));
    return ( $size_before === $size_after );
}

/**
 * Waits until an external process finishes copying or uploading a file.
 *
 * @param $path Path to the file
 * @param $timeout Maximum wait time.
 *
 * @throws \Exception If the file does not exist or its size cannot be determined.
 * @throws \RuntimeException If the wait exceeds $timeout
 */
function waitUntilFileIsReady(string $path, int|\DateInterval $timeout): void
{
    if (\is_int($timeout)) {
        $timeout = new \DateInterval("PT{$timeout}S");
    }
    $timeout_time = new \DateTime();
    $timeout_time->add($timeout);
    while (!isFileReady($path)) {
        $now = new \DateTime();
        if ($now > $timeout_time) {
            throw new \RuntimeException(\sprintf(
                'Waiting for "%s" to become available exceeded %s',
                $path,
                $timeout->format('%im %ss'),
            ));
        }
    }
}

/**
 * Top-level error handler for use with exception_error_handler.
 * Creates a real PHP exception for errors.
 *
 * @throws PhpErrorException
 */
function exceptionErrorHandler(
    int $errno,
    string $errstr,
    string $errfile,
    int $errline,
): bool {
    if (\str_contains($errfile, '/vendor/')) {
        // Negeer errors in modules
        // Log::notice("Error in module: {$errno} {$errstr} in {$errfile} regel {$errline}");
        return true;
    }
    throw new PhpErrorException($errstr, 0, $errno, $errfile, $errline);
}

/**
 * Converts a string to an object.
 * Sets the currently configured timezone in the object.
 *
 * @param $in Input
 *
 * @throws NullException If the input is empty.
 * @throws \RuntimeException If the input is not a valid date/time.
 */
function parseDateTime(string $in): \DateTime
{
    if (\strlen($in) === 0) {
        throw new NullException();
    }
    try {
        $dt = new \DateTime($in);
    } catch (\Throwable $e) {
        throw new \RuntimeException($e->getMessage(), $e->getCode(), $e);
    }
    $dt->setTimezone(getTimeZone());
    return $dt;
}

/**
 * Returns the server timezone.
 */
function getTimeZone(): \DateTimeZone
{
    return new \DateTimeZone(\date_default_timezone_get());
}

/**
 * Formats a name for display in a URL.
 *
 * @param $str Input.
 *
 * @return string Output.
 */
function createUrlSlug(string $str): string
{
    $clean = fs(\iconv('UTF-8', 'ASCII//TRANSLIT', $str));
    $clean = ns(\preg_replace('/[^a-zA-Z0-9\/_|+ -]/', '', $clean));
    $clean = \strtolower(\trim($clean, '-'));
    $clean = ns(\preg_replace('/[\/_|+ -]+/', '-', $clean));
    return $clean;
}

/**
 * Generates a random sequence of characters.
 *
 * @param $tekens Regex fragment containing the characters allowed in the string.
 * @param int<1, max> $lengte Result length.
 * @param $deel Part of the generated string. Used only for recursive calls.
 */
function generateRandomString(string $tekens, int $lengte, string $deel = ''): string
{
    $regex = \sprintf(
        '~[^%s]~',
        $tekens,
    );
    $string = \substr($deel . \preg_replace($regex, '', \random_bytes($lengte)), 0, $lengte);
    if (\strlen($string) === $lengte) {
        return $string;
    } else {
        return generateRandomString($tekens, $lengte, $string);
    }
}

/**
 * Filters a variable and converts it to int or float if possible.
 *
 * @throws TypeException If the value cannot be converted.
 */
function filterNumber(mixed $value): int|float
{
    try {
        return filterInt($value);
    } catch (TypeException) {
        return filterFloat($value);
    }
}

function filterInt(mixed $value): int
{
    $filtered = \filter_var($value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE);
    if ($filtered === null) {
        // @phpstan-ignore cast.string
        TypeException::throwUnexpected('int', (string)$value);
    }
    return (int)$filtered;
}

function filterBool(mixed $value, bool $nullable = false): bool
{
    $filtered = \filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE);
    if ($filtered === null) {
        // @phpstan-ignore cast.string
        TypeException::throwUnexpected('bool', (string)$value);
    }
    return (bool)$filtered;
}

function filterFloat(mixed $value): float
{
    $filtered = \filter_var($value, \FILTER_VALIDATE_FLOAT, \FILTER_NULL_ON_FAILURE);
    if ($filtered === null) {
        // @phpstan-ignore cast.string
        TypeException::throwUnexpected('float', (string)$value);
    }
    return (float)$filtered;
}

/**
 * @template TKey
 *
 * @param array<TKey, mixed> $array
 *
 * @return array<TKey, int>
 */
function filterIntArray(array $array): array
{
    return \array_map(filterInt(...), $array);
}

/**
 * @template TKey
 *
 * @param array<TKey, mixed> $array
 *
 * @return array<TKey, bool>
 */
function filterBoolArray(array $array): array
{
    return \array_map(filterBool(...), $array);
}

/**
 * @template TKey
 *
 * @param array<TKey, mixed> $array
 *
 * @return array<TKey, float>
 */
function filterFloatArray(array $array): array
{
    return \array_map(filterFloat(...), $array);
}

/**
 * Returns a rounded, readable text representation of a byte count.
 *
 * @param $bytes
 */
function formatBytesRounded(int|float $bytes): string
{
    $log = \log($bytes, 2);
    if ($log >= 80) {
        return \sprintf(
            '%.0fYiB',
            \round($bytes / 2 ** 80),
        );
    } elseif ($log >= 70) {
        return \sprintf(
            '%.0fZiB',
            \round($bytes / 2 ** 70),
        );
    } elseif ($log >= 60) {
        return \sprintf(
            '%.0fEiB',
            \round($bytes / 2 ** 60),
        );
    } elseif ($log >= 50) {
        return \sprintf(
            '%.0fPiB',
            \round($bytes / 2 ** 50),
        );
    } elseif ($log >= 40) {
        return \sprintf(
            '%.0fTiB',
            \round($bytes / 2 ** 40),
        );
    } elseif ($log >= 30) {
        return \sprintf(
            '%.0fGiB',
            \round($bytes / 2 ** 30),
        );
    } elseif ($log >= 20) {
        return \sprintf(
            '%.0fMiB',
            \round($bytes / 2 ** 20),
        );
    } elseif ($log >= 10) {
        return \sprintf(
            '%.0fKiB',
            \round($bytes / 2 ** 10),
        );
    } else {
        return \sprintf(
            '%.0fB',
            $bytes,
        );
    }
}

/**
 * Returns a list of files in a directory according to these criteria:
 * - Only regular files (no directories)
 * - Filename does not start with a dot.
 * - File is not being written by another process.
 *
 * @param $directory
 * @param $max Return no more than this many files (default: unlimited)
 *
 * @return list<string> List of files with full paths.
 */
function ingestScandir(Log $log, string $directory, ?int $max = null): array
{
    $result = [];
    foreach (fs(\scandir($directory)) as $filename) {
        $path = pathJoin($directory, $filename);
        if (!isFileReady($path)) {
            $log->notice(
                'File "%s" is being written by another process (the file remains)',
                $filename,
            );
            continue;
        }
        if (
            \is_file($path)
            && $filename !== ''
            && $filename[0] !== '.'
            && \pathinfo($path, \PATHINFO_EXTENSION) !== 'filepart'
        ) {
            $result[] = $path;
        }
        if (isset($max) && \count($result) === $max) {
            return $result;
        }
    }
    return $result;
}

/**
 * Formats a string according to the locale settings.
 *
 * @see https://unicode-org.github.io/icu/userguide/format_parse/datetime/
 *
 * @param $dt Date/time.
 * @param $pattern Pattern.
 * @param $dateType Date format (optional)
 * @param $timeType Time format (optional)
 */
function strftimeIntl(
    \DateTime $dt,
    ?string $pattern = null,
    int $dateType = \IntlDateFormatter::NONE,
    int $timeType = \IntlDateFormatter::NONE,
): string {
    $formatter = new \IntlDateFormatter(
        null,
        dateType: $dateType,
        timeType: $timeType,
        pattern: $pattern,
    );
    return fs($formatter->format($dt));
}

/**
 * Converts a MIME type to an extension.
 * https://stackoverflow.com/questions/16511021/convert-mime-type-to-file-extension-php
 *
 * @param $mime
 *
 * @throws \RuntimeException If the MIME type is not in the list.
 */
function mime2ext(string $mime): string
{
    $mime_map = [
        'video/3gpp2' => '3g2',
        'video/3gp' => '3gp',
        'video/3gpp' => '3gp',
        'application/x-compressed' => '7zip',
        'audio/x-acc' => 'aac',
        'audio/ac3' => 'ac3',
        'application/postscript' => 'ai',
        'audio/x-aiff' => 'aif',
        'audio/aiff' => 'aif',
        'audio/x-au' => 'au',
        'video/x-msvideo' => 'avi',
        'video/msvideo' => 'avi',
        'video/avi' => 'avi',
        'application/x-troff-msvideo' => 'avi',
        'application/macbinary' => 'bin',
        'application/mac-binary' => 'bin',
        'application/x-binary' => 'bin',
        'application/x-macbinary' => 'bin',
        'image/bmp' => 'bmp',
        'image/x-bmp' => 'bmp',
        'image/x-bitmap' => 'bmp',
        'image/x-xbitmap' => 'bmp',
        'image/x-win-bitmap' => 'bmp',
        'image/x-windows-bmp' => 'bmp',
        'image/ms-bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'application/bmp' => 'bmp',
        'application/x-bmp' => 'bmp',
        'application/x-win-bitmap' => 'bmp',
        'application/cdr' => 'cdr',
        'application/coreldraw' => 'cdr',
        'application/x-cdr' => 'cdr',
        'application/x-coreldraw' => 'cdr',
        'image/cdr' => 'cdr',
        'image/x-cdr' => 'cdr',
        'zz-application/zz-winassoc-cdr' => 'cdr',
        'application/mac-compactpro' => 'cpt',
        'application/pkix-crl' => 'crl',
        'application/pkcs-crl' => 'crl',
        'application/x-x509-ca-cert' => 'crt',
        'application/pkix-cert' => 'crt',
        'text/css' => 'css',
        'text/x-comma-separated-values' => 'csv',
        'text/comma-separated-values' => 'csv',
        'application/vnd.msexcel' => 'csv',
        'application/x-director' => 'dcr',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/x-dvi' => 'dvi',
        'message/rfc822' => 'eml',
        'application/x-msdownload' => 'exe',
        'video/x-f4v' => 'f4v',
        'audio/x-flac' => 'flac',
        'video/x-flv' => 'flv',
        'image/gif' => 'gif',
        'application/gpg-keys' => 'gpg',
        'application/x-gtar' => 'gtar',
        'application/x-gzip' => 'gzip',
        'application/mac-binhex40' => 'hqx',
        'application/mac-binhex' => 'hqx',
        'application/x-binhex40' => 'hqx',
        'application/x-mac-binhex40' => 'hqx',
        'text/html' => 'html',
        'image/x-icon' => 'ico',
        'image/x-ico' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'text/calendar' => 'ics',
        'application/java-archive' => 'jar',
        'application/x-java-application' => 'jar',
        'application/x-jar' => 'jar',
        'image/jp2' => 'jp2',
        'video/mj2' => 'jp2',
        'image/jpx' => 'jp2',
        'image/jpm' => 'jp2',
        'image/jpeg' => 'jpeg',
        'image/pjpeg' => 'jpeg',
        'application/x-javascript' => 'js',
        'application/json' => 'json',
        'text/json' => 'json',
        'application/vnd.google-earth.kml+xml' => 'kml',
        'application/vnd.google-earth.kmz' => 'kmz',
        'text/x-log' => 'log',
        'audio/x-m4a' => 'm4a',
        'audio/mp4' => 'm4a',
        'application/vnd.mpegurl' => 'm4u',
        'audio/midi' => 'mid',
        'application/vnd.mif' => 'mif',
        'video/quicktime' => 'mov',
        'video/x-sgi-movie' => 'movie',
        'audio/mpeg' => 'mp3',
        'audio/mpg' => 'mp3',
        'audio/mpeg3' => 'mp3',
        'audio/mp3' => 'mp3',
        'video/mp4' => 'mp4',
        'video/mpeg' => 'mpeg',
        'application/mxf' => 'mxf',
        'application/oda' => 'oda',
        'audio/ogg' => 'ogg',
        'video/ogg' => 'ogg',
        'application/ogg' => 'ogg',
        'font/otf' => 'otf',
        'application/x-pkcs10' => 'p10',
        'application/pkcs10' => 'p10',
        'application/x-pkcs12' => 'p12',
        'application/x-pkcs7-signature' => 'p7a',
        'application/pkcs7-mime' => 'p7c',
        'application/x-pkcs7-mime' => 'p7c',
        'application/x-pkcs7-certreqresp' => 'p7r',
        'application/pkcs7-signature' => 'p7s',
        'application/pdf' => 'pdf',
        'application/octet-stream' => 'pdf',
        'application/x-x509-user-cert' => 'pem',
        'application/x-pem-file' => 'pem',
        'application/pgp' => 'pgp',
        'application/x-httpd-php' => 'php',
        'application/php' => 'php',
        'application/x-php' => 'php',
        'text/php' => 'php',
        'text/x-php' => 'php',
        'application/x-httpd-php-source' => 'php',
        'image/png' => 'png',
        'image/x-png' => 'png',
        'application/powerpoint' => 'ppt',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.ms-office' => 'ppt',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/x-photoshop' => 'psd',
        'image/vnd.adobe.photoshop' => 'psd',
        'audio/x-realaudio' => 'ra',
        'audio/x-pn-realaudio' => 'ram',
        'application/x-rar' => 'rar',
        'application/rar' => 'rar',
        'application/x-rar-compressed' => 'rar',
        'audio/x-pn-realaudio-plugin' => 'rpm',
        'application/x-pkcs7' => 'rsa',
        'text/rtf' => 'rtf',
        'text/richtext' => 'rtx',
        'video/vnd.rn-realvideo' => 'rv',
        'application/x-stuffit' => 'sit',
        'application/smil' => 'smil',
        'text/srt' => 'srt',
        'image/svg+xml' => 'svg',
        'application/x-shockwave-flash' => 'swf',
        'application/x-tar' => 'tar',
        'application/x-gzip-compressed' => 'tgz',
        'image/tiff' => 'tiff',
        'font/ttf' => 'ttf',
        'text/plain' => 'txt',
        'text/x-vcard' => 'vcf',
        'application/videolan' => 'vlc',
        'text/vtt' => 'vtt',
        'audio/x-wav' => 'wav',
        'audio/wave' => 'wav',
        'audio/wav' => 'wav',
        'application/wbxml' => 'wbxml',
        'video/webm' => 'webm',
        'image/webp' => 'webp',
        'audio/x-ms-wma' => 'wma',
        'application/wmlc' => 'wmlc',
        'video/x-ms-wmv' => 'wmv',
        'video/x-ms-asf' => 'wmv',
        'font/woff' => 'woff',
        'font/woff2' => 'woff2',
        'application/xhtml+xml' => 'xhtml',
        'application/excel' => 'xl',
        'application/msexcel' => 'xls',
        'application/x-msexcel' => 'xls',
        'application/x-ms-excel' => 'xls',
        'application/x-excel' => 'xls',
        'application/x-dos_ms_excel' => 'xls',
        'application/xls' => 'xls',
        'application/x-xls' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-excel' => 'xlsx',
        'application/xml' => 'xml',
        'text/xml' => 'xml',
        'text/xsl' => 'xsl',
        'application/xspf+xml' => 'xspf',
        'application/x-compress' => 'z',
        'application/x-zip' => 'zip',
        'application/zip' => 'zip',
        'application/x-zip-compressed' => 'zip',
        'application/s-compressed' => 'zip',
        'multipart/x-zip' => 'zip',
        'text/x-scriptzsh' => 'zsh',
    ];
    if (\array_key_exists($mime, $mime_map)) {
        return $mime_map[$mime];
    } else {
        throw new \RuntimeException("Unknown MIME type: \"{$mime}\"");
    }
}

/**
 * Determines the correct file extension based on the file type.
 * Returns the original extension from the filename if it cannot be determined
 * from the type.
 *
 * @param $path Path to the file.
 */
function getExtensionFromType(string $path): string
{
    try {
        return mime2ext(fs(mime_content_type($path)));
    } catch (\RuntimeException) {
        return \pathinfo($path, \PATHINFO_EXTENSION);
    }
}

/**
 * Changes a DateTime timezone to the local timezone.
 */
function setLocalTimeZone(\DateTime $dt): \DateTime
{
    return $dt->setTimezone(new \DateTimeZone(\date_default_timezone_get()));
}

/**
 * Converts a string or null value to a bool or null value.
 */
function boolNullVal(?string $value): ?bool
{
    return isset($value) ? (bool)$value : null;
}

/**
 * Converts a string or null value to an int or null value.
 */
function intNullVal(?string $value): ?int
{
    return isset($value) ? (int)$value : null;
}

/**
 * Converts a string or null value to a float or null value.
 */
function floatNullVal(?string $value): ?float
{
    return isset($value) ? \floatval($value) : null;
}

/**
 * Creates an object with ...$args as constructor parameters.
 * If $args[0] is null, no object is created and null is returned.
 *
 * @template T
 *
 * @param class-string<T> $class_name
 *
 * @return ?T
 */
function objNullVal(string $class_name, mixed ...$args)
{
    if (!isset($args[0])) {
        return null;
    } else {
        return new $class_name(...$args);
    }
}

/**
 * Closes a stream without reporting errors.
 *
 * @param ?resource $stream
 */
function fcloseSafe($stream = null): void
{
    if (isset($stream)) {
        try {
            \fclose($stream);
        } catch (\Throwable) {
        }
    }
}

/**
 * Deletes a file without reporting errors.
 */
function unlinkSafe(?string $filename = null): void
{
    if (isset($filename)) {
        try {
            \unlink($filename);
        } catch (\Throwable) {
        }
    }
}

/**
 * Executes \readline() but returns a default when the user's input is empty.
 *
 * @param $prompt Prompt for the user
 * @param $default Answer when nothing is entered.
 * @param $allow_empty If false, an error is generated when the input is empty.
 *
 * @return string Answer.
 *
 * @throws \RuntimeException If user input is empty, $allow_empty is false, and
 * $default is empty.
 */
function readlineWithDefault(
    string $prompt,
    string $default = '',
    bool $allow_empty = true,
): string {
    if ($default !== '') {
        $prompt = "{$prompt} [{$default}]: ";
    } else {
        $prompt = "{$prompt}: ";
    }
    $ans = \readline($prompt);
    if ($ans === false) {
        $ans = '';
    }
    $ans = \trim($ans);
    if ($ans === '') {
        $ans = $default;
    }
    if ($ans === '' && !$allow_empty) {
        throw new \RuntimeException('The input cannot be empty.');
    }
    return $ans;
}

/**
 * Get the path to the currently running script.
 */
function getRunningScriptPath(): string
{
    return \get_included_files()[0];
}

/**
 * Returns the MIME type of a blob.
 *
 * @throws PhpErrorException
 */
function blobMimeContentType(string $data): string
{
    $finfo = new \finfo(\FILEINFO_MIME_TYPE);
    return fs($finfo->buffer($data));
}

/**
 * Trim function that also removes non-breaking spaces.
 *
 * @throws PhpErrorException
 */
function ltrimNbsp(string $string): string
{
    return ns(\preg_replace('~^[\s\x00]+~u', '', $string));
}

/**
 * Trim function that also removes non-breaking spaces.
 *
 * @throws PhpErrorException
 */
function rtrimNbsp(string $string): string
{
    return ns(\preg_replace('~[\s\x00]+$~u', '', $string));
}

/**
 * Trim function that also removes non-breaking spaces.
 *
 * @throws PhpErrorException
 */
function trimNbsp(string $string): string
{
    return ns(\preg_replace('~^[\s\x00]+|[\s\x00]+$~u', '', $string));
}

/**
 * Returns whether a URL is reachable.
 *
 * @return bool True if the URL has an HTTP OK status; otherwise false.
 */
function urlExists(string $url): bool
{
    try {
        $ch = fs(\curl_init($url));
        fs(\curl_setopt_array($ch, [
            \CURLOPT_HEADER => true,
            \CURLOPT_NOBODY => true,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => true,
        ]));
        fs(\curl_exec($ch));
        $http_code = \curl_getinfo($ch)['http_code'];
        $ch = null;
        return $http_code >= 200 && $http_code < 300;
    } catch (PhpErrorException) {
        return false;
    }
}

/**
 * Serializes URL parameters as a query string and adds them to a URL.
 *
 * @param $url URL. It must not already contain a query string.
 * @param array<string, mixed> $url_params URL parameters as an associative array.
 */
function createUrlWithQueryString(string $url, array $url_params): string
{
    if (\count($url_params) === 0) {
        return $url;
    } else {
        $querystring = \http_build_query($url_params, '', '&', \PHP_QUERY_RFC3986);
        return "{$url}?{$querystring}";
    }
}

/**
 * Retrieves the contents of a web resource as a string.
 *
 * @param $url
 * @param $timeout Maximum timeout (default 30)
 *
 * @throws \GuzzleHttp\Exception\GuzzleException
 */
function guzzleGetContents(string $url, int $timeout = 30): string
{
    $client = new \GuzzleHttp\Client(
        [
            'timeout' => $timeout,
            'verify' => false,
        ],
    );
    $resulte = $client->get($url);
    return $resulte->getBody()->getContents();
}

/**
 * Retrieves the size of a file at a URL.
 *
 * @param $url
 * @param $timeout Maximale timeout (standaard 30)
 *
 * @return float Size in bytes.
 *
 * @throws \GuzzleHttp\Exception\GuzzleException
 * @throws \RuntimeException If the Content-Length header is missing.
 * @throws \RuntimeException If the Content-Length header is invalid.
 */
function guzzleGetSize(string $url, int $timeout = 30): float
{
    $client = new \GuzzleHttp\Client(
        [
            'timeout' => $timeout,
            'verify' => false,
        ],
    );
    $response = $client->head($url);
    $lengths = $response->getHeader('Content-Length');
    if (\count($lengths) === 0) {
        throw new \RuntimeException("Header Content-Length ontbreekt in {$url}");
    }
    $length = $lengths[0];
    if (!\is_numeric($length)) {
        throw new \RuntimeException("Invalid Content-Length header in {$url}: {$length}");
    }
    return (float)$length;
}

/**
 * Processes a phone number as supplied by users.
 *
 * Punctuation is removed.
 *
 * Local numbers are converted to international format.
 *
 * Dutch numbers are checked for a valid prefix and length.
 *
 * @param string $phoneNumber Input.
 *
 * @return string The parsed phone number.
 *
 * @throws \RuntimeException For an invalid phone number.
 */
function parsePhoneNumber(string $phoneNumber): string
{
    if (\strlen($phoneNumber) < 4) {
        throw new \RuntimeException("Invalid phone number: \"{$phoneNumber}\"");
    }
    $phoneNumber = ns(\preg_replace('~[^+0-9]~', '', $phoneNumber));
    if (\substr($phoneNumber, 0, 2) === '00') {
        // Manual dial-out code
        $phoneNumber = '+' . \substr($phoneNumber, 2);
    }
    if ($phoneNumber[0] === '0') {
        // Local Dutch number
        $phoneNumber = '+31' . \substr($phoneNumber, 1);
    }
    if (\substr($phoneNumber, 0, 4) === '+310') {
        // Unnecessary zero after country code
        $phoneNumber = '+31' . \substr($phoneNumber, 4);
    }
    if (\substr($phoneNumber, 0, 3) === '+31') {
        // Dutch number
        if (fs(\preg_match('~^\+31([1-5][0-9]|6[1-5]|68|7[0-9]|80|82|84|85|87|88|91)[0-9]{7}$~', $phoneNumber)) === 1) {
            return $phoneNumber;
        } else {
            throw new \RuntimeException("Invalid phone number: \"{$phoneNumber}\"");
        }
    }
    if (fs(\preg_match('~^\+[0-9]{8,15}$~', $phoneNumber)) === 1) {
            // International number
            return $phoneNumber;
    } else {
        throw new \RuntimeException("Invalid phone number: \"{$phoneNumber}\"");
    }
}

/**
 * Inserts non-breaking spaces into a Dutch international phone number for
 * readability.
 *
 * @param $phoneNumber Original phone number
 */
function formatPhoneNumber(string $phoneNumber): string
{
    $patterns = [
        // Four-digit area codes
        '~^(\+31)((?:11|16|17|18|22|25|29|31|32|34|41|44|47|47|48|49|51|52|54|56|57|59|67|80|90)[0-9])([0-9]{2})([0-9]{2})([0-9]{2})$~',
        // One-digit area codes
        '~^(\+31)(6)([0-9]{2})([0-9]{2})([0-9]{2})([0-9]{2})$~',
        // Two-digit area codes
        '~^(\+31)([0-9]{2})([0-9]{3})([0-9]{2})([0-9]{2})$~',
    ];
    foreach ($patterns as $pattern) {
        $m = [];
        if (fs(\preg_match($pattern, $phoneNumber, $m))) {
            \array_shift($m);
            return \implode(' ', $m);
        }
    }
    return $phoneNumber;
}

/**
 * Returns the IP address of the submitter of a form.
 *
 * @return ?string IP address. This may be an IPv6 address. Null if no address
 * can be found.
 */
function getClientIp(): ?string
{
    if (!empty($_SERVER['HTTP_CLIENT_IP']) && \is_string($_SERVER['HTTP_CLIENT_IP'])) { //check ip from share internet
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && \is_string($_SERVER['HTTP_X_FORWARDED_FOR'])) { //to check ip is pass from proxy
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } elseif (!empty($_SERVER['REMOTE_ADDR']) && \is_string($_SERVER['REMOTE_ADDR'])) {
        return $_SERVER['REMOTE_ADDR'];
    } else {
        return null;
    }
}

/**
 * Replaces characters that are invalid in Windows filenames.
 *
 * Use this only for basenames, not for full paths, because the slash is
 * replaced.
 */
function replaceFilenameCharacters(string $string): string
{
    return \str_replace(
        ['<', '>', ':', '"', '/', '\\', '|', '?', '*'],
        ['﹤', '﹥', 'ː', '“', '⁄', '∖', '⼁', '﹖', '﹡'],
        $string,
    );
}

/**
 * Null_safe
 *
 * Wrapper function for functions that return null in case of an error.
 *
 * @template T
 *
 * @param T|null $value
 *
 * @return T
 *
 * @throws PhpErrorException If $value is null.
 */
function ns(mixed $value): mixed
{
    if ($value === null) {
        throw new PhpErrorException('Unexpected null value');
    }
    return $value;
}

/**
 * False_safe
 *
 * Wrapper function for functions that return false in case of an error.
 *
 * @template T
 *
 * @param T|false $value
 *
 * @return T
 *
 * @throws PhpErrorException If $value is false.
 */
function fs(mixed $value): mixed
{
    if ($value === false) {
        throw new PhpErrorException('Unexpected false value');
    }
    return $value;
}

/**
 * False_and_null_safe
 *
 * Wrapper function for functions that return false or null in case of an error.
 *
 * @template T
 *
 * @param T|false|null $value
 *
 * @return T
 *
 * @throws PhpErrorException If $value is false or null.
 */
function fns(mixed $value): mixed
{
    if ($value === false || $value === null) {
        throw new PhpErrorException(
            $value === false
                ? 'Unexpected false value'
                : 'Unexpected null value',
        );
    }
    return $value;
}

/**
 * Build and configure a PHPMailer instance for an email.
 *
 * @internal
 *
 * @param PHPMailer $mail The PHPMailer instance to configure
 * @param EmailAddress|list<EmailAddress>|string|list<string> $to List of
 * recipients
 * @param EmailAddress|string $from Sender address
 * @param string $subject Subject
 * @param string|null $text_message Plaintext message
 * @param string|\DOMDocument|null $html_message HTML message (optional)
 * @param list<array{
 *     path: string,
 *     filename?: string,
 *     mimetype?: string
 * }|string> $attachment_paths List of attachments as file paths. The filename
 * and mimetype are determined automatically if not provided.
 * @param list<array{
 *     data: string,
 *     filename: string,
 *     mimetype?: string
 * }> $attachment_data List of attachments as data
 * @param EmailAddress|list<EmailAddress>|string|list<string> $cc List of CC
 * recipients (optional)
 * @param EmailAddress|string|null $reply_to Reply-To address (optional)
 *
 * @throws \RuntimeException
 */
function buildMail(
    PHPMailer $mail,
    EmailAddress|array|string $to,
    EmailAddress|string $from,
    string $subject,
    ?string $text_message = null,
    string|\DOMDocument|null $html_message = null,
    array $attachment_paths = [],
    array $attachment_data = [],
    EmailAddress|array|string $cc = [],
    EmailAddress|string|null $reply_to = null,
): void {
    if (!\is_array($to)) {
        $to = [$to];
    }
    if (!\is_array($cc)) {
        $cc = [$cc];
    }

    if ($text_message === null && $html_message === null) {
        throw new \RuntimeException(
            'No plaintext or HTML message provided',
        );
    }

    if ($text_message === null) {
        if ($html_message instanceof \DOMDocument) {
            $text_message = $html_message->textContent ?? '';
        } else {
            $dom = new \DOMDocument();
            $dom->loadHTML($html_message);
            $text_message = $dom->textContent ?? '';
        }
    }

    if ($html_message instanceof \DOMDocument) {
        $html_message = fs($html_message->saveHTML());
    }

    $mail->isSendmail();

    $mail->CharSet = 'UTF-8';
    $mail->Encoding = '7bit';

    [$from_email, $from_name] = splitEmailAddress($from);
    $mail->setFrom($from_email, $from_name);

    foreach ($to as $address) {
        [$email, $name] = splitEmailAddress($address);
        $mail->addAddress($email, $name);
    }

    foreach ($cc as $address) {
        [$email, $name] = splitEmailAddress($address);
        $mail->addCC($email, $name);
    }

    if ($reply_to !== null) {
        [$email, $name] = splitEmailAddress($reply_to);
        $mail->addReplyTo($email, $name);
    }

    $mail->Subject = $subject;
    $mail->Body = $html_message ?? $text_message;
    $mail->AltBody = $text_message;

    $mail->isHTML($html_message !== null);

    addMailAttachmentPaths($mail, $attachment_paths);
    addMailAttachmentData($mail, $attachment_data);
}

/**
 * Send an email.
 *
 * @param EmailAddress|list<EmailAddress>|string|list<string> $to List of
 * recipients
 * @param EmailAddress|string $from Sender address
 * @param string $subject Subject
 * @param string|null $text_message Plaintext message
 * @param string|\DOMDocument|null $html_message HTML message (optional)
 * @param list<array{
 *     path: string,
 *     filename?: string,
 *     mimetype?: string
 * }|string> $attachment_paths List of attachments as file paths. The filename
 * and mimetype are determined automatically if not provided.
 * @param list<array{
 *     data: string,
 *     filename: string,
 *     mimetype?: string
 * }> $attachment_data List of attachments as data
 * @param EmailAddress|list<EmailAddress>|string|list<string> $cc List of CC
 * recipients (optional)
 * @param EmailAddress|string|null $reply_to Reply-To address (optional)
 *
 * @throws \RuntimeException
 */
function sendMail(
    EmailAddress|array|string $to,
    EmailAddress|string $from,
    string $subject,
    ?string $text_message = null,
    string|\DOMDocument|null $html_message = null,
    array $attachment_paths = [],
    array $attachment_data = [],
    EmailAddress|array|string $cc = [],
    EmailAddress|string|null $reply_to = null,
): void {
    $mail = new PHPMailer(true);

    try {
        buildMail(
            $mail,
            $to,
            $from,
            $subject,
            $text_message,
            $html_message,
            $attachment_paths,
            $attachment_data,
            $cc,
            $reply_to,
        );

        if (!$mail->send()) {
            throw new \RuntimeException();
        }
    } catch (\Throwable $e) {
        throw new \RuntimeException(
            "Failed to send email: {$mail->ErrorInfo}",
            $e->getCode(),
            $e,
        );
    }
}

/**
 * Adds attachments to a PHPMailer object using a list of file paths.
 * The filename and mimetype are determined automatically if not provided.
 *
 * @internal
 *
 * @param PHPMailer $mail The PHPMailer instance to add attachments to
 * @param list<array{
 *     path: string,
 *     filename?: string,
 *     mimetype?: string
 * }|string> $paths List of attachments as file paths
 */
function addMailAttachmentPaths(
    PHPMailer $mail,
    array $paths,
): void {
    foreach ($paths as $attachment) {
        if (\is_array($attachment)) {
            $path = $attachment['path'];
            $filename = $attachment['filename'] ?? '';
            $mimetype = $attachment['mimetype'] ?? null;
        } else {
            $path = $attachment;
            $filename = '';
            $mimetype = null;
        }

        if (!isset($mimetype)) {
            $mimetype = \mime_content_type($path);
            if ($mimetype === false) {
                $mimetype = 'application/octet-stream';
            }
        }

        $mail->addAttachment(
            $path,
            $filename,
            type: $mimetype,
        );
    }
}

/**
 * Adds attachments to a PHPMailer object using raw data.
 * The filename is required; mimetype is determined automatically if not
 * provided.
 *
 * @internal
 *
 * @param PHPMailer $mail The PHPMailer instance to add attachments to
 * @param list<array{
 *     data: string,
 *     filename: string,
 *     mimetype?: string
 * }> $data_list List of attachments as data
 */
function addMailAttachmentData(
    PHPMailer $mail,
    array $data_list,
): void {
    foreach ($data_list as $item) {
        $data = $item['data'];
        $filename = $item['filename'];
        $mimetype = $item['mimetype'] ?? null;

        if (!isset($mimetype)) {
            try {
                $mimetype = blobMimeContentType($data);
            } catch (PhpErrorException) {
                $mimetype = 'application/octet-stream';
            }
        }

        $mail->addStringAttachment(
            $data,
            $filename,
            type: $mimetype,
        );
    }
}

/**
 * Splits an EmailAddress object or string into an email address and name.
 * The name is optional; if only a string is provided, the name is empty.
 *
 * @internal
 *
 * @return array{
 *     0: string,
 *     1: string
 * } Email, name
 */
function splitEmailAddress(EmailAddress|string $address): array
{
    if ($address instanceof EmailAddress) {
        return [$address->email, $address->name];
    }

    return [$address, ''];
}

/**
 * Throws an InvalidArgumentException if the given object is not an instance of
 * the specified class.
 *
 * @template T of object
 *
 * @param class-string<T> $class_name
 *
 * @return T
 */
function is(object $object, string $class_name): object
{
    if (!\is_a($object, $class_name)) {
        throw new \InvalidArgumentException("Object is not an instance of {$class_name}");
    }
    return $object;
}

/**
 * Implementation of the array_first function for PHP versions < 8.5
 * Use the native function on PHP >= 8.5
 *
 * @template K
 * @template V
 *
 * @param array<K, V> $array
 *
 * @return V|null
 */
#[\Deprecated(since: '8.5')]
function array_first(array $array)
{
    return $array ? $array[array_key_first($array)] : null;
}

/**
 * Implementation of the array_last function for PHP versions < 8.5
 * Use the native function on PHP >= 8.5
 *
 * @template K
 * @template V
 *
 * @param array<K, V> $array
 *
 * @return V|null
 */
#[\Deprecated(since: '8.5')]
function array_last(array $array)
{
    return $array ? $array[array_key_last($array)] : null;
}

/**
 * Returns the username of the POSIX user running the script.
 */
function getPosixUser(): string
{
    return fs(posix_getpwuid(posix_geteuid()))['name'];
}

/**
 * Returns the username of the Apache user.
 *
 * @return 'www-data'|'apache'
 */
function getApacheUser(): string
{
    if (posix_getpwnam('www-data') !== false) {
        return 'www-data';
    }
    if (posix_getpwnam('apache') !== false) {
        return 'apache';
    }
    throw new \RuntimeException('No Apache user found.');
}

/**
 * Sets the following permissions:
 * - Read, write, and execute for the CLI user
 * - Read, write, and execute for the Apache user
 * - Default ACLs (same as above) for new files and directories within the
 * specified directory
 *
 * @param $dir The directory to set ACLs on.
 * @param $recursive Whether to apply the ACLs recursively to subdirectories and
 * files (default: false).
 */
function setApacheACL(string $dir, bool $recursive = false): void
{
    $cliUser = getPosixUser();
    $apacheUser = getApacheUser();

    $acl = "u:{$cliUser}:rwX,u:{$apacheUser}:rwX,d:u:{$cliUser}:rwX,d:u:{$apacheUser}:rwX";

    $recursiveFlag = $recursive ? '--recursive' : '';

    $commandArray = [
        'setfacl',
        $recursiveFlag,
        '-m',
        escapeshellarg($acl),
        escapeshellarg($dir),
        '2>&1',
    ];

    $command = implode(' ', $commandArray);

    exec($command, $output, $exitCode);

    if ($exitCode !== 0) {
        throw new \RuntimeException(implode("\n", $output));
    }
}
