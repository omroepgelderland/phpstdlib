<?php

declare(strict_types=1);

namespace gldstdlib;

use gldstdlib\exception\EmptyFileException;
use gldstdlib\exception\FilesystemException;

/**
 * Abstractielaag voor Amazon S3 Blue Billywig CDN.
 *
 * @phpstan-type ConfigObjectType object{
 *     version: string,
 *     region: string,
 *     access_key_id: string,
 *     secret_access_key: string,
 *     bucket_naam: string,
 *     media_root: string,
 *     url_root: string
 * }
 * @phpstan-type ConfigArrayType array{
 *     version: string,
 *     region: string,
 *     access_key_id: string,
 *     secret_access_key: string,
 *     bucket_naam: string,
 *     media_root: string,
 *     url_root: string
 * }
 */
class S3
{
    public const ACL_PRIVATE = 'private';
    public const ACL_PUBLIC = 'public-read';

    private \Aws\Sdk $sdk;
    private \Aws\S3\S3Client $sdk_s3;
    private readonly string $version;
    private readonly string $region;
    private readonly string $access_key_id;
    private readonly string $secret_access_key;
    private readonly string $bucket_naam;

    /**
     * Het basispad op het CDN waar de media staat.
     */
    public readonly string $media_root;

    /**
     * De publieke basis-URL voor media op het CDN.
     */
    public readonly string $url_root;
    private bool $is_stream_wrapper_registered;

    /**
     * Maakt een API koppelingobject
     *
     * @param ConfigObjectType|ConfigArrayType $config_data Configuratie
     */
    public function __construct(
        private Log $log,
        object|array $config_data,
    ) {
        if (\is_array($config_data)) {
            $config_data = (object)$config_data;
        }
        $this->version = $config_data->version;
        $this->region = $config_data->region;
        $this->access_key_id = $config_data->access_key_id;
        $this->secret_access_key = $config_data->secret_access_key;
        $this->bucket_naam = $config_data->bucket_naam;
        $this->media_root = $config_data->media_root;
        $this->url_root = $config_data->url_root;
        $this->is_stream_wrapper_registered = false;
    }

    /**
     * Geeft het SDK object.
     */
    private function getSdk(): \Aws\Sdk
    {
        return $this->sdk ??= new \Aws\Sdk([
            'version' => $this->version,
            'region' => $this->region,
            'credentials' => $this->getCredentials(),
        ]);
    }

    /**
     * Geeft het S3 clientobject.
     */
    private function getClient(): \Aws\S3\S3Client
    {
        return $this->sdk_s3 ??= $this->getSdk()->createS3();
    }

    /**
     * @return array{
     *     key: string,
     *     secret: string
     * }
     */
    private function getCredentials(): array
    {
        return [
            'key' => $this->access_key_id,
            'secret' => $this->secret_access_key,
        ];
    }

    /**
     * Geeft de publieke URL naar een locatie op het CDN.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @return string Publieke URL.
     */
    public function getUrl(string $remote_pad): string
    {
        $url_pad = \implode(
            '/',
            \array_map(
                static fn($v) => \rawurlencode($v),
                \explode('/', $this->getFullPath($remote_pad)),
            ),
        );
        return pathJoin(
            $this->url_root,
            $url_pad,
        );
    }

