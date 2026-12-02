<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/athlete_bootstrap.php';

$errors = [];
if ($dbError !== '') {
    $errors[] = $dbError;
}

if ($pdo !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!AthleteSession::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
    } elseif ($action === 'logout') {
        AthleteSession::logout();
        header('Location: login.php', true, 303);
        exit;
    } elseif ($action === 'create' && $athlete !== null) {
        $id = ApplicationService::create($pdo, (int) $athlete['id'], $licenseYear, 'athlete', athleteName($athlete));
        header('Location: application.php?id=' . $id, true, 303);
        exit;
    }
}

requireAthlete();

$applications = $pdo !== null && $athlete !== null ? ApplicationService::listForAthlete($pdo, (int) $athlete['id']) : [];
$hasCurrentYear = false;
foreach ($applications as $application) {
    if ((int) $application['license_year'] === $licenseYear) {
        $hasCurrentYear = true;
    }
}

$pageTitle = 'Moje wnioski licencyjne';
require __DIR__ . '/templates/athlete_header.php';
?>
<main class="page-shell admin-shell">
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert"><?php foreach ($errors as $error): ?><div><?= h($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <section class="admin-card">
        <h1>Moje wnioski</h1>
        <p>Zawodnik: <strong><?= h(athleteName($athlete)) ?></strong>, licencja nr <strong><?= h((string) $athlete['license_number']) ?></strong>.</p>
        <?php if ($applications === []): ?>
            <p>Nie masz jeszcze żadnego wniosku.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead><tr><th>Rok</th><th>Status</th><th>Wysłano</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($applications as $application): ?>
                    <tr>
                        <td><?= (int) $application['license_year'] ?></td>
                        <td><span class="status-badge status-<?= h((string) $application['status']) ?>"><?= h(ApplicationService::STATUS_LABELS[$application['status']] ?? (string) $application['status']) ?></span></td>
                        <td><?= h(formatDateTime($application['submitted_at'])) ?></td>
                        <td><a class="button button-secondary" href="application.php?id=<?= (int) $application['id'] ?>"><?= in_array($application['status'], ApplicationService::EDITABLE, true) ? 'Edytuj' : 'Otwórz' ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php if (!$hasCurrentYear): ?>
            <form method="post" action="applications.php" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action" value="create">
                <button class="button button-primary" type="submit">Utwórz wniosek na rok <?= (int) $licenseYear ?></button>
            </form>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/templates/footer.php'; ?>
</body>
</html>
