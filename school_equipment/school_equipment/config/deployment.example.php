<?php
// Copy this file to config/deployment.php and enter your hosting values.
// Never upload or share deployment.php because it contains private credentials.
return [
    'base_url' => 'https://your-domain.example',
    'db_host' => 'your-infinityfree-mysql-host',
    'db_port' => 3306,
    'db_name' => 'your-infinityfree-database-name',
    'db_user' => 'your-infinityfree-database-user',
    'db_password' => 'your-infinityfree-database-password',
    'first_admin_setup_key' => '',
    'mail_dev_mode' => false,

    // Optional: configure these if your SMTP provider supports password recovery mail.
    'smtp_host' => '',
    'smtp_port' => 587,
    'smtp_username' => '',
    'smtp_password' => '',
    'smtp_encryption' => 'tls',
    'mail_from' => '',
    'mail_from_name' => 'EquipTrack',

    // Optional: use a private, stable key of at least 32 characters to enable admin 2FA.
    'totp_encryption_key' => '',
];
