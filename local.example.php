<?php
return [
    'host' => '127.0.0.1',
    'database' => 'wniosek',
    'user' => 'nazwa_uzytkownika',
    'password' => 'zmien_haslo',
    // Opcjonalnie: katalog na PDF wniosków i sesje zawodników (domyślnie ./storage, zablokowany w HTTP).
    // Najlepiej wskaż katalog poza folderem strony WWW.
    // 'storage_dir' => '/home/uzytkownik/wniosek-storage',
    // Opcjonalnie: klucz do szyfrowania PESEL w bazie (base64 z 32 bajtów).
    // Wygeneruj: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
    // Bez klucza PESEL we wnioskach zapisanych w bazie nie jest przechowywany (trafia tylko do PDF).
    // 'encryption_key' => '',
];
