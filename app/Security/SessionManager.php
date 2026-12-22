<?php

declare(strict_types=1);

namespace App\Security;

use App\Support\Clock;
use App\Support\Config;

final class SessionManager
{
    private const int IDLE_TIMEOUT_SECONDS = 1800;

    private const int ABSOLUTE_TIMEOUT_SECONDS = 28800;

    private bool $started = false;

    /** @var array<string, mixed> */
    private array $memoryStore = [];

    public function __construct(
        private readonly Config $config,
        private readonly Clock $clock,
        private readonly bool $useMemoryStore = false,
    ) {
    }

    public function start(bool $isHttps = false): void
    {
        if ($this->started) {
            return;
        }

        if ($this->shouldUseMemory()) {
            $this->started = true;
            $this->enforceTimeouts();
            return;
        }

        $this->startPhpSession($isHttps);
        $this->started = true;
        $this->enforceTimeouts();
    }

    /**
     * @return array{name: string, lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'None'|'Strict'}
     */
    public function cookiePolicy(bool $isHttps): array
    {
        $secure = $this->resolveSecureFlag($isHttps);
        $name = $secure
            ? $this->config->string('security.session.cookie_name_https', '__Host-dsrpt_ops_sid')
            : $this->config->string('security.session.cookie_name_http', 'dsrpt_ops_sid');

        return [
            'name' => $name,
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    public function getString(string $key): ?string
    {
        $this->ensureStarted();
        $value = $this->shouldUseMemory() ? ($this->memoryStore[$key] ?? null) : ($_SESSION[$key] ?? null);

        return is_string($value) ? $value : null;
    }

    public function putString(string $key, string $value): void
    {
        $this->ensureStarted();
        if ($this->shouldUseMemory()) {
            $this->memoryStore[$key] = $value;
            return;
        }
        $_SESSION[$key] = $value;
    }

    public function demoSessionKey(): string
    {
        $existing = $this->getString('_demo_session_key');
        if ($existing !== null && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $existing) === 1) {
            return $existing;
        }

        $generated = 'sess_' . bin2hex(random_bytes(16));
        $this->putString('_demo_session_key', $generated);

        return $generated;
    }

    public function reset(): void
    {
        if ($this->shouldUseMemory()) {
            $this->memoryStore = [];
            return;
        }

        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    private function shouldUseMemory(): bool
    {
        return $this->useMemoryStore || PHP_SAPI === 'cli';
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start(false);
        }
    }

    private function startPhpSession(bool $isHttps): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $policy = $this->cookiePolicy($isHttps);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name($policy['name']);
        session_set_cookie_params([
            'lifetime' => $policy['lifetime'],
            'path' => $policy['path'],
            'domain' => $policy['domain'],
            'secure' => $policy['secure'],
            'httponly' => $policy['httponly'],
            'samesite' => $policy['samesite'],
        ]);
        session_start();
    }

    private function resolveSecureFlag(bool $isHttps): bool
    {
        $configured = strtolower(trim($this->config->string('security.session.cookie_secure', 'auto')));

        return match ($configured) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $isHttps,
        };
    }

    private function enforceTimeouts(): void
    {
        $now = $this->clock->nowTimestamp();
        $created = $this->readMetaInt('_created_at', $now);
        $lastActive = $this->readMetaInt('_last_active_at', $now);

        if (($now - $lastActive) > self::IDLE_TIMEOUT_SECONDS || ($now - $created) > self::ABSOLUTE_TIMEOUT_SECONDS) {
            $this->reset();
            $created = $now;
        }

        $this->writeMetaInt('_created_at', $created);
        $this->writeMetaInt('_last_active_at', $now);
    }

    private function readMetaInt(string $key, int $default): int
    {
        $raw = $this->shouldUseMemory() ? ($this->memoryStore[$key] ?? null) : ($_SESSION[$key] ?? null);

        return is_int($raw) ? $raw : $default;
    }

    private function writeMetaInt(string $key, int $value): void
    {
        if ($this->shouldUseMemory()) {
            $this->memoryStore[$key] = $value;
            return;
        }
        $_SESSION[$key] = $value;
    }
}
