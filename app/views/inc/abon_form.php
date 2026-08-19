<?php
/*
 *  Project : my.ri.net.ua
 *  File    : abon_form.php
 *  Path    : app/views/inc/abon_form.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 20 Sep 2025 20:22:31
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Форма редактирования данных абонента
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

use billing\core\App;
use config\Conciliation;
use \config\tables\Abon;
use billing\core\base\Lang;
use config\SessionFields;
use config\tables\Module;
use config\tables\User;

Lang::load_inc(__FILE__);

/**
 *  Данные в форму передаются в массиве $abon[]
 *  Поддерживаемые поля описаны константами Abon::F_*
 */

if (isset($_SESSION[SessionFields::FORM_DATA])) {
    $form_data = $_SESSION[SessionFields::FORM_DATA];
    unset($_SESSION[SessionFields::FORM_DATA]);
} else {
    $form_data = [];
}

/** 
 * Данные из контроллера
 * @var array $user 
 * @var array $abon 
*/

if (!isset($abon) || !is_array($abon)) {
    throw new Exception('$abon[] -- не передан');
}

$form_data_fn = function(string $field) use ($form_data, $abon): int|float|string {
    return $form_data[$field] ?? $abon[$field] ?? "";
};

$address = ($form_data_fn(Abon::F_ADDRESS) ? h($form_data_fn(Abon::F_ADDRESS)) : "");
$count_lines_addr = get_count_rows_for_textarea($address);

$comment = ($form_data_fn(Abon::F_COMMENTS) ? h($form_data_fn(Abon::F_COMMENTS)) : "");
$count_lines_comment = get_count_rows_for_textarea($comment);

