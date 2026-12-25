<?php
// Skopiuj do config.php i uzupełnij. Plik config.php jest ignorowany przez Git.
return [
    'secret' => 'ZMIEN-NA-DLUGI-LOSOWY-CIAG',          // np. wynik: php -r "echo bin2hex(random_bytes(32));"
    'mail_to' => 'arodent@op.pl',
    'mail_from' => 'formularz@arodent.pl',             // adres w domenie strony, inaczej poczta trafi do spamu
    'allowed_host' => 'arodent.pl',
    'turnstile_secret' => '',                          // Secret Key z Cloudflare Turnstile (puste = wyłączone)
];
