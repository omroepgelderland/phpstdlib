<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

/**
 * Handles OS exit signals.
 * This prevents the running script from stopping immediately when it receives
 * an exit signal. The script must handle the signal itself.
 * Used with daemons.
 */
class SignalHandler
{
    private bool $exit;

    public function __construct(
        private Log $log,
    ) {
        $this->exit = false;
    }

    /**
     * Records that an exit signal was received from the OS.
     *
     * @param $signo The signal being handled
     * @param $siginfo If operating systems supports siginfo_t structures,
     * this will be an array of signal information dependent on the signal.
     */
    private function signalHandler(int $signo, mixed $siginfo): void
    {
        $this->log->info("Signaal {$signo} ontvangen.");
        $this->exit = true;
    }

    /**
     * Checks whether a signal has been received that should stop the process.
     *
     * @return bool True if there is an exit status.
     */
    public function checkExit(): bool
    {
        \pcntl_signal_dispatch();
        return $this->exit;
    }

    /**
     * Starts the handler.
     */
    public function install(): void
    {
        \pcntl_signal(\SIGHUP, $this->signalHandler(...));
        \pcntl_signal(\SIGTERM, $this->signalHandler(...));
        \pcntl_signal(\SIGINT, $this->signalHandler(...));
    }

    /**
     * Sleep function that is interrupted when an exit status is set.
     *
     * @param $seconds Number of seconds to sleep.
     */
    public function sleep(int $seconds): void
    {
        for ($i = 0; $i < $seconds; $i++) {
            if ($this->checkExit()) {
                return;
            }
            \sleep(1);
        }
    }
}
