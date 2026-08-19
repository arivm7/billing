<?php
/**
 *  Project : my.ri.net.ua
 *  File    : notice_block.php
 *  Path    : app/views/inc/notice_block.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 28 Nov 2025 22:00:41
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of notice_block.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



/**
 * @var string $notice_title    -- Заголовок блока информера
 * @var string $notice_text     -- Текст информера
 * @var int $sms_print_num      -- Номер информера в массиве информеров на странице (для сохранения в базе при необходимости)
 * @var int $first_line_attr    -- Опциональный параметр для первой строки информера для визуального оформления на странице
 */

use config\Icons;
use config\tables\Notify;

$first_line_attr ??= '';

$html_text = ($first_line_attr 
                ? first_line_attr(str_replace([CR, '\n', "\n"], '<br>', h($notice_text)), $first_line_attr) 
                : str_replace([CR, '\n', "\n"], '<br>', h($notice_text)) /* nl2br() */ );
?>
<fieldset class="border mt-4 p-3">
    <legend class="text-info text-start"><?= $notice_title; ?></legend>
    <div>
        <?= $html_text; ?> 
    </div>
    <div class="text-secondary text-end">
        <button class="btn btn-outline-primary btn-sm p-1 copy-btn" data-text='<?= $notice_text; ?>'>
            <img src="<?= Icons::SRC_ICON_CLIPBOARD; ?>" title="<?= __('Copy to clipboard | Скопировать в clipboard | Скопіювати у clipboard') ?>" alt="[copy]" height="30rem">
        </button><br>
        <label><span class="text-secondary"><?=__('Register SMS | Регистрировать СМС | Зареєструвати СМС')?>: </span>
        <input class="form-check-input" form="f1" name="<?=Notify::POST_REC;?>[msg][<?= $sms_print_num; ?>][register]" value="1" type="checkbox" /></label>
        <input form="f1" name="<?=Notify::POST_REC;?>[msg][<?= $sms_print_num; ?>][text]" type="hidden" value="<?= h($notice_text); ?>" />
    </div>
</fieldset>
<?php $sms_info = get_sms_info_rec($notice_text); ?>
<div class='text-secondary fs-7'>
    <?php 
        $format = __(
              'Number of characters: %d. Total SMS: %d (Of which %d are complete, and %d from %d characters in the last)'
            . ' | '
            . 'Количество символов: %d. Всего СМС: %d (Из них %d полных, и %d из %d символов в последнем)'
            . ' | '
            . 'Кількість символів: %d. Всього SMS: %d (З них %d повних, і %d із %d символів в останньому)'
            );
        printf($format, $sms_info['len'], $sms_info['count_sms'], $sms_info['full_sms'], $sms_info['char_in_last_sms'], $sms_info['chars1sms']);
    ?>
    
</div>
<br>