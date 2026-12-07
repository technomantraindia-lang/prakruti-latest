<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Testing\Fakes\MailFake;

class MailConfigManager
{
    public const SETTING_KEYS = [
        'mail_mailer',
        'mail_host',
        'mail_port',
        'mail_encryption',
        'mail_username',
        'mail_password',
        'mail_from_address',
        'mail_from_name',
    ];

    public static function applyStoredSettings(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            $stored = Setting::whereIn('key', self::SETTING_KEYS)->pluck('value', 'key');
            $mailer = trim((string) ($stored['mail_mailer'] ?? ''));

            if ($mailer === '') {
                return;
            }

            $host = trim((string) ($stored['mail_host'] ?? ''));
            $port = trim((string) ($stored['mail_port'] ?? ''));
            $encryption = strtolower(trim((string) ($stored['mail_encryption'] ?? 'tls')));
            $username = trim((string) ($stored['mail_username'] ?? ''));
            $password = (string) ($stored['mail_password'] ?? '');
            $fromAddress = trim((string) ($stored['mail_from_address'] ?? ''));
            $fromName = trim((string) ($stored['mail_from_name'] ?? ''));

            if ($mailer === 'smtp' && $host !== '') {
                $scheme = self::resolveScheme($encryption, $port);
                Config::set('mail.default', 'smtp');
                Config::set('mail.mailers.smtp.host', $host);
                Config::set('mail.mailers.smtp.port', $port !== '' ? (int) $port : 587);
                Config::set('mail.mailers.smtp.scheme', $scheme);
                Config::set('mail.mailers.smtp.username', $username !== '' ? $username : null);
                Config::set('mail.mailers.smtp.password', $password !== '' ? $password : null);

                if ($fromAddress !== '') {
                    Config::set('mail.from.address', $fromAddress);
                } elseif ($username !== '' && str_contains($username, '@')) {
                    Config::set('mail.from.address', $username);
                }

                if ($fromName !== '') {
                    Config::set('mail.from.name', $fromName);
                }

                if (! Mail::getFacadeRoot() instanceof MailFake) {
                    Mail::purge('smtp');
                }
            } elseif ($mailer === 'log') {
                Config::set('mail.default', 'log');
            }
        } catch (\Throwable) {
            // Skip silently during early artisan/migration commands before DB is ready.
        }
    }

    public static function resolveScheme(?string $encryption, $port = null): string
    {
        $enc = strtolower(trim((string) $encryption));
        if ($enc === 'ssl' || $enc === 'smtps' || (int) $port === 465) {
            return 'smtps';
        }

        return 'smtp';
    }

    public static function isUnconfiguredLiveMailer(): bool
    {
        if (Mail::getFacadeRoot() instanceof MailFake) {
            return false;
        }

        $default = (string) config('mail.default');
        if ($default === 'array') {
            return false;
        }

        if ($default === 'log') {
            return true;
        }

        if ($default === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host'));
            $username = trim((string) config('mail.mailers.smtp.username'));
            if ($host === '' || ($host === '127.0.0.1' && $username === '')) {
                return true;
            }
        }

        return false;
    }

    public static function syncEnvFile(array $values): void
    {
        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            return;
        }

        $content = file_get_contents($envPath);
        if ($content === false) {
            return;
        }

        foreach ($values as $key => $rawValue) {
            $valStr = (string) ($rawValue ?? '');
            $formatted = preg_match('/\s|#|"|\'/', $valStr) || $valStr === ''
                ? '"' . str_replace('"', '\\"', $valStr) . '"'
                : $valStr;

            $pattern = "/^{$key}=.*/m";
            $line = "{$key}={$formatted}";
            if (preg_match($pattern, $content)) {
                $content = preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content) ?? $content;
            } else {
                $content = rtrim($content) . PHP_EOL . $line . PHP_EOL;
            }
        }

        file_put_contents($envPath, $content);
    }
}
