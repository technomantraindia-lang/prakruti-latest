@extends('admin.layouts.app')

@section('title', 'Settings & SMTP Configuration')

@section('content')
<div class="row justify-content-center g-4">
    <div class="col-xl-8 col-lg-10">
        <div class="mb-2">
            <h2 class="mb-1"><i class="fas fa-cog text-success me-2"></i>Settings &amp; Email Configuration</h2>
            <p class="text-muted mb-0">Configure outgoing SMTP email delivery for customer consultations &amp; notifications, or update your admin password.</p>
        </div>

        <div class="card border-0 shadow-sm mb-4 border-start border-primary border-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0"><i class="fas fa-envelope-open-text text-primary me-2"></i>Outgoing Email / SMTP Configuration</h5>
                    <small class="text-muted">Required to deliver real emails to customers (e.g. from Gmail, Zoho, or Hostinger).</small>
                </div>
                <div class="d-flex gap-1 flex-wrap">
                    <button type="button" class="btn btn-outline-secondary btn-sm smtp-preset-btn" data-host="smtp.gmail.com" data-port="587" data-enc="tls">Gmail Preset</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm smtp-preset-btn" data-host="smtp.zoho.in" data-port="587" data-enc="tls">Zoho Preset</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm smtp-preset-btn" data-host="smtp.hostinger.com" data-port="465" data-enc="ssl">Hostinger Preset</button>
                </div>
            </div>
            <div class="card-body p-4">
                <form action="{{ route('admin.settings.updateMail') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="mail_mailer">Mailer Mode</label>
                            <select name="mail_mailer" id="mail_mailer" class="form-select">
                                <option value="smtp" @selected(old('mail_mailer', $mailSettings['mail_mailer']) === 'smtp')>SMTP (Send Real Emails)</option>
                                <option value="log" @selected(old('mail_mailer', $mailSettings['mail_mailer']) === 'log')>Log Only (Local Testing)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="mail_host">SMTP Host</label>
                            <input type="text" id="mail_host" name="mail_host" class="form-control" value="{{ old('mail_host', $mailSettings['mail_host']) }}" placeholder="e.g. smtp.gmail.com">
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label fw-semibold" for="mail_port">Port</label>
                            <input type="number" id="mail_port" name="mail_port" class="form-control" value="{{ old('mail_port', $mailSettings['mail_port']) }}" placeholder="587">
                        </div>
                        <div class="col-md-2 col-6">
                            <label class="form-label fw-semibold" for="mail_encryption">Encryption</label>
                            <select name="mail_encryption" id="mail_encryption" class="form-select">
                                <option value="tls" @selected(old('mail_encryption', $mailSettings['mail_encryption']) === 'tls')>TLS (587)</option>
                                <option value="ssl" @selected(old('mail_encryption', $mailSettings['mail_encryption']) === 'ssl')>SSL (465)</option>
                                <option value="none" @selected(old('mail_encryption', $mailSettings['mail_encryption']) === 'none')>None</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="mail_username">SMTP Username / Email</label>
                            <input type="text" id="mail_username" name="mail_username" class="form-control" value="{{ old('mail_username', $mailSettings['mail_username']) }}" placeholder="e.g. yourname@gmail.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="mail_password">SMTP App Password</label>
                            <div class="input-group">
                                <input type="password" id="mail_password" name="mail_password" class="form-control password-eye-input" placeholder="{{ !empty($mailSettings['has_mail_password']) ? 'Saved (leave blank to keep existing)' : 'Enter 16-char Gmail App Password' }}">
                                <button type="button" class="btn btn-outline-secondary password-eye-toggle" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                            </div>
                            <div class="form-text">For Gmail, use a 16-character Google App Password (with 2-Step Verification enabled).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="mail_from_address">From Email Address</label>
                            <input type="email" id="mail_from_address" name="mail_from_address" class="form-control" value="{{ old('mail_from_address', $mailSettings['mail_from_address']) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="mail_from_name">From Display Name</label>
                            <input type="text" id="mail_from_name" name="mail_from_name" class="form-control" value="{{ old('mail_from_name', $mailSettings['mail_from_name']) }}" required>
                        </div>
                    </div>
                    <div class="mt-3 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary fw-semibold">
                            <i class="fas fa-save me-1"></i> Save SMTP Settings
                        </button>
                    </div>
                </form>

                <hr class="my-4">
                <form action="{{ route('admin.settings.testMail') }}" method="POST" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8">
                        <label class="form-label fw-semibold small mb-1" for="test_email">Test SMTP Delivery (Send a real test email now)</label>
                        <input type="email" id="test_email" name="test_email" class="form-control" value="{{ old('test_email', auth()->user()?->email) }}" placeholder="Enter email to receive test message" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-outline-success w-100 fw-semibold">
                            <i class="fas fa-paper-plane me-1"></i> Send Test Email
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0"><i class="fas fa-shield-halved text-success me-2"></i>Change Admin Password</h5>
            </div>
            <div class="card-body p-4">
                <form action="{{ route('admin.settings.update') }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="admin_current_password">Current password</label>
                        <div class="input-group">
                            <input type="password" id="admin_current_password" name="admin_current_password" class="form-control password-eye-input @error('admin_current_password') is-invalid @enderror" autocomplete="current-password" required>
                            <button type="button" class="btn btn-outline-secondary password-eye-toggle" aria-label="Show password" title="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                        </div>
                        @error('admin_current_password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="admin_new_password">New password</label>
                        <div class="input-group">
                            <input type="password" id="admin_new_password" name="admin_new_password" class="form-control password-eye-input @error('admin_new_password') is-invalid @enderror" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="btn btn-outline-secondary password-eye-toggle" aria-label="Show password" title="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                        </div>
                        @error('admin_new_password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <div class="form-text">Use at least 8 characters.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="admin_new_password_confirmation">Confirm new password</label>
                        <div class="input-group">
                            <input type="password" id="admin_new_password_confirmation" name="admin_new_password_confirmation" class="form-control password-eye-input" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="btn btn-outline-secondary password-eye-toggle" aria-label="Show password" title="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success"><i class="fas fa-lock me-1"></i>Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.smtp-preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const mailer = document.getElementById('mail_mailer');
            const host = document.getElementById('mail_host');
            const port = document.getElementById('mail_port');
            const enc = document.getElementById('mail_encryption');
            if (mailer) mailer.value = 'smtp';
            if (host) host.value = btn.dataset.host || '';
            if (port) port.value = btn.dataset.port || '587';
            if (enc) enc.value = btn.dataset.enc || 'tls';
        });
    });

    document.querySelectorAll('.password-eye-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.parentElement.querySelector('.password-eye-input');
            const icon = button.querySelector('i');
            if (!input) return;
            const showing = input.type === 'password';
            input.type = showing ? 'text' : 'password';
            icon.className = showing ? 'fas fa-eye-slash' : 'fas fa-eye';
            button.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
            button.setAttribute('title', showing ? 'Hide password' : 'Show password');
        });
    });
});
</script>
@endsection
