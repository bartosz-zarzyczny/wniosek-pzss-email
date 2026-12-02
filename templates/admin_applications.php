<?php
/*
 * Zakładka „Wnioski” panelu administratora.
 * Zmienne: $applicationRows, $applicationYears, $allAthletes, $filterYear, $filterStatus, $athleteQuery,
 * $viewApplication, $viewState, $viewFiles, $viewEvents, $csrf, $licenseYearValue.
 */
$statusFilters = ['active' => 'Aktywne (bez archiwum)', '' => 'Wszystkie'] + ApplicationService::STATUS_LABELS;
unset($statusFilters['sending']);
?>
<section class="admin-card">
    <h1>Wnioski zawodników</h1>
    <form method="get" class="admin-filters">
        <input type="hidden" name="tab" value="applications">
        <label class="field"><span>Rok</span>
            <select name="year">
                <option value="">Wszystkie</option>
                <?php foreach ($applicationYears as $year): ?>
                    <option value="<?= (int) $year ?>" <?= $filterYear === $year ? 'selected' : '' ?>><?= (int) $year ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Status</span>
            <select name="status">
                <?php foreach ($statusFilters as $value => $label): ?>
                    <option value="<?= h((string) $value) ?>" <?= $filterStatus === (string) $value ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Szukaj</span><input type="text" name="q" value="<?= h($athleteQuery) ?>" placeholder="nazwisko, e-mail, licencja"></label>
        <button class="button button-secondary" type="submit">Filtruj</button>
        <a class="button button-secondary" href="admin.php?<?= h(http_build_query(['tab' => 'applications', 'export' => 'applications', 'year' => $filterYear ?? '', 'status' => $filterStatus, 'q' => $athleteQuery])) ?>">Eksport CSV</a>
    </form>

    <div class="admin-wide">
    <table class="admin-table">
        <thead><tr><th>Rok</th><th>Zawodnik</th><th>Licencja</th><th>Status</th><th>Wysłano</th><th>E-mail</th><th>Wersja</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($applicationRows as $row): ?>
            <tr>
                <td><?= (int) $row['license_year'] ?></td>
                <td><?= h((string) $row['last_name'] . ' ' . (string) $row['first_name']) ?><br><small><?= h((string) $row['email']) ?></small></td>
                <td><?= h((string) $row['license_number']) ?></td>
                <td>
                    <span class="status-badge status-<?= h((string) $row['status']) ?>"><?= h(ApplicationService::STATUS_LABELS[$row['status']] ?? (string) $row['status']) ?></span>
                    <?php if ($row['status'] === 'unlock_requested' && $row['unlock_note'] !== null): ?><br><small>„<?= h((string) $row['unlock_note']) ?>”</small><?php endif; ?>
                </td>
                <td><?= h(formatDateTime($row['submitted_at'])) ?></td>
                <td><?= $row['submitted_at'] === null ? '—' : ($row['emailed_at'] !== null ? 'wysłano' : 'bez e-maila') ?></td>
                <td><?= (int) $row['current_version'] ?></td>
                <td>
                    <div class="admin-actions">
                        <a class="button button-secondary" href="admin.php?<?= h(http_build_query(['tab' => 'applications', 'view' => $row['id'], 'year' => $filterYear ?? '', 'status' => $filterStatus, 'q' => $athleteQuery])) ?>">Szczegóły</a>
                        <?php if (!in_array($row['status'], ['draft', 'unlocked', 'archived'], true)): ?>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="tab" value="applications"><input type="hidden" name="application_id" value="<?= (int) $row['id'] ?>"><button class="button button-primary" type="submit" name="action" value="application_unlock">Odblokuj</button></form>
                        <?php endif; ?>
                        <?php if ($row['status'] === 'archived'): ?>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="tab" value="applications"><input type="hidden" name="application_id" value="<?= (int) $row['id'] ?>"><button class="button button-secondary" type="submit" name="action" value="application_restore">Przywróć</button></form>
                        <?php elseif ($row['status'] !== 'sending'): ?>
                            <form method="post" onsubmit="return confirm('Zarchiwizować wniosek? Dokumenty zostaną zachowane.');"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="tab" value="applications"><input type="hidden" name="application_id" value="<?= (int) $row['id'] ?>"><button class="button button-secondary" type="submit" name="action" value="application_archive">Archiwizuj</button></form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ($applicationRows === []): ?>
            <tr><td colspan="8">Brak wniosków dla wybranych filtrów.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>