    /**
     * Upload een bestand.
     *
     * @param $lokaal_pad Lokaal bronbestand. Dit moet een regulier bestand
     * zijn.
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     * @param $is_publiek
     * @param $content_type
     * @param $pogingen Aantal keer dat de upload herhaald wordt bij fouten.
     * @param ?callable(int, int): void $progress_callback Callbackfunctie
     * (optioneel)
     * Callback parameters:
     * 1. int totaal aantal bytes
     * 2. int tot nu toe geüploade bytes.
     * @param $progress_callback
     * @param $state Status van de eerder mislukte upload (alleen voor recursie)
     *
     * @return \Aws\Result<string, mixed> Resultaatobject
     *
     * @throws EmptyFileException Als het lokale bestand leeg is.
     * @throws \Exception Bij uploadfouten
     * @throws FilesystemException Als het lokale bestand geen regulier bestand
     * is.
     */
    public function upload(
        string $lokaal_pad,
        string $remote_pad,
        bool $is_publiek = true,
        ?string $content_type = null,
        int $pogingen = 5,
        ?callable $progress_callback = null,
        \Aws\Multipart\UploadState|null $state = null,
    ): \Aws\Result {
        $volledig_remote_pad = $this->getFullPath($remote_pad);
        if (!\is_file($lokaal_pad)) {
            throw new FilesystemException(
                "\"{$lokaal_pad}\" kan niet worden herkend als regulier bestand",
            );
        }
        if (\filesize($lokaal_pad) === 0) {
            \clearstatcache(true);
            if (\filesize($lokaal_pad) === 0) {
                throw new EmptyFileException(
                    "\"{$lokaal_pad}\" is een leeg bestand",
                );
            }
        }
        $acl = $is_publiek
            ? self::ACL_PUBLIC
            : self::ACL_PRIVATE;
        $sub_params = [];
        if (isset($content_type)) {
            $sub_params['ContentType'] = $content_type;
        }
        $parameters = [
            'bucket' => $this->bucket_naam,
            'key' => $volledig_remote_pad,
            'acl' => $acl,
            'before_upload' => static fn(\Aws\Command $command) => \gc_collect_cycles(),
            'params' => $sub_params,
        ];
        if (isset($state)) {
            $parameters['state'] = $state;
        }
        if (isset($progress_callback)) {
            $progress = new S3MultipartProgress(fs(\filesize($lokaal_pad)), $progress_callback);
            $parameters['before_upload'] = [$progress, 'beforeUpload'];
        }
        $uploader = new \Aws\S3\MultipartUploader(
            $this->getClient(),
            $lokaal_pad,
            $parameters,
        );
        try {
            return $uploader->upload();
        } catch (\Aws\Exception\MultipartUploadException $e) {
            if ($pogingen === 0) {
                $this->getClient()->abortMultipartUpload($e->getState()->getId());
                throw $e;
            } else {
                $this->log->notice(
                    'S3::upload("%s", "%s") mislukt. Doe nog een poging.',
                    $lokaal_pad,
                    $volledig_remote_pad,
                );
                return $this->upload(
                    $lokaal_pad,
                    $remote_pad,
                    $is_publiek,
                    $content_type,
                    $pogingen - 1,
                    $progress_callback,
                    $e->getState(),
                );
            }
        }
    }

    /**
     * Download een bestand.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     * @param $lokaal_pad Lokaal doelbestand.
     * @param $overschrijven Of het lokale bestand mag worden overschreven
     * (standaard true)
     *
     * @return \Aws\Result<string, mixed> Resultaatobject
     *
     * @throws \Aws\S3\Exception\S3Exception Als het pad op het CDN niet bestaat
     * @throws \Exception Bij downloadfouten
     * @throws FilesystemException Als het lokale bestand niet kan of mag worden
     * geschreven
     */
    public function download(
        string $remote_pad,
        string $lokaal_pad,
        bool $overschrijven = true,
    ): \Aws\Result {
        if (!$overschrijven && \file_exists($lokaal_pad)) {
            throw new FilesystemException(\sprintf('"%s" bestaat al', $lokaal_pad));
        }
        return $this->getClient()->getObject([
            'Bucket' => $this->bucket_naam,
            'Key' => $this->getFullPath($remote_pad),
            'SaveAs' => $lokaal_pad,
        ]);
    }

    /**
     * Geeft de stream wrapper en zet streaming aan
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     */
    public function getStreamWrapper(string $remote_pad): string
    {
        if (!$this->is_stream_wrapper_registered) {
            $this->getClient()->registerStreamWrapper();
        }
        return \sprintf(
            's3://%s/%s',
            $this->bucket_naam,
            $this->getFullPath($remote_pad),
        );
    }

