<?php
/* Zakładka „Zawodnicy” panelu administratora. Zmienne: $athletes, $athleteQuery, $csrf. */
?>
<section class="admin-card">
    <h1>Zawodnicy dopuszczeni do logowania</h1>
    <p>Tylko osoby z tej listy mogą zalogować się linkiem wysłanym na ich adres e-mail. Imię, nazwisko i numer licencji są wpisywane do wniosku automatycznie i zawodnik nie może ich zmienić.</p>
    <form method="get" class="admin-filters">
        <input type="hidden" name="tab" value="athletes">
        <label class="field"><span>Szukaj</span><input type="text" name="q" value="<?= h($athleteQuery) ?>" placeholder="nazwisko, e-mail, licencja"></label>
        <button class="button button-secondary" type="submit">Filtruj</button>
        <a class="button button-secondary" href="admin.php?tab=athletes&amp;export=athletes">Eksport CSV</a>
    </form>
    <?php foreach ($athletes as $row): ?>
        <form method="post" id="athlete-<?= (int) $row['id'] ?>" hidden>
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="tab" value="athletes">
            <input type="hidden" name="athlete_id" value="<?= (int) $row['id'] ?>">
        </form>
    <?php endforeach; ?>
    <div class="admin-wide">
    <table class="admin-table">
        <thead><tr><th>Imię</th><th>Nazwisko</th><th>E-mail</th><th>Licencja</th><th>Aktywny</th><th>Wnioski</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($athletes as $row): ?>
            <tr>
                <td><input type="text" form="athlete-<?= (int) $row['id'] ?>" name="first_name" maxlength="50" required value="<?= h((string) $row['first_name']) ?>" aria-label="Imię"></td>
                <td><input type="text" form="athlete-<?= (int) $row['id'] ?>" name="last_name" maxlength="50" required value="<?= h((string) $row['last_name']) ?>" aria-label="Nazwisko"></td>
                <td><input type="email" form="athlete-<?= (int) $row['id'] ?>" name="email" maxlength="190" required value="<?= h((string) $row['email']) ?>" aria-label="E-mail"></td>
                <td><input type="text" form="athlete-<?= (int) $row['id'] ?>" name="license_number" maxlength="30" required value="<?= h((string) $row['license_number']) ?>" aria-label="Licencja"></td>
                <td><input type="checkbox" form="athlete-<?= (int) $row['id'] ?>" name="active" value="1" <?= (int) $row['active'] === 1 ? 'checked' : '' ?> aria-label="Aktywny"></td>
                <td><?= (int) $row['application_count'] ?></td>
                <td>
                    <div class="admin-actions">
                        <button class="button button-primary" type="submit" form="athlete-<?= (int) $row['id'] ?>" name="action" value="athlete_update">Zapisz</button>
                        <?php if ((int) $row['application_count'] === 0): ?>
                            <button class="button button-secondary" type="submit" form="athlete-<?= (int) $row['id'] ?>" name="action" value="athlete_delete" onclick="return confirm('Usunąć zawodnika?');">Usuń</button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($athletes === []): ?>
            <tr><td colspan="7">Brak zawodników. Dodaj pierwszego poniżej lub zaimportuj plik CSV.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>

<section class="admin-card">
    <h2>Dodaj zawodnika</h2>
    <form method="post" class="admin-form">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="athlete_add">
        <input type="hidden" name="tab" value="athletes">
        <div class="form-grid">
            <label class="field"><span>Imię</span><input name="first_name" maxlength="50" required></label>
            <label class="field"><span>Nazwisko</span><input name="last_name" maxlength="50" required></label>
            <label class="field"><span>Adres e-mail</span><input name="email" type="email" maxlength="190" required></label>
            <label class="field"><span>Numer licencji</span><input name="license_number" maxlength="30" required></label>
        </div>
        <button class="button button-primary" type="submit">Dodaj</button>
    </form>
</section>

<section class="admin-card">
    <h2>Import z pliku CSV</h2>
    <p>Kolumny: imię, nazwisko, adres e-mail, numer licencji (separator <code>;</code> lub <code>,</code>, kodowanie UTF-8 lub Windows-1250; pierwszy wiersz może być nagłówkiem). Zawodnicy z już istniejącym adresem e-mail są aktualizowani, nowi — dodawani. Plik może być zapisany z Excela (CSV).</p>
    <form method="post" enctype="multipart/form-data" class="admin-form">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="athlete_import">
        <input type="hidden" name="tab" value="athletes">
        <label class="field"><span>Plik CSV</span><input type="file" name="csv" accept=".csv,text/csv,text/plain" required></label>
        <button class="button button-primary" type="submit">Importuj</button>
    </form>
</section>
