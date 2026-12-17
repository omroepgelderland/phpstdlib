<?php

declare(strict_types=1);

namespace gldstdlib;

use gldstdlib\exception\EmptyFileException;
use gldstdlib\exception\FilesystemException;

/**
 * Abstraction layer for Amazon S3 and the Blue Billywig CDN.
 *
 * @phpstan-type ConfigObjectType object{
 *     version: string,
 *     region: string,
 *     access_key_id: string,
 *     secret_access_key: string,
 *     bucket_name: string,
 *     media_root: string,
 *     url_root: string
 * }
 * @phpstan-type ConfigArrayType array{
 *     version: string,
 *     region: string,
 *     access_key_id: string,
 *     secret_access_key: string,
 *     bucket_name: string,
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
    private readonly string $bucket_name;

    /**
     * Base path on the CDN where media is stored.
     */
    public readonly string $media_root;

    /**
     * Public base URL for media on the CDN.
     */
    public readonly string $url_root;
    private bool $is_stream_wrapper_registered;

    /**
     * Creates an API connection object.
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
        $this->bucket_name = $config_data->bucket_name;
        $this->media_root = $config_data->media_root;
        $this->url_root = $config_data->url_root;
        $this->is_stream_wrapper_registered = false;
    }

    /**
     * Returns the SDK object.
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
     * Returns the S3 client object.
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
     * Returns the public URL for a location on the CDN.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @return string Public URL.
     */
    public function getUrl(string $remote_path): string
    {
        $url_path = \implode(
            '/',
            \array_map(
                static fn($v) => \rawurlencode($v),
                \explode('/', $this->getFullPath($remote_path)),
            ),
        );
        return pathJoin(
            $this->url_root,
            $url_path,
        );
    }

    /**
     * Uploads a file.
     *
     * @param $local_path Local source file. This must be a regular file.
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     * @param $is_publiek
     * @param $content_type
     * @param $attempts Number of times to retry the upload after errors.
     * @param ?callable(int, int): void $progress_callback Optional callback function.
     * Callback parameters:
     * 1. int Total number of bytes
     * 2. int Number of bytes uploaded so far
     * @param $progress_callback
     * @param $state Status of the earlier failed upload (for recursion only)
     *
     * @return \Aws\Result<string, mixed> Result object
     *
     * @throws EmptyFileException If the local file is empty.
     * @throws \Exception For upload errors
     * @throws FilesystemException If the local file is not a regular file.
     */
    public function upload(
        string $local_path,
        string $remote_path,
        bool $is_publiek = true,
        ?string $content_type = null,
        int $attempts = 5,
        ?callable $progress_callback = null,
        \Aws\Multipart\UploadState|null $state = null,
    ): \Aws\Result {
        $full_remote_path = $this->getFullPath($remote_path);
        if (!\is_file($local_path)) {
            throw new FilesystemException(
                "\"{$local_path}\" is not a regular file",
            );
        }
        if (\filesize($local_path) === 0) {
            \clearstatcache(true);
            if (\filesize($local_path) === 0) {
                throw new EmptyFileException(
                    "\"{$local_path}\" is an empty file",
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
            'bucket' => $this->bucket_name,
            'key' => $full_remote_path,
            'acl' => $acl,
            'before_upload' => static fn(\Aws\Command $command) => \gc_collect_cycles(),
            'params' => $sub_params,
        ];
        if (isset($state)) {
            $parameters['state'] = $state;
        }
        if (isset($progress_callback)) {
            $progress = new S3MultipartProgress(fs(\filesize($local_path)), $progress_callback);
            $parameters['before_upload'] = [$progress, 'beforeUpload'];
        }
        $uploader = new \Aws\S3\MultipartUploader(
            $this->getClient(),
            $local_path,
            $parameters,
        );
        try {
            return $uploader->upload();
        } catch (\Aws\Exception\MultipartUploadException $e) {
            if ($attempts === 0) {
                $this->getClient()->abortMultipartUpload($e->getState()->getId());
                throw $e;
            } else {
                $this->log->notice(
                    'S3::upload("%s", "%s") failed. Try again.',
                    $local_path,
                    $full_remote_path,
                );
                return $this->upload(
                    $local_path,
                    $remote_path,
                    $is_publiek,
                    $content_type,
                    $attempts - 1,
                    $progress_callback,
                    $e->getState(),
                );
            }
        }
    }

    /**
     * Downloads a file.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     * @param $local_path Local destination file.
     * @param $overwrite Whether the local file may be overwritten (default true)
     *
     * @return \Aws\Result<string, mixed> Result object
     *
     * @throws \Aws\S3\Exception\S3Exception If the path does not exist on the CDN
     * @throws \Exception For download errors
     * @throws FilesystemException If the local file cannot be written or may not be written
     */
    public function download(
        string $remote_path,
        string $local_path,
        bool $overwrite = true,
    ): \Aws\Result {
        if (!$overwrite && \file_exists($local_path)) {
            throw new FilesystemException(\sprintf('"%s" already exists', $local_path));
        }
        return $this->getClient()->getObject([
            'Bucket' => $this->bucket_name,
            'Key' => $this->getFullPath($remote_path),
            'SaveAs' => $local_path,
        ]);
    }

    /**
     * Returns the stream wrapper and enables streaming.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     */
    public function getStreamWrapper(string $remote_path): string
    {
        if (!$this->is_stream_wrapper_registered) {
            $this->getClient()->registerStreamWrapper();
        }
        return \sprintf(
            's3://%s/%s',
            $this->bucket_name,
            $this->getFullPath($remote_path),
        );
    }

    /**
     * Returns the contents of a file as a string.
     *
     * @param $remote_path Path on the CDN
     *
     * @return string Data
     */
    public function getContents(string $remote_path): string
    {
        return fs(file_get_contents($this->getStreamWrapper($remote_path)));
    }

    /**
     * Writes string contents to a file.
     *
     * @param $remote_path Path on the CDN
     * @param $data Data
     *
     * @return int Number of bytes written
     */
    public function putContents(string $remote_path, mixed $data): int
    {
        return fs(\file_put_contents($this->getStreamWrapper($remote_path), $data));
    }

    /**
     * Downloads a file from the CDN to a local temporary file.
     *
     * @param $remote_path Path on the CDN
     * @param $prefix First part of the generated filename. Default: 's3'.
     *
     * @return string Path to the temporary file.
     */
    public function downloadTempFile(string $remote_path, string $prefix = 's3'): string
    {
        $temp_file = \tempnam(\sys_get_temp_dir(), $prefix);
        $this->download($remote_path, $temp_file);
        return $temp_file;
    }

    /**
     * Returns whether a file exists on the CDN.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     */
    public function exists(string $remote_path): bool
    {
        return $this->getClient()->doesObjectExist(
            $this->bucket_name,
            $this->getFullPath($remote_path),
        );
    }

    /**
     * Deletes an object on the CDN.
     * Does nothing if the path does not exist.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @return \Aws\Result<string, mixed>
     */
    public function delete(string $remote_path): \Aws\Result
    {
        return $this->getClient()->deleteObject([
            'Bucket' => $this->bucket_name,
            'Key' => $this->getFullPath($remote_path),
        ]);
    }

    /**
     * Recursively deletes a directory and all its contents on the CDN.
     * Does nothing if the path does not exist.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @throws \Aws\S3\Exception\DeleteMultipleObjectsException
     */
    public function batchDelete(string $remote_path): void
    {
        $delete = \Aws\S3\BatchDelete::fromListObjects($this->getClient(), [
            'Bucket' => $this->bucket_name,
            'Prefix' => $this->getFullPath($remote_path),
        ]);
        $delete->delete();
    }

    /**
     * Copies a file between CDN locations.
     * Files only; directories are not supported.
     *
     * @param $remote_src Source path on the CDN.
     * @param $remote_dst Destination path on the CDN.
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
                'Bucket' => $this->bucket_name,
                'Key' => $this->getFullPath($remote_src),
            ],
            [
                'Bucket' => $this->bucket_name,
                'Key' => $this->getFullPath($remote_dst),
            ],
            self::ACL_PUBLIC,
        );
        return $copier->copy();
    }

    /**
     * Synchronizes one directory with another directory on the CDN.
     *
     * All files in the source that do not yet exist in the destination are copied.
     * Files with the same name but different contents are overwritten.
     *
     * Files in the destination that do not exist in the source are deleted.
     *
     * Directories are ignored. Directories are created when they contain files that
     * are copied. Empty directories are not deleted.
     *
     * @param $remote_src Source directory
     * @param $remote_dst Destination directory
     */
    public function remoteSync(string $remote_src, string $remote_dst): void
    {
        $remote_src = \rtrim($this->getFullPath($remote_src), '/') . '/';
        $remote_dst = \rtrim($this->getFullPath($remote_dst), '/') . '/';
        // List of source files
        $source_list = $this->remoteSyncGetList($remote_src);
        // List of destination files
        $destination_list = $this->remoteSyncGetList($remote_dst);
        // Filtering
        // Files that exist in src but not dst, or have different checksums in both.
        // These are copied.
        $new_source_list = \array_diff_key($source_list, $destination_list);
        // Files that exist in dst but not src, or have different checksums in both.
        $old_destination_list = \array_diff_key($destination_list, $source_list);
        // Files that exist in dst but not src.
        // These are deleted.
        $old_destination_list = \array_diff($old_destination_list, $new_source_list);
        // Copy source files
        foreach ($new_source_list as $item) {
            $this->remoteCopy($remote_src . $item, $remote_dst . $item);
        }
        // Delete destination files
        foreach ($old_destination_list as $item) {
            $this->delete($remote_dst . $item);
        }
    }

    /**
     * @return array<string,string>
     */
    private function remoteSyncGetList(string $root_path, bool $include_directories = false): array
    {
        $root_path = \rtrim($root_path, '/') . '/';
        $list = [];
        /**
         * @var iterable<array{
         *     Contents: list<array{
         *         Key: string,
         *         ETag: string,
         *     }>
         * }> $objects
         */
        $objects = $this->getClient()->getPaginator('ListObjects', [
            'Bucket' => $this->bucket_name,
            'Prefix' => $root_path,
        ]);
        foreach ($objects as ['Contents' => $object_contents]) {
            foreach ($object_contents as $contents) {
                $key = $contents['Key'];
                $key = \substr($contents['Key'], \strlen($root_path));
                $etag = \str_replace('"', '', $contents['ETag']);
                if (!$include_directories && \substr($key, -1) === '/') {
                    continue;
                }
                $hash = \sprintf(
                    '%s%s',
                    $etag,
                    $key,
                );
                $list[$hash] = $key;
            }
        }
        return $list;
    }

    /**
     * Renames or moves a file at a CDN location.
     * Files only; directories are not supported.
     * Paths: Start with a slash for an absolute path; omit it for a path
     * relative to the project directory.
     *
     * @param $old_path Old path.
     * @param $new_path New path.
     */
    public function remoteRename(string $old_path, string $new_path): void
    {
        \rename(
            $this->getStreamWrapper($old_path),
            $this->getStreamWrapper($new_path),
        );
    }

    /**
     * Returns the complete path on the CDN.
     *
     * @param $path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @return string Complete path.
     */
    private function getFullPath(string $path): string
    {
        if (\str_starts_with($path, '/')) {
            return \ltrim($path, '/');
        } else {
            return pathJoin($this->media_root, $path);
        }
    }

    /**
     * Returns the metadata for a file on the CDN.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @return \Aws\Result<string, mixed>
     */
    public function getMetadata(string $remote_path): \Aws\Result
    {
        return $this->getClient()->headObject([
            'Bucket' => $this->bucket_name,
            'Key' => $this->getFullPath($remote_path),
        ]);
    }

    /**
     * Returns the size of a file on the CDN.
     *
     * @param $remote_path Path on the CDN. Start with a slash for an absolute path;
     * omit it for a path relative to the project directory.
     *
     * @throws \RuntimeException
     */
    public function getFilesize(string $remote_path): int
    {
        $res = $this->getMetadata($remote_path)->get('ContentLength');
        if (\is_int($res)) {
            return $res;
        } else {
            throw new \RuntimeException();
        }
    }
}
