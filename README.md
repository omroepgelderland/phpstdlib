# phpstdlib
Shared PHP functions

## Breaking changes in 4.0.0

- library name changed from omroepgelderland/phpstdlib to omroepgelderland/stdlib
- namespace changed from gldstdlib to OmroepGelderland\Stdlib

### Removed classes without replacement

- DB
- DBIterator
- DBObjectIterator
- SQLDataTooLongException
- SQLDupEntryException
- SQLException
- SQLLockDeadlockException
- SQLNoDefaultForFieldException
- SQLNoResultException
- SQLServerGoneException

### Replace deleted classes:

- CompileErrorException → PhpErrorException
- CompileWarningErrorException → PhpErrorException
- CoreErrorException → PhpErrorException
- CoreWarningErrorException → PhpErrorException
- DeprecatedErrorException → PhpErrorException
- ErrorErrorException → PhpErrorException
- GLDException → \RuntimeException
- NoticeErrorException → PhpErrorException
- ParseErrorException → PhpErrorException
- RecoverableErrorException → PhpErrorException
- safe\CurlException → PhpErrorException
- safe\DirException → PhpErrorException
- safe\FileinfoException → PhpErrorException
- safe\FtpException → PhpErrorException
- safe\IconvException → PhpErrorException
- safe\JsonException → PhpErrorException
- safe\LdapException → PhpErrorException
- safe\PcreException → PhpErrorException
- safe\SafeException → PhpErrorException
- StrictErrorException → PhpErrorException
- UserDeprecatedErrorException → PhpErrorException
- UserErrorException → PhpErrorException
- UserNoticeErrorException → PhpErrorException
- UserWarningErrorException → PhpErrorException
- WarningErrorException → PhpErrorException

`EmptyFileException`, `HTTPException`, `NullException`, `TypeException`,
`YourlsException`, and `MxfConverterException` now extend `\RuntimeException`
directly instead of `GLDException`. Catch these specific exceptions or
`\RuntimeException`; catching `GLDException` is no longer possible.

### Renamed classes:

- FFMpegMXFFormat → FFMpegMxfFormat
- MXFOmzetter → MxfConverter
- MXFOmzetterException → MxfConverterException
- safe\FilesystemException → exception\FilesystemException

### Deleted functions:

- exception_error_handler_plus()
- safe\curl_exec()
- safe\curl_getinfo()
- safe\curl_init()
- safe\curl_setopt_array()
- safe\curl_setopt()
- safe\fclose()
- safe\file_get_contents()
- safe\file_put_contents()
- safe\filesize()
- safe\fopen()
- safe\fread()
- safe\ftp_connect()
- safe\ftp_ssl_connect()
- safe\fwrite()
- safe\iconv()
- safe\json_decode()
- safe\json_encode()
- safe\ldap_bind()
- safe\ldap_get_entries()
- safe\ldap_get_option()
- safe\ldap_search()
- safe\ldap_set_option()
- safe\mime_content_type()
- safe\preg_match()
- safe\preg_replace()
- safe\rewind()
- safe\scandir()

### Renamed functions:

- add_mail_attachment_data() → addMailAttachmentData()
- add_mail_attachment_paths() → addMailAttachmentPaths()
- batch_delete() → batchDelete()
- blob_mime_content_type() → blobMimeContentType()
- bool_null_val() → boolNullVal()
- build_mail() → buildMail()
- download_tempbestand() → downloadTempFile()
- EmailAddress::create_address_list() → EmailAddress::createAddressList()
- exception_error_handler() → exceptionErrorHandler()
- fclose_safe() → fcloseSafe()
- filter_bool_array() → filterBoolArray()
- filter_bool() → filterBool()
- filter_float_array() → filterFloatArray()
- filter_float() → filterFloat()
- filter_int_array() → filterIntArray()
- filter_int() → filterInt()
- filter_number() → filterNumber()
- float_null_val() → floatNullVal()
- format_bytes_afgerond() → formatBytesRounded()
- format_telefoonnummer() → formatPhoneNumber()
- genereer_random_string() → generateRandomString()
- get_client_ip() → getClientIp()
- get_contents() → getContents()
- get_extensie_uit_type() → getExtensionFromType()
- get_filesize() → getFilesize()
- get_metadata() → getMetadata()
- get_running_script_path() → getRunningScriptPath()
- get_stream_wrapper() → getStreamWrapper()
- get_tijdzone() → getTimeZone()
- guzzle_get_contents() → guzzleGetContents()
- guzzle_get_size() → guzzleGetSize()
- ingest_scandir() → ingestScandir()
- int_null_val() → intNullVal()
- is_bestand_klaar() → isFileReady()
- is_browser() → isBrowser()
- is_cli() → isCli()
- is_cron() → isCron()
- Log::set_filename() → Log::setFilename()
- LogFactory::create_log() → LogFactory::createLog()
- ltrim_nbsp() → ltrimNbsp()
- maak_url_met_querystring() → createUrlWithQueryString()
- maak_url_slug() → createUrlSlug()
- MxfConverter::is_dubbel_mono_mxf() → isDoubleMonoMxf()
- obj_null_val() → objNullVal()
- omzetten() → convert()
- OpenAIClient::get_struct_response() → getStructResponse()
- parse_datetime() → parseDateTime()
- parse_telefoonnummer() → parsePhoneNumber()
- path_join() → pathJoin()
- put_contents() → putContents()
- readline_met_default() → readlineWithDefault()
- remote_copy() → remoteCopy()
- remote_rename() → remoteRename()
- remote_sync() → remoteSync()
- rtrim_nbsp() → rtrimNbsp()
- S3::get_url() → getUrl()
- scandir_recursive() → scandirRecursive()
- send_mail() → sendMail()
- set_lokale_tijdzone() → setLocalTimeZone()
- SignalHandler::check_exit() → SignalHandler::checkExit()
- split_email_address() → splitEmailAddress()
- strftime_intl() → strftimeIntl()
- trim_nbsp() → trimNbsp()
- TypeException::throw_invalid() → TypeException::throwInvalid()
- TypeException::throw_unexpected() → TypeException::throwUnexpected()
- unlink_safe() → unlinkSafe()
- url_bestaat() → urlExists()
- vervang_bestandsnaam_tekens() → replaceFilenameCharacters()
- wacht_tot_bestand_klaar_is() → waitUntilFileIsReady()
- Yourls::get_shorturl() → getShortUrl()

### Changed signatures

- `S3::__construct()` now accepts `array $config_data` only; it no longer accepts
  an object. The configuration key `bucket_naam` is now `bucket_name`.
- Public parameter names have changed in several functions and methods. Update
  named-argument calls to use the new parameter names.
