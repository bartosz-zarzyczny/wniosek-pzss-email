-- Aktualizacja bazy: znacznik wysyłki e-mailem we wnioskach ("Wyślij do zatwierdzenia" / "Wyślij e-mailem").
-- Dla baz, w których wcześniej zaimportowano database/update-login.sql (bez kolumny emailed_at).
-- Dodaje jedną kolumnę do tabeli applications; danych nie zmienia ani nie usuwa.
-- Bezpieczne do wielokrotnego uruchomienia: kolumna jest dodawana tylko wtedy, gdy jeszcze jej nie ma.

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'emailed_at') = 0,
    'ALTER TABLE applications ADD COLUMN emailed_at DATETIME NULL AFTER submitted_at',
    'SELECT ''Kolumna emailed_at już istnieje - nic do zrobienia'' AS info'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
