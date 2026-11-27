<?php
// Copy this file to config/local.php and fill in your own values.
// config/local.php is private: it is blocked from the web and must not be shared.
return [
    'smtp' => [
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'encryption' => 'tls',
        'username' => 'votre.adresse@gmail.com',
        'password' => 'mot-de-passe-application',
        'from_email' => 'votre.adresse@gmail.com',
        'from_name' => 'GlucoGen',
    ],
];
