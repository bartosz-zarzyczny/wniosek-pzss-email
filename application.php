<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/athlete_bootstrap.php';

requireAthlete();
if ($pdo === null) {
    http_response_code(503);
    exit('Brak połączenia z bazą danych.');
}

$id = (int) ($_GET['id'] ?? 0);
$application = $id > 0 ? ApplicationService::find($pdo, $id) : null;
// Zawodnik ma dostęp wyłącznie do własnych wniosków.
if ($application === null || (int) $application['athlete_id'] !== (int) $athlete['id']) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Nie znaleziono wniosku.');
}

$errors = [];
$notice = '';
$actorName = athleteName($athlete);
$applicationYear = (int) $application['license_year'];
$emailEnabled = AdminSettings::athleteEmailEnabled($settings);
$state = ApplicationService::formState($application, $athlete);
$form = $state['form'];
$competitions = $state['competitions'];
$selectedDisciplines = $state['disciplines'];
$declarationChecked = $state['declaration'];
$privacyChecked = $state['privacy'];

if (isset($_GET['saved'])) {
    $notice = 'Zapisano wersję roboczą.';
} elseif (isset($_GET['sent'])) {
    $notice = $_GET['sent'] === 'approval'
        ? 'Wniosek został wysłany do zatwierdzenia i zablokowany do edycji. Kopia PDF jest dostępna poniżej.'
        : 'Wniosek został wysłany e-mailem i zablokowany do edycji. Kopia PDF jest dostępna poniżej.';
} elseif (isset($_GET['unlock'])) {
    $notice = 'Prośba o odblokowanie została wysłana do administratora.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $editable = in_array($application['status'], ApplicationService::EDITABLE, true);

    if (!AthleteSession::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
    } elseif (!empty($_POST['website'])) {
        $errors[] = 'Nie udało się przyjąć formularza.';
    } elseif ($action === 'request_unlock') {
        $note = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
        if (!preg_match('//u', $note) || mb_strlen($note, 'UTF-8') > 255) {
            $errors[] = 'Powód może mieć maksymalnie 255 znaków.';
        } else {
            try {
                ApplicationService::requestUnlock($pdo, $id, $note, $actorName);
                try {
                    $adminBody = "Zawodnik " . $actorName . " (licencja " . $athlete['license_number'] . ") prosi o odblokowanie wniosku na rok " .
                        $applicationYear . ".\r\n" . ($note !== '' ? "Powód: " . $note . "\r\n" : '') .
                        "\r\nOdblokujesz go w panelu: " . AdminSettings::baseUrl($settings) . "/admin.php?tab=applications\r\n";
                    $from = ApplicationMailer::senderEmail($settings);
                    foreach (ApplicationMailer::recipients($settings) as $recipient) {
                        ApplicationMailer::sendText($recipient, 'Prośba o odblokowanie wniosku – ' . $actorName, $adminBody, $from);
                    }
                } catch (Throwable $exception) {
                    error_log('Powiadomienie o prośbie o odblokowanie: ' . $exception->getMessage());
                }
                header('Location: application.php?id=' . $id . '&unlock=1', true, 303);
                exit;
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'send' && !$emailEnabled) {
        $errors[] = 'Wysyłka e-mailem jest wyłączona przez administratora. Użyj przycisku „Wyślij do zatwierdzenia”.';
    } elseif (in_array($action, ['save', 'submit', 'send', 'download'], true)) {
        // Zawodnik nie zmienia danych tożsamości — zawsze pochodzą z listy zawodników.
        $post = $_POST;
        $post['applicant'] = is_array($post['applicant'] ?? null) ? $post['applicant'] : [];
        $post['applicant']['first_name'] = (string) $athlete['first_name'];
        $post['applicant']['last_name'] = (string) $athlete['last_name'];
        $post['applicant']['license'] = (string) $athlete['license_number'];

        if (!$editable) {
            $errors[] = 'Wniosek jest zablokowany do edycji. Poproś o odblokowanie.';
        } else {
            $parsed = ApplicationForm::parse($post, $action !== 'save');
            $form = $parsed['form'];
            $selectedDisciplines = $parsed['disciplines'];
            $competitions = $parsed['competitions'];
            $declarationChecked = $parsed['declaration'];
            $privacyChecked = $parsed['privacy'];
            $errors = array_merge($errors, $parsed['errors']);

            if ($errors === []) {
                try {
                    if ($action === 'save') {
                        ApplicationService::saveDraft($pdo, $id, $parsed, $actorName);
                        header('Location: application.php?id=' . $id . '&saved=1', true, 303);
                        exit;
                    }
                    if ($settingsError !== '') {
                        throw new RuntimeException($settingsError);
                    }
                    $pdf = ApplicationForm::buildPdf($form, $parsed['date'], $parsed['valid'], $applicationYear, $selectedDisciplines);
                    if ($action === 'download') {
                        header('Content-Type: application/pdf');
                        header('Content-Disposition: attachment; filename="wniosek-licencja-' . $applicationYear . '.pdf"');
                        header('Content-Length: ' . strlen($pdf));
                        header('X-Content-Type-Options: nosniff');
                        echo $pdf;
                        exit;
                    }

                    if ($action === 'submit') {
                        // Zgłoszenie do zatwierdzenia: zapis w bazie i blokada, bez wysyłki e-mail.
                        ApplicationService::submit($pdo, $id, $parsed, $pdf, $actorName, null);
                        header('Location: application.php?id=' . $id . '&sent=approval', true, 303);
                        exit;
                    }

                    $recipients = ApplicationMailer::recipients($settings);
                    $from = ApplicationMailer::senderEmail($settings);
                    $subject = ApplicationForm::emailSubject($form, $applicationYear);
                    $body = ApplicationForm::buildEmailBody($form, $parsed['valid'], $applicationYear);
                    $attachment = 'wniosek-licencja-' . $applicationYear . '.pdf';
                    ApplicationService::submit(
                        $pdo,
                        $id,
                        $parsed,
                        $pdf,
                        $actorName,
                        static function (string $content) use ($recipients, $subject, $body, $from, $attachment, $athlete): bool {
                            $sent = ApplicationMailer::sendWithPdf($recipients, $subject, $body, $from, $attachment, $content);
                            if ($sent) {
                                // Kopia dla zawodnika; jej niepowodzenie nie cofa wysyłki.
                                ApplicationMailer::sendWithPdf([(string) $athlete['email']], $subject, $body, $from, $attachment, $content);
                            }
                            return $sent;
                        }
                    );
                    header('Location: application.php?id=' . $id . '&sent=1', true, 303);
                    exit;
                } catch (RuntimeException | PDOException $exception) {
                    error_log('Wniosek zawodnika: ' . $exception->getMessage());
                    $errors[] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Błąd zapisu w bazie danych.';
                }
            }
        }
    }
    // Stan mógł się zmienić w trakcie żądania.
    $application = ApplicationService::find($pdo, $id) ?? $application;
}

$status = (string) $application['status'];
$editable = in_array($status, ApplicationService::EDITABLE, true);
$files = ApplicationService::files($pdo, $id);
$events = ApplicationService::events($pdo, $id);
$categoryLabels = ApplicationForm::CATEGORY_LABELS;
$calendarLabels = ApplicationForm::CALENDAR_LABELS;
$licenseYear = $applicationYear;

$pageTitle = 'Wniosek licencyjny ' . $applicationYear;
require __DIR__ . '/templates/athlete_header.php';
?>
<main class="page-shell">
    <section class="intro">
        <p class="eyebrow"><span></span> WNIOSEK <?= (int) $applicationYear ?></p>
        <h1>Przedłużenie licencji<br><em>zawodniczej</em></h1>
        <p class="intro-copy"><a href="applications.php">← Moje wnioski</a> · Status: <span class="status-badge status-<?= h($status) ?>"><?= h(ApplicationService::STATUS_LABELS[$status] ?? $status) ?></span></p>
    </section>

    <?php if ($settingsError !== ''): ?>
        <div class="alert alert-error" role="alert"><?= h($settingsError) ?></div>
    <?php endif; ?>
    <?php if ($notice !== ''): ?>
        <div class="alert admin-notice" role="status"><?= h($notice) ?></div>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <strong>Wniosek wymaga poprawy:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php
    $formMode = 'athlete';
    $formAction = 'application.php?id=' . $id;
    $identityLocked = true;
    $readOnly = !$editable;
    $lookupContext = 'athlete';
    require __DIR__ . '/templates/form.php';
    ?>

    <?php if (!$editable && $status !== 'archived'): ?>
        <section class="admin-card">
            <?php if ($status === 'unlock_requested'): ?>
                <h2>Prośba o odblokowanie wysłana</h2>
                <p>Wysłano <?= h(formatDateTime($application['unlock_requested_at'])) ?>. Administrator odblokuje wniosek do ponownej edycji.</p>
            <?php elseif ($status === 'submitted'): ?>
                <h2>Wniosek jest zablokowany</h2>
                <p>Wysłano <?= h(formatDateTime($application['submitted_at'])) ?>. Jeśli chcesz coś poprawić, poproś o odblokowanie.</p>
                <form method="post" action="application.php?id=<?= (int) $id ?>" class="admin-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="request_unlock">
                    <label class="field field-wide"><span>Powód <small>(opcjonalnie)</small></span>
                        <input name="note" maxlength="255">
                    </label>
                    <button class="button button-primary" type="submit">Poproś o odblokowanie do edycji</button>
                </form>
            <?php endif; ?>
        </section>
    <?php elseif ($status === 'archived'): ?>
        <section class="admin-card"><h2>Wniosek zarchiwizowany</h2><p>Wniosek jest tylko do odczytu. Skontaktuj się z administratorem, jeśli wymaga zmian.</p></section>
    <?php endif; ?>

    <?php if ($files !== []): ?>
        <section class="admin-card">
            <h2>Wysłane dokumenty PDF</h2>
            <table class="admin-table">
                <thead><tr><th>Wersja</th><th>Data</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($files as $file): ?>
                    <tr>
                        <td><?= (int) $file['version'] ?></td>
                        <td><?= h(formatDateTime($file['created_at'])) ?></td>
                        <td><a class="button button-secondary" href="application_pdf.php?id=<?= (int) $id ?>&amp;v=<?= (int) $file['version'] ?>">Pobierz PDF</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>

    <?php if ($events !== []): ?>
        <section class="admin-card">
            <h2>Historia</h2>
            <table class="admin-table">
                <tbody>
                <?php foreach ($events as $event): ?>
                    <tr>
                        <td><?= h(formatDateTime($event['created_at'])) ?></td>
                        <td><?= h(ApplicationService::EVENT_LABELS[$event['event']] ?? (string) $event['event']) ?><?= $event['note'] !== null ? ' — ' . h((string) $event['note']) : '' ?></td>
                        <td><?= $event['actor'] === 'admin' ? 'administrator' : 'Ty' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/templates/footer.php'; ?>
<script src="assets/app.js?v=<?= (int) filemtime(__DIR__ . '/assets/app.js') ?>" defer></script>
</body>
</html>
