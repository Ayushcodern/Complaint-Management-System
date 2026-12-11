<?php
// config.sample.php — template. On the live host, create a file named
// config.php next to db.php with your real values. Never upload your local
// config.php over it, and never commit real passwords.
return [
    'db_host' => 'sqlXXX.infinityfree.com',
    'db_name' => 'if0_XXXXXXXX_complaint_db',
    'db_user' => 'if0_XXXXXXXX',
    'db_pass' => 'CHANGE_ME',
    'base_url'  => 'https://your-site.infinityfreeapp.com',   // no trailing slash
    'mail_from' => 'no-reply@your-site.infinityfreeapp.com',  // sender shown on reset emails
    'debug'   => false,  // false on the live site: users never see raw errors
];