<?php if ($viewApplication !== null && $viewState !== null): ?>
    <section class="admin-card">
        <h2>Wniosek <?= (int) $viewApplication['license_year'] ?> — <?= h((string) $viewApplication['first_name'] . ' ' . (string) $viewApplication['last_name']) ?></h2>
        <p>Status: <span class="status-badge status-<?= h((string) $viewApplication['status']) ?>"><?= h(ApplicationService::STATUS_LABELS[$viewApplication['status']] ?? (string) $viewApplication['status']) ?></span>
            · wysłano e-mailem: <?= $viewApplication['emailed_at'] !== null ? h(formatDateTime($viewApplication['emailed_at'])) : 'nie' ?>
            · licencja <?= h((string) $viewApplication['license_number']) ?> · <?= h((string) $viewApplication['email']) ?></p>
        <?php
        $viewForm = $viewState['form'];
        $labelsCat = ApplicationForm::CATEGORY_LABELS;
        ?>
        <p>Patent: <?= h($viewForm['patent'] !== '' ? $viewForm['patent'] : '—') ?> · telefon: <?= h($viewForm['phone'] !== '' ? $viewForm['phone'] : '—') ?> · PESEL: <?= $viewForm['pesel'] !== '' ? 'podany' : 'brak lub niezapisany' ?> · miejscowość/data: <?= h($viewForm['application_place'] . ' ' . $viewForm['application_date']) ?><br>
            Dyscypliny: <?= h($viewState['disciplines'] === [] ? '—' : implode(', ', array_map(static fn (string $d): string => $labelsCat[$d], $viewState['disciplines']))) ?></p>
        <?php $filled = array_filter($viewState['competitions'], static fn (array $c): bool => $c['name'] !== ''); ?>
        <?php if ($filled !== []): ?>
            <table class="admin-table">
                <thead><tr><th>Zawody</th><th>Data</th><th>Miejsce</th><th>Dyscyplina</th><th>Kalendarz</th><th>Uwagi</th></tr></thead>
                <tbody>
                <?php foreach ($filled as $competition): ?>
                    <tr>
                        <td><?= h($competition['name']) ?><?= $competition['url'] !== '' ? '<br><small>' . h($competition['url']) . '</small>' : '' ?></td>
                        <td><?= h($competition['date']) ?></td>
                        <td><?= h($competition['location']) ?></td>
                        <td><?= h(implode(', ', array_map(static fn (string $c): string => $labelsCat[$c], $competition['categories']))) ?></td>
                        <td><?= h($competition['calendar']) ?></td>
                        <td><?= h($competition['remarks']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>Brak wpisanych startów.</p>
        <?php endif; ?>

        <h3>Dokumenty PDF</h3>
        <?php if ($viewFiles === []): ?>
            <p>Wniosek nie został jeszcze wysłany — brak dokumentów.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead><tr><th>Wersja</th><th>Data</th><th>Rozmiar</th><th>SHA-256</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($viewFiles as $file): ?>
                    <tr>
                        <td><?= (int) $file['version'] ?></td>
                        <td><?= h(formatDateTime($file['created_at'])) ?></td>
                        <td><?= (int) round((int) $file['size'] / 1024) ?> kB</td>
                        <td><small><?= h(substr((string) $file['sha256'], 0, 16)) ?>…</small></td>
                        <td><a class="button button-secondary" href="admin_pdf.php?id=<?= (int) $viewApplication['id'] ?>&amp;v=<?= (int) $file['version'] ?>">Pobierz</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h3>Historia</h3>
        <table class="admin-table">
            <tbody>
            <?php foreach ($viewEvents as $event): ?>
                <tr>
                    <td><?= h(formatDateTime($event['created_at'])) ?></td>
                    <td><?= h(ApplicationService::EVENT_LABELS[$event['event']] ?? (string) $event['event']) ?><?= $event['note'] !== null ? ' — ' . h((string) $event['note']) : '' ?></td>
                    <td><?= h(($event['actor'] === 'admin' ? 'admin: ' : 'zawodnik: ') . (string) $event['actor_name']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>

<section class="admin-card">
    <h2>Utwórz wniosek dla zawodnika</h2>
    <p>Zawodnik może założyć wniosek na rok z ustawień sam. Tutaj możesz utworzyć go za niego lub dla innego roku.</p>
    <form method="post" class="admin-form">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="application_create">
        <input type="hidden" name="tab" value="applications">
        <label class="field"><span>Zawodnik</span>
            <select name="athlete_id" required>
                <option value="">Wybierz…</option>
                <?php foreach ($allAthletes as $candidate): ?>
                    <option value="<?= (int) $candidate['id'] ?>"><?= h((string) $candidate['last_name'] . ' ' . (string) $candidate['first_name'] . ' (' . (string) $candidate['license_number'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Rok</span><input name="license_year" type="number" min="2020" max="2099" required value="<?= h($licenseYearValue) ?>"></label>
        <button class="button button-primary" type="submit">Utwórz</button>
    </form>
</section>
