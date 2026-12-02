<?php
/*
 * Wspólny szablon formularza wniosku (tryb anonimowy i zawodnika po zalogowaniu).
 * Zmienne: $formMode ('public'|'athlete'), $formAction, $csrfToken, $form, $competitions,
 * $selectedDisciplines, $categoryLabels, $calendarLabels, $licenseYear, $declarationChecked,
 * $privacyChecked, $identityLocked, $readOnly, $lookupContext, $captchaQuestion (tylko public).
 */
$identityAttr = $identityLocked ? ' readonly' : '';
$emailEnabled = $emailEnabled ?? true;
?>
        <form id="license-form" method="post" action="<?= h($formAction) ?>" data-lookup-context="<?= h($lookupContext) ?>">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <div class="honeypot" aria-hidden="true">
                <label for="website">Nie wypełniaj tego pola</label>
                <input id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <fieldset class="form-lock"<?= $readOnly ? ' disabled' : '' ?>>

            <section class="form-card">
                <div class="section-heading">
                    <span class="section-number">01</span>
                    <div><h2>Dane zawodnika</h2><p>Wpisz dane zgodne z patentem i aktualną licencją.</p></div>
                </div>
                <div class="form-grid">
                    <label class="field"><span>Imię <b>*</b></span>
                        <input name="applicant[first_name]" maxlength="50" autocomplete="given-name" required<?= $identityAttr ?> value="<?= h($form['first_name']) ?>">
                    </label>
                    <label class="field"><span>Nazwisko <b>*</b></span>
                        <input name="applicant[last_name]" maxlength="50" autocomplete="family-name" required<?= $identityAttr ?> value="<?= h($form['last_name']) ?>">
                    </label>
                    <label class="field"><span>Numer patentu strzeleckiego <small>(opcjonalnie)</small></span>
                        <input name="applicant[patent]" maxlength="30" value="<?= h($form['patent']) ?>">
                    </label>
                    <label class="field"><span>Numer posiadanej licencji <b>*</b></span>
                        <input name="applicant[license]" maxlength="30" required<?= $identityAttr ?> value="<?= h($form['license']) ?>">
                    </label>
                    <label class="field"><span>PESEL <small>(opcjonalnie)</small></span>
                        <input name="applicant[pesel]" inputmode="numeric" pattern="[0-9]{11}" minlength="11" maxlength="11" autocomplete="off" value="<?= h($form['pesel']) ?>">
                        <small>11 cyfr, bez spacji i kresek</small>
                    </label>
                    <label class="field"><span>Numer telefonu <small>(opcjonalnie)</small></span>
                        <input name="applicant[phone]" type="tel" maxlength="24" autocomplete="tel" value="<?= h($form['phone']) ?>">
                    </label>
                </div>
                <div class="lookup-box">
                    <button class="button button-secondary" type="button" data-lookup-button>Wyszukaj moje starty</button>
                    <p class="privacy-note" data-lookup-status role="status" aria-live="polite">Numer licencji ma pierwszeństwo. Jeśli go nie podasz, wyszukamy starty po imieniu i nazwisku.</p>
                </div>
            </section>

            <section class="form-card">
                <div class="section-heading">
                    <span class="section-number">02</span>
                    <div><h2>Dyscypliny</h2><p>Wybierz od jednej do trzech dyscyplin, w których przedłużasz licencję.</p></div>
                </div>
                <fieldset class="category-options" data-disciplines>
                    <legend>Dyscypliny <b>*</b></legend>
                    <?php foreach ($categoryLabels as $category => $label): ?>
                        <label class="check-option">
                            <input type="checkbox" name="disciplines[]" value="<?= h($category) ?>" <?= in_array($category, $selectedDisciplines, true) ? 'checked' : '' ?>>
                            <span><?= h($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="privacy-note">Ręcznie dostępne są 4 miejsca dla jednej dyscypliny i po 2 kolejne dla każdej następnej. Wyszukiwanie może ujawnić dodatkowe starty; wniosek PDF obsługuje maksymalnie 8, więc usuń nadmiarowe pozycje przed wysłaniem lub pobraniem.</p>
            </section>

            <section class="form-card" data-competitions-section>
                <div class="section-heading">
                    <span class="section-number">03</span>
                    <div><h2>Starty w zawodach</h2><p>Wpisz co najmniej jeden start. Dla każdych zawodów wybierz jedną z wybranych dyscyplin.</p></div>
                </div>
                <noscript><p>Bez JavaScript widoczne są wszystkie miejsca. Wniosek PDF obsługuje maksymalnie 8 startów.</p></noscript>
                <div class="competition-list">
                    <?php foreach ($competitions as $index => $competition): ?>
                        <fieldset class="competition-row" data-competition data-index="<?= $index ?>">
                            <legend><span class="row-index"><?= sprintf('%02d', $index + 1) ?></span> Zawody</legend>
                            <button type="button" class="button button-secondary remove-start-button" data-remove-start disabled>Usuń nadmiarowy start</button>
                            <div class="form-grid competition-grid">
                                <label class="field field-wide"><span>Nazwa zawodów</span>
                                    <input name="competitions[<?= $index ?>][name]" maxlength="80" data-required-when-active value="<?= h($competition['name']) ?>">
                                </label>
                                <label class="field"><span>Data</span>
                                    <input name="competitions[<?= $index ?>][date]" type="date" data-required-when-active value="<?= h($competition['date']) ?>">
                                </label>
                                <label class="field"><span>Miejsce</span>
                                    <input name="competitions[<?= $index ?>][location]" maxlength="60" data-required-when-active value="<?= h($competition['location']) ?>">
                                </label>
                            </div>
                            <div class="row-options">
                                <fieldset class="category-options">
                                    <legend>Dyscyplina <b>*</b></legend>
                                    <?php
                                    foreach ($categoryLabels as $category => $label):
                                    ?>
                                        <label class="check-option" data-category-option>
                                            <input type="radio" name="competitions[<?= $index ?>][category]" value="<?= h($category) ?>" <?= in_array($category, $competition['categories'], true) ? 'checked' : '' ?>>
                                            <span><?= h($label) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </fieldset>
                                <label class="check-option mzss-toggle">
                                    <input type="checkbox" name="competitions[<?= $index ?>][in_mzss]" value="1" data-mzss-toggle <?= $competition['in_mzss'] ? 'checked' : '' ?>>
                                    <span>Zawody w kalendarzu MZSS</span>
                                </label>
                            </div>
                            <fieldset class="category-options calendar-options" data-calendar-options>
                                <legend>Kalendarz zawodów <b>*</b></legend>
                                <?php foreach ($calendarLabels as $calendar => $label): ?>
                                    <label class="check-option">
                                        <input type="radio" name="competitions[<?= $index ?>][calendar]" value="<?= h($calendar) ?>" <?= $competition['calendar'] === $calendar ? 'checked' : '' ?>>
                                        <span><?= h($label) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <p class="privacy-note">Zaznacz kalendarz do wpisania w PDF. Zawody mogą jednocześnie znajdować się w kalendarzu MZSS i innym kalendarzu.</p>
                            <div class="url-field" data-url-field <?= $competition['in_mzss'] ? 'hidden' : '' ?>>
                                <label class="field"><span>Link do strony zawodów <b>*</b></span>
                                    <input name="competitions[<?= $index ?>][url]" type="url" maxlength="250" placeholder="https://…" data-required-when-active value="<?= h($competition['url']) ?>">
                                    <small>Link zostanie umieszczony w treści wiadomości e-mail.</small>
                                </label>
                            </div>
                            <label class="field remarks-field"><span>Uwagi <small>(opcjonalnie)</small></span>
                                <input name="competitions[<?= $index ?>][remarks]" maxlength="120" value="<?= h($competition['remarks']) ?>">
                            </label>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="form-card">
                <div class="section-heading">
                    <span class="section-number">04</span>
                    <div><h2>Oświadczenia i wysyłka</h2><p>Rok licencji: <strong><?= h((string) $licenseYear) ?></strong>. Data i miejscowość zostaną wpisane do wniosku.</p></div>
                </div>
                <div class="form-grid">
                    <label class="field"><span>Miejscowość <b>*</b></span>
                        <input name="applicant[application_place]" maxlength="60" autocomplete="address-level2" required value="<?= h($form['application_place']) ?>">
                    </label>
                    <label class="field"><span>Data wniosku <b>*</b></span>
                        <input name="applicant[application_date]" type="date" required value="<?= h($form['application_date']) ?>">
                    </label>
                </div>
                <div class="declarations">
                    <label class="check-option declaration">
                        <input type="checkbox" name="declaration" value="1" <?= $declarationChecked ? 'checked' : '' ?>>
                        <span>Potwierdzam prawdziwość podanych danych i zapoznałem(-am) się z oświadczeniami zawartymi we wniosku. <b>*</b></span>
                    </label>
                    <label class="check-option declaration">
                        <input type="checkbox" name="privacy_consent" value="1" <?= $privacyChecked ? 'checked' : '' ?>>
                        <span>Zapoznałem(-am) się z informacją o przetwarzaniu danych zamieszczoną w dokumencie PDF. <b>*</b></span>
                    </label>
                </div>
                <?php if ($formMode === 'athlete'): ?>
                    <p class="privacy-note">Wniosek jest zapisywany na Twoim koncie i przechowywany wraz z wygenerowanymi dokumentami PDF. Dostęp mają do niego Ty oraz administrator. PESEL, jeśli go podasz, jest zapisywany w postaci zaszyfrowanej (o ile serwer ma skonfigurowany klucz).</p>
                <?php else: ?>
                    <p class="privacy-note">Dane są używane wyłącznie do przygotowania wniosku i wysłania wiadomości. Formularz nie zapisuje ich w bazie; tymczasowy PDF jest usuwany po pobraniu, a wygasłe pliki są sprzątane przy kolejnych wejściach na stronę.</p>
                <?php endif; ?>
            </section>

            </fieldset>

            <?php if ($formMode === 'public'): ?>
                <label class="field captcha-field"><span>Pytanie zabezpieczające (wymagane do wysyłki e-mail): <?= h($captchaQuestion) ?> <b>*</b></span>
                    <input name="captcha" maxlength="30" autocomplete="off" autocapitalize="none" placeholder="Wpisz jedno słowo (wielkość liter bez znaczenia)">
                </label>

                <div class="submit-row">
                    <p>Pola oznaczone <b>*</b> są wymagane. Możesz pobrać PDF bez wysyłania e-maila.</p>
                    <div class="submit-actions">
                        <button class="button button-secondary" type="submit" name="action" value="download">Pobierz PDF</button>
                        <button class="button button-primary" type="submit" name="action" value="send"><span>Przygotuj i wyślij wniosek</span><span aria-hidden="true">→</span></button>
                    </div>
                </div>
            <?php elseif (!$readOnly): ?>
                <div class="submit-row">
                    <p>Pola oznaczone <b>*</b> są wymagane przy wysłaniu. „Zapisz” zachowuje wersję roboczą bez sprawdzania kompletności. „Wyślij do zatwierdzenia” zgłasza wniosek w panelu administratora<?= $emailEnabled ? ', a „Wyślij e-mailem” dodatkowo przesyła go pocztą z PDF' : ' (wysyłka e-mailem jest wyłączona)' ?>.</p>
                    <div class="submit-actions">
                        <button class="button button-secondary" type="submit" name="action" value="download">Pobierz PDF</button>
                        <button class="button button-secondary" type="submit" name="action" value="save">Zapisz</button>
                        <button class="button button-primary" type="submit" name="action" value="submit" data-confirm="Po wysłaniu do zatwierdzenia wniosek zostanie zablokowany do edycji. Kontynuować?"><span>Wyślij do zatwierdzenia</span><span aria-hidden="true">→</span></button>
                        <?php if ($emailEnabled): ?>
                            <button class="button button-primary" type="submit" name="action" value="send" data-confirm="Wniosek zostanie wysłany e-mailem i zablokowany do edycji. Kontynuować?" title="Wysyła wniosek z PDF na adresy odbiorców i kopię do Ciebie"><span>Wyślij e-mailem</span><span aria-hidden="true">→</span></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </form>