?>
<div class="row justify-content-center">
<div class="col-12 col-md-10 col-lg-8">
    <div class="card mb-4 w-100 min-w-700">

        <div class="card-header">
            <h3><?= __('Editing a subscriber record | Редактирование записи абонента | Редагування запису абонента') ?>: <?=$form_data_fn(Abon::F_ID)?></h3>
            <h5><span class="text-secondary"><span title="User ID"><?= $user[User::F_ID] ?></span> :: <span title="User Name"><?= $user[User::F_NAME_SHORT] ?></span> :: </span><span title="Abon Address"><?= h($form_data_fn(Abon::F_ADDRESS)); ?></h5>
        </div>
        <form action="<?=Abon::URI_UPDATE;?>/<?=$form_data_fn(Abon::F_ID);?>" method="post">
            <div class="card-body">
                <input type="hidden" name="<?= Abon::POST_REC;?>[<?= Abon::F_ID;?>]" value="<?= $form_data_fn(Abon::F_ID);?>">

                <div class="row mb-3">
                    <!-- ID HASH пользователя 
                     id_hash Индекс 	varchar(64) 	хэш эквивалент для ID 
                    -->
                    <label for="id_hash" class="col-3 col-form-label"><?=__('Abon ID HASH | ID HASH Абонента | ID HASH Абонента');?></label>
                    <div class="col-6">
                        <?php if (!empty($form_data_fn(Abon::F_ID_HASH))): ?>
                        <span class="form-control text-center" title="<?= $form_data_fn(Abon::F_ID_HASH); ?>">********</span>
                        <?php else: ?>
                        <span class="form-control text-center" title="<?= __('Subscriber\'s HASH ID is not set | ID HASH Абонента не установлен | ID HASH Абонента не встановлено'); ?>">-</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-3">
                        <a href="<?= Abon::URI_HASH ?>/<?=$form_data_fn(Abon::F_ID);?>" class="btn btn-secondary px-4"><?= __('Setup HASH | Установить HASH | Встановити HASH'); ?></a>
                    </div>
                </div>

                <div class="row mb-3">
                    <!-- ID пользователя -->
                    <label for="abon_user_id" class="col-3 col-form-label"><?=__('User ID | ID пользователя | ID користувача');?></label>
                    <div class="col-3">
                        <input type="number" class="form-control text-center" id="abon_user_id" name='<?=Abon::POST_REC;?>[<?=Abon::F_USER_ID;?>]' value='<?=intval($form_data_fn(Abon::F_USER_ID));?>' required>
                    </div>
                </div>

                <!-- Адрес подключения -->
                <div class="row mb-3">
                    <label for="abon_address" class="col-3 col-form-label"><?=__('Connection address | Адрес подключения | Адреса підключення');?></label>
                    <div class="col-9">
                        <textarea class="form-control" id="abon_address" rows="<?=$count_lines_addr;?>" name="<?= Abon::POST_REC;?>[<?= Abon::F_ADDRESS;?>]"><?=$address;?></textarea>
                    </div>
                </div>

                <!-- Координаты (Google Maps) -->
                <div class="row mb-3">
                    <label for="abon_coord_gmap" class="col-3 col-form-label"><?= __('Coordinates (Google Maps) | Координаты (Google Maps) | Координати (Google Maps)') ?></label>
                    <div class="col-9">
                        <input type="text" class="form-control text-center text-secondary" id="abon_coord_gmap" name="<?= Abon::POST_REC;?>[<?= Abon::F_COORD_GMAP;?>]" value="<?=($form_data_fn(Abon::F_COORD_GMAP) ? h($form_data_fn(Abon::F_COORD_GMAP)) : "");?>">
                    </div>
                </div>

                <div class="row mb-3">
                    <!-- Дата подключения -->
                    <label for="abon_date_join" class="col-3 col-form-label"><?= __('Connection date | Дата подключения | Дата підключення') ?></label>
                    <div class="col-3">
                        <input type="date" class="form-control w-auto" id="abon_date_join" name="<?= Abon::POST_REC;?>[<?= Abon::F_DATE_JOIN;?>]" value="<?= $form_data_fn(Abon::F_DATE_JOIN) ? date('Y-m-d', $form_data_fn(Abon::F_DATE_JOIN)) : ''; ?>">
                    </div>
                    <!-- Является плательщиком -->
                    <div class="col-3"></div>
                    <div class="col-3 text-nowrap">
                        <input type="checkbox" class="form-check-input align-middle" id="abon_is_payer" name="<?= Abon::POST_REC;?>[<?= Abon::F_IS_PAYER;?>]" value="1" <?= $form_data_fn(Abon::F_IS_PAYER) ? 'checked' : '';?>>
                        <label for="abon_is_payer" class="col-form-label align-middle text-start"><?=__('Payer | Плательщик | Платник')?></label>
                    </div>
                </div>

                <!-- Примечания -->
                <div class="row mb-3">
                    <label for="abon_comments" class="col-3 col-form-label"><?=__('Notes | Примечания | Примітки')?><br>(<?=__('Service field | Служебное поле | Службове поле')?>)</label>
                    <div class="col-9">
                        <textarea class="form-control" id="abon_comments" rows="<?=$count_lines_comment;?>" name="<?= Abon::POST_REC;?>[<?= Abon::F_COMMENTS;?>]"><?=$comment;?></textarea>
                    </div>
                </div>

                <!-- duty_max_warn, duty_max_off, duty_auto_off, duty_wait_days — блок задолженности -->
                <div class="row mb-3 text-center text-secondary fs-7 border-1">
                    <div class="col-5">
                        <div class="form-label">&nbsp;</div>
                        <span class="form-control form-control-sm text-end border-0 text-secondary"><?=__('Service Boundaries | Границы обслуживания | Межі обслуговування')?></span>
                    </div>
                    <!-- Каждая колонка — метка + поле -->
                    <div class="col-2" title="<?=Abon::DESCRIPTIONS[Abon::F_DUTY_MAX_WARN][Lang::code()];?>">
                        <label for="abon_duty_max_warn" class="form-label"><?=__('Warning | Предупреждение | Попередження')?></label>
                        <input type="number" class="form-control form-control-sm text-center text-secondary" id="abon_duty_max_warn" name="<?= Abon::POST_REC;?>[<?= Abon::F_DUTY_MAX_WARN;?>]" value="<?= h($form_data_fn(Abon::F_DUTY_MAX_WARN));?>">
                    </div>
                    <div class="col-2" title="<?=Abon::DESCRIPTIONS[Abon::F_DUTY_MAX_OFF][Lang::code()];?>">
                        <label for="abon_duty_max_off" class="form-label"><?=__('Shutdown | Отключение | Відключення')?></label>
                        <input type="number" class="form-control form-control-sm text-center text-secondary" id="abon_duty_max_off" name="<?= Abon::POST_REC;?>[<?= Abon::F_DUTY_MAX_OFF;?>]" value="<?= h($form_data_fn(Abon::F_DUTY_MAX_OFF));?>">
                    </div>
                    <div class="col-1" title="<?=Abon::DESCRIPTIONS[Abon::F_DUTY_AUTO_OFF][Lang::code()];?>">
                        <label for="abon_duty_auto_off" class="form-label"><?=__('Off | Откл. | Вимик.')?></label>
                        <div class="d-flex justify-content-center align-items-center mt-1">
                            <input type="checkbox" class="form-check-input" id="abon_duty_auto_off" name="<?= Abon::POST_REC;?>[<?= Abon::F_DUTY_AUTO_OFF;?>]" value="1" <?= $form_data_fn(Abon::F_DUTY_AUTO_OFF) ? 'checked' : '';?>>
                        </div>
                    </div>
                    <div class="col-2" title="<?=Abon::DESCRIPTIONS[Abon::F_DUTY_WAIT_DAYS][Lang::code()];?>">
                        <label for="abon_duty_wait_days" class="form-label"><?=__('Expectation | Ожидание | Очікування')?></label>
                        <input type="number" class="form-control form-control-sm text-center text-secondary" id="abon_duty_wait_days" name="<?= Abon::POST_REC;?>[<?= Abon::F_DUTY_WAIT_DAYS;?>]" value="<?= h($form_data_fn(Abon::F_DUTY_WAIT_DAYS));?>">
                    </div>
                </div>
            </div>

            <div class="card-footer text-center">
                <button type="submit" class="btn btn-primary px-4"><?= __('Save | Сохранить | Зберегти'); ?></button>
                <?php if ($form_data_fn(Abon::F_USER_ID) == App::get_user_id()) : ?>
                    <a href="/my" class="btn btn-secondary px-4"><?= __('Return | Вернуться | Повернутись'); ?></a>
                <?php else : ?>
                    <a href="<?=Abon::URI_VIEW;?>/<?=$form_data_fn(Abon::F_USER_ID);?>" class="btn btn-secondary px-4"><?= __('Return | Вернуться | Повернутись'); ?></a>
                <?php endif; ?>
            </div>

        </form>
    </div>
</div>
</div>

