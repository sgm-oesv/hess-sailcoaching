<?php
$value = static fn (string $key): string => e($formInput[$key] ?? '');
$consentText = $settings['consent_text_' . $lang] ?? '';
if (trim($consentText) === '') {
    $consentText = t('consent', $lang);
}
$registrationMessage = $registrationMessage ?? null;
?>
<div class="registration-card">
    <h2><?= e(t('registration_title', $lang)) ?></h2>
    <?php if ($registrationMessage !== null): ?>
        <div class="flash flash-success registration-confirmation" role="status"><?= e($registrationMessage) ?></div>
    <?php else: ?>
    <p><?= e(t('registration_intro', $lang)) ?></p>

    <?php if ($formErrors): ?>
        <div class="form-errors" role="alert">
            <strong><?= e(t('error', $lang)) ?></strong>
            <ul>
                <?php foreach (array_unique($formErrors) as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form class="registration-form" method="post" action="<?= e(url('register')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="page_id" value="<?= (int) $page['id'] ?>">
        <input type="hidden" name="language" value="<?= e($lang) ?>">
        <input type="hidden" name="form_started" value="<?= time() ?>">
        <div class="hp-field" aria-hidden="true">
            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>

        <div class="form-grid">
            <div class="form-field">
                <label for="registration-name"><?= e(t('name', $lang)) ?> *</label>
                <input id="registration-name" type="text" name="name" value="<?= $value('name') ?>" required maxlength="190" autocomplete="name">
            </div>
            <div class="form-field">
                <label for="registration-email"><?= e(t('email', $lang)) ?> *</label>
                <input id="registration-email" type="email" name="email" value="<?= $value('email') ?>" required maxlength="190" autocomplete="email">
            </div>
            <div class="form-field form-field-full">
                <label for="registration-address"><?= e(t('address', $lang)) ?> *</label>
                <textarea id="registration-address" name="address" rows="3" required autocomplete="street-address"><?= $value('address') ?></textarea>
            </div>
            <div class="form-field">
                <label for="registration-birth"><?= e(t('birth_date', $lang)) ?> *</label>
                <input id="registration-birth" type="date" name="birth_date" value="<?= $value('birth_date') ?>" required autocomplete="bday">
            </div>
            <div class="form-field">
                <label for="registration-boat"><?= e(t('boat_class', $lang)) ?> *</label>
                <input id="registration-boat" type="text" name="boat_class" value="<?= $value('boat_class') ?>" required maxlength="190">
            </div>
            <div class="form-field form-field-full">
                <label for="registration-date"><?= e(t('preferred_date', $lang)) ?> *</label>
                <textarea id="registration-date" name="preferred_date" rows="3" required aria-describedby="preferred-date-help"><?= $value('preferred_date') ?></textarea>
                <small id="preferred-date-help"><?= e(t('preferred_date_help', $lang)) ?></small>
            </div>
            <div class="form-field form-field-full checkbox-field">
                <label>
                    <input type="checkbox" name="charter_boat" value="1"<?= !empty($formInput['charter_boat']) ? ' checked' : '' ?>>
                    <?= e(t('charter_boat', $lang)) ?>
                </label>
            </div>
            <div class="form-field form-field-full checkbox-field">
                <label>
                    <input type="checkbox" name="consent" value="1" required<?= !empty($formInput['consent']) ? ' checked' : '' ?>>
                    <span><?= e($consentText) ?></span>
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button class="button" type="submit"><?= e(t('submit', $lang)) ?></button>
            <span class="required-note"><?= e(t('required_note', $lang)) ?></span>
        </div>
    </form>
    <?php endif; ?>
</div>