    /**
     * Geef de inhoud van een bestand als string
     *
     * @param $remote_pad Pad op het CDN
     *
     * @return string Data
     */
    public function getContents(string $remote_pad): string
    {
        return fs(file_get_contents($this->getStreamWrapper($remote_pad)));
    }

    /**
     * Zet de inhoud van een string in een bestand.
     *
     * @param $remote_pad Pad op het cdn
     * @param $data Data
     *
     * @return int Het aantal geschreven bytes
     */
    public function putContents(string $remote_pad, mixed $data): int
    {
        return fs(\file_put_contents($this->getStreamWrapper($remote_pad), $data));
    }

    /**
     * Download een bestand van het CDN naar een lokaal tijdelijk bestand.
     *
     * @param $remote_pad Pad op het CDN
     * @param $prefix Eerste deel van de gegenereerde bestandsnaam.
     * Standaard 's3'.
     *
     * @return string Pad naar het tijdelijke bestand.
     */
    public function downloadTempFile(string $remote_pad, string $prefix = 's3'): string
    {
        $temp_bestand = \tempnam(\sys_get_temp_dir(), $prefix);
        $this->download($remote_pad, $temp_bestand);
        return $temp_bestand;
    }

    /**
     * Geeft aan of een bestand bestaat op het CDN.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     */
    public function exists(string $remote_pad): bool
    {
        return $this->getClient()->doesObjectExist(
            $this->bucket_naam,
            $this->getFullPath($remote_pad),
        );
    }

    /**
     * Verwijdert een object op het CDN.
     * Doet niets als het pad niet bestaat.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @return \Aws\Result<string, mixed>
     */
    public function delete(string $remote_pad): \Aws\Result
    {
        return $this->getClient()->deleteObject([
            'Bucket' => $this->bucket_naam,
            'Key' => $this->getFullPath($remote_pad),
        ]);
    }

    /**
     * Verwijdert een map recursief met alle inhoud op het CDN.
     * Doet niets als het pad niet bestaat.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een bsoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @throws \Aws\S3\Exception\DeleteMultipleObjectsException
     */
    public function batchDelete(string $remote_pad): void
    {
        $delete = \Aws\S3\BatchDelete::fromListObjects($this->getClient(), [
            'Bucket' => $this->bucket_naam,
            'Prefix' => $this->getFullPath($remote_pad),
        ]);
        $delete->delete();
    }

    /**
     * Kopieer een bestand van een cdn-locatie naar een cdn-locatie.
     * Alleen voor bestanden, niet voor mappen.
     *
     * @param $remote_src Bronpad op het CDN.
     * @param $remote_dst Doelpad op het CDN.
     *
     * @return \Aws\Result<string, mixed>
     *
     * @throws \Aws\Exception\MultipartUploadException
     * @throws \Aws\S3\Exception\S3Exception
     */
    public function remoteCopy(string $remote_src, string $remote_dst): \Aws\Result
    {
        $copier = new \Aws\S3\ObjectCopier(
            $this->getClient(),
            [
                'Bucket' => $this->bucket_naam,
                'Key' => $this->getFullPath($remote_src),
            ],
            [
                'Bucket' => $this->bucket_naam,
                'Key' => $this->getFullPath($remote_dst),
            ],
            self::ACL_PUBLIC,
        );
        return $copier->copy();
    }

