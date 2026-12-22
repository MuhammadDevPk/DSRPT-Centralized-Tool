<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\StorageException;
use App\Security\PiiRedactor;
use SensitiveParameter;

final readonly class StructuredLogger
{
    public function __construct(
        private string $logPath,
        private PiiRedactor $redactor,
        private Clock $clock,
    ) {
        if (trim($logPath) === '' || $logPath !== trim($logPath) || str_contains($logPath, "\0")) {
            throw new StorageException('Structured log path must be a non-empty valid path.');
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $event, #[SensitiveParameter] string $message, #[SensitiveParameter] array $context = []): void
    {
        $this->log('info', $event, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $event, #[SensitiveParameter] string $message, #[SensitiveParameter] array $context = []): void
    {
        $this->log('warning', $event, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $event, #[SensitiveParameter] string $message, #[SensitiveParameter] array $context = []): void
    {
        $this->log('error', $event, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(
        string $level,
        string $event,
        #[SensitiveParameter] string $message,
        #[SensitiveParameter] array $context = [],
    ): void {
        $safeEvent = $this->redactor->redactString($event, true);
        $safeMessage = $this->redactor->redactString($message, true);
        $safeContext = $this->redactor->redactContext($context);

        $record = [
            'timestamp_utc' => $this->clock->nowUtcIso(),
            'level' => strtolower(trim($level)),
            'event' => $safeEvent['value'],
            'message' => $safeMessage['value'],
            'redactions_applied' => $safeEvent['count'] + $safeMessage['count'] + $safeContext['count'],
            'context' => $safeContext['context'],
        ];

        $this->appendLine(Json::encode($record) . "\n");
    }

    private function appendLine(string $line): void
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new StorageException('Unable to create log directory.');
        }

        if (file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX) === false) {
            throw new StorageException('Unable to write structured log entry.');
        }

        $this->hardenFileMode($this->logPath);
    }

    private function hardenFileMode(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $perms = fileperms($file);
        if (!is_int($perms) || ($perms & 0777) === 0640) {
            return;
        }

        if (function_exists('posix_geteuid') && fileowner($file) !== posix_geteuid()) {
            return;
        }

        chmod($file, 0640);
    }
}
