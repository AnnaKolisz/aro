### This webpage for dentist

Statyczna strona HTML/CSS/JS (arodent.pl) z formularzem kontaktowym w PHP. Cała strona jest w katalogu `public/`.

## Podgląd lokalny

```
npx http-server public -p 8099
```

## Wdrożenie (home.pl)

1. Wgraj zawartość `public/` do katalogu głównego domeny (razem z `.htaccess`).
2. W `_private/` skopiuj `config.example.php` do `config.php` i uzupełnij `secret` (długi losowy ciąg) oraz adresy e-mail.
3. Opcjonalnie włącz Cloudflare Turnstile: wpisz Secret Key w `config.php`, a Site Key w atrybucie `data-turnstile-key` formularza `#contact-form` (we wszystkich stronach).
4. Upewnij się, że katalog `_private/` jest zapisywalny (limit wysyłek wg IP) i niedostępny z przeglądarki.

Adresy bez `.html`: każda podstrona to `katalog/index.html`, więc działa `/oferta/`.
