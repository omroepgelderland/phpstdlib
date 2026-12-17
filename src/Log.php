<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

use Monolog\Handler\FilterHandler;
use Monolog\Handler\NativeMailerHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;

/**
 * Logger.
 *
 * @phpstan-type MailInfoType array{
 *     to: string|list<string>,
 *     from: string,
 *     project: string
 * }
 */
class Log
{
    private Logger $logger;
    private string $filename;
    private Level $level;
    private string $log_dir;
    /** @var MailInfoType */
    private ?array $mail_info;

    /**
     * @param $level Only events at this level and higher are logged.
     * @param $log_dir Directory where logs are stored.
     * @param $filename Optional filename. If null, the name of the currently
     * running script is used.
     * @param MailInfoType $mail_info Parameters for the mail logger. Null
     * means no email is sent.
     */
    final public function __construct(
        Level $level,
        string $log_dir,
        ?string $filename = null,
        ?array $mail_info = null,
    ) {
        $this->level = $level;
        $this->log_dir = $log_dir;
        $this->mail_info = $mail_info;
        $this->createLogger(
            $filename ?? \pathinfo(getRunningScriptPath())['filename'],
        );
    }

    /**
     * Initializes the logger. Call this again if the filename changes.
     */
    private function createLogger(string $filename): void
    {
        $this->filename = $filename;
        $this->logger = new Logger($this->filename);
        $this->addHandlers();
    }

    /**
     * Configures output streams.
     */
    private function addHandlers(): void
    {
        // Output to the command line
        if (isCli()) {
            $handler = new StreamHandler('php://output', $this->level);
            $this->logger->pushHandler($handler);
        }

        // File log
        // Always write to a file, including when scripts run interactively.
        $file_handler = new StreamHandler($this->getPath(), $this->level, filePermission:0664);
        $this->logger->pushHandler($file_handler);

        // Logs by error type
        $notice_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors5_notice'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );
        $this->logger->pushHandler($notice_filter_handler);
        $warn_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors4_warn'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );
        $this->logger->pushHandler($warn_filter_handler);
        $error_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors3_err'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );
        $this->logger->pushHandler($error_filter_handler);
        $crit_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors2_crit'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );
        $this->logger->pushHandler($crit_filter_handler);
        $alert_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors1_alert'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );
        $this->logger->pushHandler($alert_filter_handler);
        $notice_filter_handler = new FilterHandler(
            new StreamHandler(
                $this->getPath('errors0_emerg'),
                Level::Notice,
                filePermission:0664,
            ),
            [Level::Notice],
        );

        $mail_handler = $this->getMailHandler();
        if (isset($mail_handler)) {
            $this->logger->pushHandler($mail_handler);
        }
    }

    /**
     * Returns the path to the log file.
     *
     * @param $filename Optional filename for log files that differ from the
     * filename class property (without extension).
     */
    private function getPath(?string $filename = null): string
    {
        return pathJoin(
            $this->log_dir,
            \sprintf(
                '%s_%s.log',
                $filename ?? $this->filename,
                (new \DateTime())->format('Y-m-d'),
            ),
        );
    }

    /**
     * Sets a different name.
     *
     * @param $filename Filename without extension.
     */
    public function setFilename(string $filename): void
    {
        $this->createLogger($filename);
    }

    public function emerg(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Emergency, $msg_format, ...$msg_values);
    }

    public function alert(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Alert, $msg_format, ...$msg_values);
    }

    public function crit(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Critical, $msg_format, ...$msg_values);
    }

    public function err(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Error, $msg_format, ...$msg_values);
    }

    public function warn(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Warning, $msg_format, ...$msg_values);
    }

    public function notice(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Notice, $msg_format, ...$msg_values);
    }

    public function info(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Info, $msg_format, ...$msg_values);
    }

    public function debug(string $msg_format, string|int|float ...$msg_values): void
    {
        $this->write(Level::Debug, $msg_format, ...$msg_values);
    }

    private function write(
        Level $priority,
        string $msg_format,
        string|int|float ...$msg_values,
    ): void {
        if (\count($msg_values) === 0) {
            $message = $msg_format;
        } else {
            $message = \sprintf($msg_format, ...$msg_values);
        }
        $this->logger->log($priority, $message);
        // Each line separately. Suitable for files but not for emails.
        // foreach ( \explode("\n", $message) as $line ) {
        //     self::get_logger()->log($priority, $line);
        // }
    }

    /**
     * Mail writer for critical errors.
     */
    private function getMailHandler(): ?NativeMailerHandler
    {
        $info = $this->mail_info;
        if ($info === null) {
            return null;
        }
        return new NativeMailerHandler(
            $info['to'],
            "{$info['project']} error {$this->filename}",
            $info['from'],
            Level::Critical,
        );
    }
}
