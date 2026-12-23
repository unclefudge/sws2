<?php

// Preserve the legacy environment variable used by the existing installations.
$defaultMailer = env('MAIL_DRIVER', env('MAIL_MAILER', 'mailgun'));

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer and Additional Sending Domains
    |--------------------------------------------------------------------------
    |
    | Use named mailers so the two Mailgun domains remain independent.
    | Do not set the deprecated top-level 'driver' option: it overrides
    | named mailer configuration in Laravel's MailManager.
    |
    */

    'default' => $defaultMailer,

    // Respect log/array/SMTP settings in local or test environments. Only a
    // Mailgun installation needs a second Mailgun domain.
    'capecod_mailer' => $defaultMailer === 'mailgun' ? 'mailgun_capecod' : $defaultMailer,

    'mailers' => [
        'mailgun' => [
            'transport' => 'mailgun',
            // The default sender continues using services.mailgun unchanged.
        ],

        'mailgun_capecod' => [
            'transport' => 'mailgun',
            'domain' => env('MAILGUN_CAPECOD_DOMAIN', 'mg.capecod.com.au'),
            // A separate domain key is optional. The existing API key was
            // already confirmed to send through mg.capecod.com.au.
            // An empty value fails authentication rather than causing Laravel
            // to fall back to the ordinary SafeWorksite sending domain.
            'secret' => env('MAILGUN_CAPECOD_SECRET', env('MAILGUN_SECRET')) ?? '',
            'endpoint' => env('MAILGUN_CAPECOD_ENDPOINT'),
        ],

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME', env('MAIL_ENCRYPTION', 'tls') === 'ssl' ? 'smtps' : null),
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => '/usr/sbin/sendmail -bs',
        ],

        'ses' => ['transport' => 'ses'],
        'postmark' => ['transport' => 'postmark'],
        'resend' => ['transport' => 'resend'],
        'log' => ['transport' => 'log', 'channel' => env('MAIL_LOG_CHANNEL')],
        'array' => ['transport' => 'array'],
        'failover' => ['transport' => 'failover', 'mailers' => ['smtp', 'log'], 'retry_after' => 60],
        'roundrobin' => ['transport' => 'roundrobin', 'mailers' => ['ses', 'postmark'], 'retry_after' => 60],
    ],

    /*
    |--------------------------------------------------------------------------
    | SMTP Host Address
    |--------------------------------------------------------------------------
    |
    | Here you may provide the host address of the SMTP server used by your
    | applications. A default option is provided that is compatible with
    | the Mailgun mail service which will provide reliable deliveries.
    |
    */

    'host' => env('MAIL_HOST', 'smtp.mailgun.org'),

    /*
    |--------------------------------------------------------------------------
    | SMTP Host Port
    |--------------------------------------------------------------------------
    |
    | This is the SMTP port used by your application to deliver e-mails to
    | users of the application. Like the host we have set this value to
    | stay compatible with the Mailgun e-mail application by default.
    |
    */

    'port' => env('MAIL_PORT', 587),

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all e-mails sent by your application to be sent from
    | the same address. Here, you may specify a name and address that is
    | used globally for all e-mails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'do-not-reply@safeworksite.com.au'),
        'name' => env('MAIL_FROM_NAME', 'SafeWorksite'),
    ],

    /*
    |--------------------------------------------------------------------------
    | E-Mail Encryption Protocol
    |--------------------------------------------------------------------------
    |
    | Here you may specify the encryption protocol that should be used when
    | the application send e-mail messages. A sensible default using the
    | transport layer security protocol should provide great security.
    |
    */

    'encryption' => env('MAIL_ENCRYPTION', 'tls'),

    /*
    |--------------------------------------------------------------------------
    | SMTP Server Username
    |--------------------------------------------------------------------------
    |
    | If your SMTP server requires a username for authentication, you should
    | set it here. This will get used to authenticate with your server on
    | connection. You may also set the "password" value below this one.
    |
    */

    'username' => env('MAIL_USERNAME'),

    'password' => env('MAIL_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Sendmail System Path
    |--------------------------------------------------------------------------
    |
    | When using the "sendmail" driver to send e-mails, we will need to know
    | the path to where Sendmail lives on this server. A default path has
    | been provided here, which will work well on most of your systems.
    |
    */

    'sendmail' => '/usr/sbin/sendmail -bs',

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | If you are using Markdown based email rendering, you may configure your
    | theme and component paths here, allowing you to customize the design
    | of the emails. Or, you may simply stick with the Laravel defaults!
    |
    */

    'markdown' => [
        'theme' => 'custom',

        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

    /* Custom mails */
    'email_on' => env('EMAIL_ON', true),
    'email_me' => env('EMAIL_ME', 'support@openhands.com.au'),
    'email_dev' => env('EMAIL_DEV', 'support@openhands.com.au'),
];
