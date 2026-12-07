<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\MailConfigManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class SettingController extends Controller
{
    public function index()
    {
        MailConfigManager::applyStoredSettings();

        $mailSettings = [
            'mail_mailer' => Setting::get('mail_mailer', config('mail.default', 'log')),
            'mail_host' => Setting::get('mail_host', config('mail.mailers.smtp.host', 'smtp.gmail.com')),
            'mail_port' => Setting::get('mail_port', (string) config('mail.mailers.smtp.port', '587')),
            'mail_encryption' => Setting::get('mail_encryption', 'tls'),
            'mail_username' => Setting::get('mail_username', config('mail.mailers.smtp.username', '')),
            'has_mail_password' => !empty(Setting::get('mail_password')) || !empty(config('mail.mailers.smtp.password')),
            'mail_from_address' => Setting::get('mail_from_address', Setting::get('company_email', config('mail.from.address', 'support@prakruticorp.org'))),
            'mail_from_name' => Setting::get('mail_from_name', Setting::get('company_name', config('mail.from.name', 'Prakruti Organic'))),
        ];

        return view('admin.settings.index', compact('mailSettings'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'admin_current_password' => ['required', 'string'],
            'admin_new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $admin = $request->user();

        if (! $admin || ! Hash::check((string) $data['admin_current_password'], (string) $admin->password)) {
            return back()
                ->withInput()
                ->withErrors(['admin_current_password' => 'Current password is incorrect.']);
        }

        $admin->forceFill(['password' => Hash::make($data['admin_new_password'])])->save();

        return redirect()->route('admin.settings.index')->with('success', 'Password updated successfully.');
    }

    public function updateMail(Request $request)
    {
        $validated = $request->validate([
            'mail_mailer' => ['required', 'in:smtp,log'],
            'mail_host' => ['required_if:mail_mailer,smtp', 'nullable', 'string', 'max:255'],
            'mail_port' => ['required_if:mail_mailer,smtp', 'nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['required_if:mail_mailer,smtp', 'nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['required', 'string', 'max:255'],
        ], [], [
            'mail_mailer' => 'Mailer Driver',
            'mail_host' => 'SMTP Host',
            'mail_port' => 'SMTP Port',
            'mail_encryption' => 'Encryption',
            'mail_username' => 'SMTP Username',
            'mail_password' => 'SMTP Password / App Password',
            'mail_from_address' => 'From Email Address',
            'mail_from_name' => 'From Name',
        ]);

        $existingPassword = (string) (Setting::get('mail_password') ?? config('mail.mailers.smtp.password', ''));
        $passwordToSave = filled($validated['mail_password'] ?? null)
            ? (string) $validated['mail_password']
            : $existingPassword;

        if ($validated['mail_mailer'] === 'smtp' && trim($passwordToSave) === '') {
            return back()
                ->withInput()
                ->withErrors(['mail_password' => 'Please enter your SMTP password or App Password.']);
        }

        Setting::set('mail_mailer', $validated['mail_mailer']);
        Setting::set('mail_host', trim((string) ($validated['mail_host'] ?? '')));
        Setting::set('mail_port', (string) ($validated['mail_port'] ?? '587'));
        Setting::set('mail_encryption', (string) ($validated['mail_encryption'] ?? 'tls'));
        Setting::set('mail_username', trim((string) ($validated['mail_username'] ?? '')));
        Setting::set('mail_password', $passwordToSave);
        Setting::set('mail_from_address', trim((string) $validated['mail_from_address']));
        Setting::set('mail_from_name', trim((string) $validated['mail_from_name']));

        if (! app()->runningUnitTests()) {
            MailConfigManager::syncEnvFile([
                'MAIL_MAILER' => $validated['mail_mailer'],
                'MAIL_SCHEME' => MailConfigManager::resolveScheme($validated['mail_encryption'] ?? 'tls', $validated['mail_port'] ?? 587),
                'MAIL_HOST' => trim((string) ($validated['mail_host'] ?? '127.0.0.1')),
                'MAIL_PORT' => (string) ($validated['mail_port'] ?? '587'),
                'MAIL_USERNAME' => trim((string) ($validated['mail_username'] ?? '')),
                'MAIL_PASSWORD' => $passwordToSave,
                'MAIL_FROM_ADDRESS' => trim((string) $validated['mail_from_address']),
                'MAIL_FROM_NAME' => trim((string) $validated['mail_from_name']),
            ]);
        }

        MailConfigManager::applyStoredSettings();

        return redirect()->route('admin.settings.index')
            ->with('success', 'SMTP email settings saved! You can send a test email below to verify delivery.');
    }

    public function testMail(Request $request)
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ], [], ['test_email' => 'Test Recipient Email']);

        MailConfigManager::applyStoredSettings();

        if (MailConfigManager::isUnconfiguredLiveMailer()) {
            return back()->with('error', 'SMTP is not configured yet. Please select SMTP, enter your Host, Username, and App Password, click Save SMTP Settings, and then test.');
        }

        try {
            $to = $validated['test_email'];
            Mail::raw(
                "This is a test email from Prakruti Organic Admin Panel.\nYour SMTP configuration is working properly!",
                fn ($mail) => $mail->to($to)->subject('Prakruti Organic SMTP Test Email')
            );

            return back()->with('success', "Test email sent successfully to {$to}! Please check the inbox (and Spam/Promotions folder).");
        } catch (\Throwable $e) {
            return back()->with('error', 'SMTP test failed: ' . $e->getMessage());
        }
    }
}
