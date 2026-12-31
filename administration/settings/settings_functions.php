<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/functions.php';

function settings_groups(): array
{
    return [
        'company' => [
            'title'       => 'Company Profile',
            'description' => 'Business identity shown on invoices, receipts, and printed documents.',
            'fields'      => [
                ['key' => 'company.name',        'label' => 'Company name',                'type' => 'text',  'placeholder' => 'Savanna Technologies'],
                ['key' => 'company.tagline',     'label' => 'Tagline / Entity type',       'type' => 'text',  'placeholder' => 'LIMITED'],
                ['key' => 'company.reg_number',  'label' => 'Registration number',         'type' => 'text',  'placeholder' => 'REG. NO: 000000'],
                ['key' => 'company.division',    'label' => 'Division / Group',            'type' => 'text',  'placeholder' => 'A DEMO COMPANY'],
                ['key' => 'company.description', 'label' => 'Business description',        'type' => 'text',  'placeholder' => 'COMPUTERS, NETWORKING AND OFFICE EQUIPMENT'],
                ['key' => 'company.head_office', 'label' => 'Head office address',         'type' => 'text',  'placeholder' => '1 Example Road, Abuja'],
                ['key' => 'company.branch2',     'label' => 'Branch 2 label',             'type' => 'text',  'placeholder' => 'Kano Office'],
                ['key' => 'company.branch2_addr','label' => 'Branch 2 address',           'type' => 'text',  'placeholder' => '2 Example Street, Kano'],
                ['key' => 'company.phone',       'label' => 'Phone / GSM',                'type' => 'text',  'placeholder' => '0800 000 0001, 0800 000 0002'],
                ['key' => 'company.email',       'label' => 'Email address',              'type' => 'email', 'placeholder' => 'info@company.com'],
                ['key' => 'company.website',     'label' => 'Website (for QR code)',      'type' => 'text',  'placeholder' => 'https://www.company.com'],
            ],
        ],
        'integrations' => [
            'title' => 'Integration & API Settings',
            'description' => 'External services, API integrations, webhooks, OAuth, and provider credentials.',
            'fields' => [
                ['key' => 'sms.provider', 'label' => 'SMS provider', 'type' => 'text', 'placeholder' => 'Twilio, Termii, Africa\'s Talking'],
                ['key' => 'sms.api_key', 'label' => 'SMS API key', 'type' => 'password', 'secret' => true],
                ['key' => 'sms.sender_id', 'label' => 'SMS sender ID', 'type' => 'text'],
                ['key' => 'whatsapp.api_token', 'label' => 'WhatsApp API token', 'type' => 'password', 'secret' => true],
                ['key' => 'payment.public_key', 'label' => 'Payment public key', 'type' => 'text'],
                ['key' => 'payment.secret_key', 'label' => 'Payment secret key', 'type' => 'password', 'secret' => true],
                ['key' => 'webhook.signing_secret', 'label' => 'Webhook signing secret', 'type' => 'password', 'secret' => true],
            ],
        ],
        'ai_configuration' => [
            'title' => 'AI Configuration',
            'description' => 'Model, usage policy, token limits, and AI behavior controls.',
            'fields' => [
                ['key' => 'openai.api_key', 'label' => 'OpenAI API key', 'type' => 'password', 'secret' => true],
                ['key' => 'openai.model', 'label' => 'OpenAI model', 'type' => 'text', 'placeholder' => 'gpt-4.1-mini'],
                ['key' => 'openai.max_requests_per_user', 'label' => 'Max requests per user', 'type' => 'number'],
                ['key' => 'openai.temperature', 'label' => 'Temperature', 'type' => 'number', 'step' => '0.1'],
                ['key' => 'openai.enabled', 'label' => 'AI enabled', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
            ],
        ],
        'notifications' => [
            'title' => 'Email & Notification Center',
            'description' => 'SMTP, email sender identity, templates, notification queues, and retry policy.',
            'fields' => [
                ['key' => 'mail.provider', 'label' => 'Email provider', 'type' => 'select', 'options' => ['smtp' => 'SMTP', 'sendgrid' => 'SendGrid', 'mailgun' => 'Mailgun', 'microsoft365' => 'Microsoft 365']],
                ['key' => 'mail.host', 'label' => 'SMTP host', 'type' => 'text'],
                ['key' => 'mail.port', 'label' => 'SMTP port', 'type' => 'number'],
                ['key' => 'mail.encryption', 'label' => 'SMTP security', 'type' => 'select', 'options' => ['auto' => 'Automatic (SSL on 465, STARTTLS when offered)', 'ssl' => 'SSL/TLS', 'tls' => 'STARTTLS', 'none' => 'None']],
                ['key' => 'mail.username', 'label' => 'SMTP username', 'type' => 'text'],
                ['key' => 'mail.password', 'label' => 'SMTP password', 'type' => 'password', 'secret' => true],
                ['key' => 'mail.from_address', 'label' => 'From email address', 'type' => 'email'],
                ['key' => 'mail.from_name', 'label' => 'From name', 'type' => 'text'],
            ],
        ],
        'system_preferences' => [
            'title' => 'System Preferences',
            'description' => 'Global platform identity, localization, formatting, and maintenance controls.',
            'fields' => [
                ['key' => 'system.name', 'label' => 'System name', 'type' => 'text'],
                ['key' => 'system.timezone', 'label' => 'Timezone', 'type' => 'text', 'placeholder' => 'Africa/Lagos'],
                ['key' => 'system.currency', 'label' => 'Currency', 'type' => 'text', 'placeholder' => 'NGN'],
                ['key' => 'system.date_format', 'label' => 'Date format', 'type' => 'text', 'placeholder' => 'Y-m-d'],
                ['key' => 'system.maintenance_mode', 'label' => 'Maintenance mode', 'type' => 'select', 'options' => ['0' => 'Off', '1' => 'On']],
            ],
        ],
        'database_backup' => [
            'title' => 'Database & Backup',
            'description' => 'Scheduled backups, retention policy, remote storage, restore rules, and backup protection.',
            'fields' => [
                ['key' => 'backup.enabled', 'label' => 'Automatic backup', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'backup.frequency', 'label' => 'Backup frequency', 'type' => 'select', 'options' => ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly']],
                ['key' => 'backup.retention_days', 'label' => 'Retention days', 'type' => 'number'],
                ['key' => 'backup.remote_storage', 'label' => 'Remote storage provider', 'type' => 'text', 'placeholder' => 'S3, Google Cloud, Azure Blob'],
                ['key' => 'backup.remote_path', 'label' => 'Remote backup path', 'type' => 'text'],
                ['key' => 'backup.encryption_key', 'label' => 'Backup encryption key', 'type' => 'password', 'secret' => true],
                ['key' => 'backup.integrity_check', 'label' => 'Backup integrity check', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
            ],
        ],
        'logs_monitoring' => [
            'title' => 'Logs & Monitoring',
            'description' => 'Log retention, diagnostics, API logs, failed login logs, and performance monitoring.',
            'fields' => [
                ['key' => 'logs.retention_days', 'label' => 'Log retention days', 'type' => 'number'],
                ['key' => 'logs.level', 'label' => 'Minimum log level', 'type' => 'select', 'options' => ['debug' => 'Debug', 'info' => 'Info', 'warning' => 'Warning', 'error' => 'Error']],
                ['key' => 'logs.api_requests_enabled', 'label' => 'API request logs', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'logs.failed_login_enabled', 'label' => 'Failed login logs', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'monitoring.performance_enabled', 'label' => 'Performance monitoring', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'monitoring.storage_threshold_percent', 'label' => 'Storage alert threshold (%)', 'type' => 'number'],
            ],
        ],
        'workflow_engine' => [
            'title' => 'Workflow Engine',
            'description' => 'Approval chains, escalation rules, SLA timers, assignment, and notification triggers.',
            'fields' => [
                ['key' => 'workflow.enabled', 'label' => 'Workflow engine', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'workflow.default_approval_chain', 'label' => 'Default approval chain', 'type' => 'text'],
                ['key' => 'workflow.sla_hours', 'label' => 'Default SLA hours', 'type' => 'number'],
                ['key' => 'workflow.escalation_after_hours', 'label' => 'Escalate after hours', 'type' => 'number'],
                ['key' => 'workflow.auto_assignment', 'label' => 'Auto assignment', 'type' => 'select', 'options' => ['round_robin' => 'Round robin', 'least_busy' => 'Least busy', 'manual' => 'Manual']],
                ['key' => 'workflow.notification_triggers', 'label' => 'Notification triggers', 'type' => 'text', 'placeholder' => 'created, approved, rejected, overdue'],
            ],
        ],
        'file_management' => [
            'title' => 'File Management',
            'description' => 'Upload limits, allowed file types, storage quotas, retention, versioning, and scanning.',
            'fields' => [
                ['key' => 'files.max_upload_mb', 'label' => 'Max upload size (MB)', 'type' => 'number'],
                ['key' => 'files.allowed_types', 'label' => 'Allowed file types', 'type' => 'text', 'placeholder' => 'pdf,jpg,png,docx,xlsx'],
                ['key' => 'files.storage_quota_mb', 'label' => 'Storage quota (MB)', 'type' => 'number'],
                ['key' => 'files.cloud_storage_provider', 'label' => 'Cloud storage provider', 'type' => 'text'],
                ['key' => 'files.retention_days', 'label' => 'Document retention days', 'type' => 'number'],
                ['key' => 'files.versioning_enabled', 'label' => 'File versioning', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'files.virus_scan_enabled', 'label' => 'Virus scan integration', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
            ],
        ],
        'scheduler' => [
            'title' => 'Scheduler',
            'description' => 'Cron jobs, scheduled reports, notifications, cleanup tasks, queues, and retries.',
            'fields' => [
                ['key' => 'scheduler.enabled', 'label' => 'Scheduler', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'scheduler.timezone', 'label' => 'Scheduler timezone', 'type' => 'text', 'placeholder' => 'Africa/Lagos'],
                ['key' => 'scheduler.reports_enabled', 'label' => 'Scheduled reports', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'scheduler.notifications_enabled', 'label' => 'Scheduled notifications', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'scheduler.cleanup_enabled', 'label' => 'Auto cleanup tasks', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'scheduler.retry_attempts', 'label' => 'Task retry attempts', 'type' => 'number'],
                ['key' => 'scheduler.retry_delay_minutes', 'label' => 'Retry delay minutes', 'type' => 'number'],
            ],
        ],
        'audit_compliance' => [
            'title' => 'Audit & Compliance',
            'description' => 'Audit reports, compliance logs, retention, consent, privacy, and regulatory exports.',
            'fields' => [
                ['key' => 'audit.enabled', 'label' => 'Audit logging', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
                ['key' => 'audit.retention_days', 'label' => 'Audit retention days', 'type' => 'number'],
                ['key' => 'compliance.framework', 'label' => 'Compliance framework', 'type' => 'text', 'placeholder' => 'NDPR, GDPR, HIPAA'],
                ['key' => 'privacy.consent_required', 'label' => 'Consent required', 'type' => 'select', 'options' => ['1' => 'Yes', '0' => 'No']],
                ['key' => 'privacy.data_retention_days', 'label' => 'Data retention days', 'type' => 'number'],
                ['key' => 'compliance.export_enabled', 'label' => 'Regulatory exports', 'type' => 'select', 'options' => ['1' => 'Enabled', '0' => 'Disabled']],
            ],
        ],
    ];
}

function settings_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(150) NOT NULL UNIQUE,
            setting_value LONGTEXT NULL,
            setting_group VARCHAR(100) NOT NULL DEFAULT "general",
            is_secret TINYINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function settings_secret_key(): string
{
    return hash('sha256', APP_SETTINGS_KEY, true);
}

function settings_has_configured_encryption_key(): bool
{
    return APP_SETTINGS_KEY !== '';
}

function encrypt_setting_value(string $value): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipherText = openssl_encrypt($value, 'aes-256-gcm', settings_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);

    if ($cipherText === false) {
        throw new RuntimeException('Unable to encrypt setting value.');
    }

    return 'enc:v1:' . base64_encode($iv . $tag . $cipherText);
}

function decrypt_setting_value(string $value): string
{
    if (!str_starts_with($value, 'enc:v1:')) {
        return $value;
    }

    $decoded = base64_decode(substr($value, 7), true);
    if ($decoded === false || strlen($decoded) < 29) {
        return '';
    }

    $iv = substr($decoded, 0, 12);
    $tag = substr($decoded, 12, 16);
    $cipherText = substr($decoded, 28);
    $plainText = openssl_decrypt($cipherText, 'aes-256-gcm', settings_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);

    return $plainText === false ? '' : $plainText;
}

function raw_setting(PDO $pdo, string $key): ?array
{
    settings_ensure_table($pdo);

    $stmt = $pdo->prepare('SELECT setting_value, is_secret FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    return $row ?: null;
}

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $row = raw_setting($pdo, $key);

    if ($row === null) {
        return $default;
    }

    $value = (string) ($row['setting_value'] ?? '');
    return (int) ($row['is_secret'] ?? 0) === 1 ? decrypt_setting_value($value) : $value;
}

function save_setting(PDO $pdo, string $key, string $value, string $group, bool $isSecret = false): void
{
    settings_ensure_table($pdo);

    $storedValue = $isSecret ? encrypt_setting_value($value) : $value;
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value, setting_group, is_secret, created_at, updated_at)
         VALUES (?, ?, ?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE
             setting_value = VALUES(setting_value),
             setting_group = VALUES(setting_group),
             is_secret = VALUES(is_secret),
             updated_at = NOW()'
    );
    $stmt->execute([$key, $storedValue, $group, $isSecret ? 1 : 0]);
}

function save_settings_group(PDO $pdo, string $groupKey, array $settings): array
{
    $groups = settings_groups();

    if (!isset($groups[$groupKey])) {
        return ['ok' => false, 'message' => 'Unknown settings group.'];
    }

    foreach ($groups[$groupKey]['fields'] as $field) {
        $key = (string) $field['key'];
        $isSecret = !empty($field['secret']);
        $value = trim((string) ($settings[$key] ?? ''));

        if ($isSecret && $value === '') {
            continue;
        }

        save_setting($pdo, $key, $value, $groupKey, $isSecret);
    }

    log_permission_audit($pdo, 'settings.updated', null, null, null, 'Updated settings group: ' . $groupKey);

    return ['ok' => true, 'message' => 'Settings saved successfully.'];
}
