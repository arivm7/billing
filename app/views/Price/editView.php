<?php
/**
 *  Project : my.ri.net.ua
 *  File    : editView.php
 *  Path    : app/views/Price/editView.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 25 Aug 2026 00:32:12
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of editView.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



/**
 * 
 * Данные из контроллера
 * 
 * @var array $price Данные прайса
 * @var bool $can_delete Можно ли удалить
 * @var int $pa_count Количество привязанных PA
 * @var bool $is_new Новый прайс
 * @var string $title Заголовок страницы
 * @var array $tp_list
 * 
 */

//debug($tp_list, '$tp_list');

use config\tables\Price;
use config\Icons;
use config\tables\TP;
use config\tables\User;
use config\tables\Module;


// Восстановление данных из сессии (после ошибки валидации)
if (isset($_SESSION['price_form_data']) && is_array($_SESSION['price_form_data'])) {
    $price = array_merge($price, $_SESSION['price_form_data']);
    unset($_SESSION['price_form_data']);
}

$ppd = (float)($price[Price::F_PAY_PER_DAY] ?? 0);
$ppm = (float)($price[Price::F_PAY_PER_MONTH] ?? 0);
$isActive = (bool)($price[Price::F_ACTIVE] ?? 1);
?>

<div class="container-fluid">
    <div class="row mb-3">
        <div class="col">
            <h1><?= h($title) ?></h1>
        </div>
        <div class="col text-end">
            <a href="<?= Price::URI_LIST ?>" class="btn btn-outline-secondary">
                <img src="<?= Icons::SRC_ICON_LIST ?>" width="16" height="16" alt="[LIST]">
                <?= __('Back to list | К списку | До списку') ?>
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8 mx-auto">
            <form method="post" action="" class="card">
                <div class="card-body">
                    <?php if (!$is_new): ?>
                        <div class="mb-3">
                            <label class="form-label"><?= __('ID') ?></label>
                            <input type="text" class="form-control" value="<?= h($price[Price::F_ID]) ?>" readonly disabled>
                            <input type="hidden" name="<?= Price::POST_REC ?>[<?= Price::F_ID ?>]" value="<?= h($price[Price::F_ID]) ?>">
                        </div>
                    <?php endif; ?>

                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" 
                               id="price_active" 
                               name="<?= Price::POST_REC ?>[<?= Price::F_ACTIVE ?>]" 
                               value="1" 
                               <?= $isActive ? 'checked' : '' ?>>
                        <label class="form-check-label" for="price_active">
                            <?= __('Active | Активен | Активний') ?>
                            <span class="text-muted"><?= __('(price is available for assignment | прайс доступен для назначения | прайс доступний для призначення)') ?></span>
                        </label>
                    </div>

                    <div class="mb-3">
                        <label for="price_title" class="form-label">
                            <?= __('Title | Название | Назва') ?>
                            <span class="text-muted"><?= __('(optional, auto-generated if empty | опционально, генерируется если пусто | опціонально, генерується якщо пусто)') ?></span>
                        </label>
                        <input type="text" class="form-control" 
                               id="price_title" 
                               name="<?= Price::POST_REC ?>[<?= Price::F_TITLE ?>]" 
                               value="<?= h($price[Price::F_TITLE] ?? '') ?>" 
                               placeholder="<?= __('Will be auto-generated | Будет сгенерировано автоматически | Буде згенеровано автоматично') ?>">
                    </div>

                    <div class="mb-3">
                        <label for="price_description" class="form-label">
                            <?= __('Description | Описание | Опис') ?>
                            <span class="text-muted"><?= __('(optional, auto-generated if empty | опционально, генерируется если пусто | опціонально, генерується якщо пусто)') ?></span>
                        </label>
                        <textarea class="form-control" 
                                  id="price_description" 
                                  name="<?= Price::POST_REC ?>[<?= Price::F_DESCRIPTION ?>]" 
                                  rows="2"
                                  placeholder="<?= __('Will be auto-generated | Будет сгенерировано автоматически | Буде згенеровано автоматично') ?>"><?= h($price[Price::F_DESCRIPTION] ?? '') ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="price_tp_id" class="form-label">
                            <?= __('Technical platform | Техническая площадка | Технічний майданчик') ?>
                            <span class="text-muted">(<?= __('optional | опционально | опціонально') ?>)</span>
                        </label>
                        <select class="form-select" id="price_tp_id" name="<?= Price::POST_REC ?>[<?= Price::F_TP_ID ?>]">
                            <option value="0"><?= __('All platforms | Все площадки | Всі майданчики') ?></option>
                            <?php
                            foreach ($tp_list as $tp):
                                $selected = ($price[Price::F_TP_ID] ?? null) == $tp[TP::F_ID] ? 'selected' : '';
                                ?>
                                <option value="<?= $tp[TP::F_ID] ?>" <?= $selected ?>> 
                                    <?= h($tp[TP::F_TITLE]) ?> 
                                </option> 
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <hr>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="price_pay_per_day" class="form-label">
                                    <?= __('Pay per day | Оплата за день | Оплата за день') ?>
                                    <span class="text-muted"><?= __('(грн/сут)') ?></span>
                                </label>
                                <input type="number" step="0.01" min="0" class="form-control" 
                                       id="price_pay_per_day" 
                                       name="<?= Price::POST_REC ?>[<?= Price::F_PAY_PER_DAY ?>]" 
                                       value="<?= number_format($ppd, 2, '.', '') ?>"
                                       <?= ($pa_count > 0 && !$is_new) ? 'readonly class="form-control-plaintext"' : '' ?>>
                                <?php if ($pa_count > 0 && !$is_new): ?>
                                    <div class="form-text text-warning">
                                        <?= __('Cannot change, price is used | Нельзя изменить, прайс используется | Не можна змінити, прайс використовується') ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="price_pay_per_month" class="form-label">
                                    <?= __('Pay per month | Оплата за месяц | Оплата за місяць') ?>
                                    <span class="text-muted"><?= __('(грн/мес)') ?></span>
                                </label>
                                <input type="number" step="0.01" min="0" class="form-control" 
                                       id="price_pay_per_month" 
                                       name="<?= Price::POST_REC ?>[<?= Price::F_PAY_PER_MONTH ?>]" 
                                       value="<?= number_format($ppm, 2, '.', '') ?>"
                                       <?= ($pa_count > 0 && !$is_new) ? 'readonly class="form-control-plaintext"' : '' ?>>
                                <?php if ($pa_count > 0 && !$is_new): ?>
                                    <div class="form-text text-warning">
                                        <?= __('Cannot change, price is used | Нельзя изменить, прайс используется | Не можна змінити, прайс використовується') ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!$is_new): ?>
                        <hr>
                        <div class="row text-muted" style="font-size: 0.85em;">
                            <div class="col-md-6">
                                <strong><?= __('Created | Создан | Створено') ?>:</strong>
                                <?php if ($price[Price::F_CREATION_UID] ?? null): ?>
                                    <?= h($price[Price::F_CREATION_UID]) ?> 
                                (<?= h(__user((int)$price[Price::F_CREATION_UID], field: User::F_NAME_SHORT)) ?>)
                                    <?= date('Y-m-d H:i:s', (int)$price[Price::F_CREATION_DATE]) ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <strong><?= __('Modified | Изменён | Змінено') ?>:</strong>
                                <?php if ($price[Price::F_MODIFIED_UID] ?? null): ?>
                                    <?= h($price[Price::F_MODIFIED_UID]) ?> 
                                    (<?= h(__user((int)$price[Price::F_MODIFIED_UID], field: User::F_NAME_SHORT)) ?>)
                                    <?= date('Y-m-d H:i:s', (int)$price[Price::F_MODIFIED_DATE]) ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if ($pa_count > 0): ?>
                            <div class="mt-2 text-info">
                                <img src="<?= Icons::SRC_INFO ?>" width="16" height="16" alt="[i]">
                                <?= __('This price is used by | Этот прайс используется | Цей прайс використовується') ?> 
                                <strong><?= $pa_count ?></strong> 
                                <?= __('price fragments | прайсовыми фрагментами | прайсовими фрагментами') ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="card-footer d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary" name="cmd_save" value="1">
                            <img src="<?= Icons::SRC_SAVE ?>" width="16" height="16" alt="[SAVE]">
                            <?= __('Save | Сохранить | Зберегти') ?>
                        </button>
                    </div>
                    <div>
                        <?php if ($can_delete && !$is_new && can_del(Module::MOD_PRICE)): ?>
                            <button type="submit" class="btn btn-danger" name="cmd_delete" value="1" 
                                    onclick="return confirm('<?= __('Are you sure you want to delete this price? | Вы уверены, что хотите удалить этот прайс? | Ви впевнені, що хочете видалити цей прайс?') ?>')">
                                <img src="<?= Icons::SRC_DELETE ?>" width="16" height="16" alt="[DEL]">
                                <?= __('Delete | Удалить | Видалити') ?>
                            </button>
                        <?php elseif (!$is_new && !$can_delete): ?>
                            <button type="button" class="btn btn-secondary" disabled title="<?= __('Cannot delete, price is used | Нельзя удалить, прайс используется | Не можна видалити, прайс використовується') ?>">
                                <img src="<?= Icons::SRC_DELETE ?>" width="16" height="16" alt="[DEL]">
                                <?= __('Delete | Удалить | Видалити') ?>
                            </button>
                        <?php endif; ?>
                        
                        <a href="<?= Price::URI_LIST ?>" class="btn btn-outline-secondary">
                            <?= __('Cancel | Отмена | Скасувати') ?>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ppdInput = document.getElementById('price_pay_per_day');
    const ppmInput = document.getElementById('price_pay_per_month');
    const titleInput = document.getElementById('price_title');
    const descInput = document.getElementById('price_description');

    function generateTitle(ppd, ppm) {
        let parts = [];
        if (ppd > 0) {
            parts.push('D-' + String(Math.round(ppd * 30)).padStart(4, '0'));
        }
        if (ppm > 0) {
            parts.push('M-' + String(Math.round(ppm)).padStart(4, '0'));
        }
        return parts.join(' ');
    }

    function generateDescription(ppd, ppm) {
        let parts = [];
        if (ppd > 0) {
            parts.push(ppd.toFixed(2) + ' грн/доб (' + Math.round(ppd * 30) + ' грн/30 діб)');
        }
        if (ppm > 0) {
            parts.push(ppm.toFixed(2) + ' грн/міс (~' + (ppm / 30).toFixed(2) + ' грн/добу)');
        }
        return parts.join(' ');
    }

    function onPriceChange() {
        const ppd = parseFloat(ppdInput.value) || 0;
        const ppm = parseFloat(ppmInput.value) || 0;

        // Автогенерация title, если поле пустое или содержит сгенерированное значение
        const currentTitle = titleInput.value.trim();
        const autoTitle = generateTitle(ppd, ppm);
        if (currentTitle === '' || currentTitle === generateTitle(parseFloat(ppdInput.defaultValue) || 0, parseFloat(ppmInput.defaultValue) || 0)) {
            titleInput.value = autoTitle;
        }

        // Автогенерация description, если поле пустое или содержит сгенерированное значение
        const currentDesc = descInput.value.trim();
        const autoDesc = generateDescription(ppd, ppm);
        if (currentDesc === '' || currentDesc === generateDescription(parseFloat(ppdInput.defaultValue) || 0, parseFloat(ppmInput.defaultValue) || 0)) {
            descInput.value = autoDesc;
        }
    }

    ppdInput.addEventListener('input', onPriceChange);
    ppmInput.addEventListener('input', onPriceChange);

    // Сохраняем значения по умолчанию для определения, были ли поля изменены вручную
    ppdInput.defaultValue = ppdInput.value;
    ppmInput.defaultValue = ppmInput.value;
});
</script>