    /**
     * Synchroniseert een map met een andere map op het CDN.
     *
     * Alle bestanden uit de bron die nog niet bestaan in het doel worden ge-
     * kopieerd. Bestanden met dezelfde naam maar met een andere inhoud worden
     * overschreven.
     *
     * Bestanden in het doel die niet bestaan in de bron worden verwijderd.
     *
     * Mappen worden genegeerd. Er worden mappen aangemaakt als daar bestanden
     * in staan die worden gekopieerd. Lege mappen worden niet verwijderd.
     *
     * @param $remote_src Bronmap
     * @param $remote_dst Doelmap
     */
    public function remoteSync(string $remote_src, string $remote_dst): void
    {
        $remote_src = \rtrim($this->getFullPath($remote_src), '/') . '/';
        $remote_dst = \rtrim($this->getFullPath($remote_dst), '/') . '/';
        // Lijst met bestanden src
        $src_lijst = $this->remoteSyncGetList($remote_src);
        // Lijst met bestanden dst
        $dst_lijst = $this->remoteSyncGetList($remote_dst);
        // Filteren
        // Bestanden die bestaan in src maar niet in dst, of in beide bestaan met een andere checksum.
        // Deze worden gekopieerd.
        $src_lijst_nieuw = \array_diff_key($src_lijst, $dst_lijst);
        // Bestanden die bestaan in dst maar niet in src, of in beide bestaan met een andere checksum.
        $dst_lijst_oud = \array_diff_key($dst_lijst, $src_lijst);
        // Bestanden die bestaan in dst maar niet in src.
        // Deze worden verwijderd.
        $dst_lijst_oud = \array_diff($dst_lijst_oud, $src_lijst_nieuw);
        // Kopieren bestanden src
        foreach ($src_lijst_nieuw as $item) {
            $this->remoteCopy($remote_src . $item, $remote_dst . $item);
        }
        // Verwijderen bestanden dst
        foreach ($dst_lijst_oud as $item) {
            $this->delete($remote_dst . $item);
        }
    }

    /**
     * @return array<string,string>
     */
    private function remoteSyncGetList(string $root_pad, bool $inclusief_mappen = false): array
    {
        $root_pad = \rtrim($root_pad, '/') . '/';
        $lijst = [];
        /**
         * @var iterable<array{
         *     Contents: list<array{
         *         Key: string,
         *         ETag: string,
         *     }>
         * }> $objects
         */
        $objects = $this->getClient()->getPaginator('ListObjects', [
            'Bucket' => $this->bucket_naam,
            'Prefix' => $root_pad,
        ]);
        foreach ($objects as ['Contents' => $object_contents]) {
            foreach ($object_contents as $contents) {
                $key = $contents['Key'];
                $key = \substr($contents['Key'], \strlen($root_pad));
                $etag = \str_replace('"', '', $contents['ETag']);
                if (!$inclusief_mappen && \substr($key, -1) === '/') {
                    continue;
                }
                $hash = \sprintf(
                    '%s%s',
                    $etag,
                    $key,
                );
                $lijst[$hash] = $key;
            }
        }
        return $lijst;
    }

    /**
     * Hernoem of verplaatst een bestand op de cdn-locatie.
     * Alleen voor bestanden, niet voor mappen.
     * Paden: Begin met slash voor een absoluut pad, zonder slash voor relatief
     * aan de projectmap.
     *
     * @param $oud_pad Pad.
     * @param $nieuw_pad Pad.
     */
    public function remoteRename(string $oud_pad, string $nieuw_pad): void
    {
        \rename(
            $this->getStreamWrapper($oud_pad),
            $this->getStreamWrapper($nieuw_pad),
        );
    }

    /**
     * Geeft het volledige pad op het CDN.
     *
     * @param $pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @return string Volledig pad.
     */
    private function getFullPath(string $pad): string
    {
        if (\str_starts_with($pad, '/')) {
            return \ltrim($pad, '/');
        } else {
            return pathJoin($this->media_root, $pad);
        }
    }

    /**
     * Geeft de metadata van een bestand op het CDN.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @return \Aws\Result<string, mixed>
     */
    public function getMetadata(string $remote_pad): \Aws\Result
    {
        return $this->getClient()->headObject([
            'Bucket' => $this->bucket_naam,
            'Key' => $this->getFullPath($remote_pad),
        ]);
    }

    /**
     * Geeft de grootte van een bestand op het CDN.
     *
     * @param $remote_pad Pad op het CDN. Begin met slash voor een absoluut pad,
     * zonder slash voor relatief aan de projectmap.
     *
     * @throws \RuntimeException
     */
    public function getFilesize(string $remote_pad): int
    {
        $res = $this->getMetadata($remote_pad)->get('ContentLength');
        if (\is_int($res)) {
            return $res;
        } else {
            throw new \RuntimeException();
        }
    }
}
