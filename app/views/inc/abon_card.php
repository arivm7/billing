<?php
/*
 *  Project : my.ri.net.ua
 *  File    : abon_card.php
 *  Path    : app/views/inc/abon_card.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 20 Sep 2025 20:22:31
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Карточка абонента с вкладками
 * Включает в себя: 
 * - Карточку абонента (abon_view.php)
 * - Таб прайсовых фрагментов (pa_view.php)
 * - Таб уведомлений (notify_view.php)
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

use billing\core\App;
use config\tables\Abon;
use config\tables\PA;
use billing\core\base\Lang;
use config\Icons;
use config\tables\Module;
use config\tables\Price;
use config\Conciliation;
use config\tables\Pay;
use config\tables\Notify;
use config\tables\Invoice;

Lang::load_inc(__FILE__);

/** @var array $item -- Поддержка функции Аккордеона в ней передаваемый элемент */
/** @var array $abon */

if (isset($item) && !isset($abon)) { $abon = $item; }

?>
<div class="container-fluid">
    <ul class="nav nav-tabs justify-content-end" id="my_tab_abon_data<?=$abon[Abon::F_ID]?>" role="tablist">
        <!-- Таб абонентского подключения -->
        <li class="nav-item" role="presentation">
            <a class="nav-link active" data-bs-toggle="tab" href="#tab_abon_<?=$abon[Abon::F_ID]?>" role="tab"><small><?=__('Abonent connection');?></small></a>
        </li>
        <!-- Таб прайсовых фрагментов -->
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="tab" href="#tab_pa_<?=$abon[Abon::F_ID]?>" role="tab"><small><?=__('Price charges');?></small></a>
        </li>
        <!-- Таб уведомлений -->
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="tab" href="#tab_notify_<?=$abon[Abon::F_ID]?>" role="tab"><small><?=__('Notifications');?></small></a>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <!-- 

            [ Контент вкладки абонентского подключения ] 

        -->
        <div class="tab-pane fade show active" id="tab_abon_<?=$abon[Abon::F_ID]?>" role="tabpanel">
            <?php require DIR_INC . '/abon_view.php'; ?>
        </div>
        <!-- 

            [ Контент вкладки прайсовых фрагментов ] 

        -->
        <div class="tab-pane fade" id="tab_pa_<?=$abon[Abon::F_ID]?>" role="tabpanel">
            <!-- Перебор подключенных прайсовых фрагментов -->
            <div class="container-fluid mt-4">
                <?php
                    if ($abon[PA::TABLE]) {
                        echo get_html_accordion(
                                table: $abon[PA::TABLE],
                                file_view: DIR_INC . '/pa_view.php',
                                func_get_title: function(array $pa) {
                                        $left = "<span class='text font-monospace text-secondary small'>"
                                                    . ($pa[PA::F_DATE_START] ? date(DATE_FORMAT, $pa[PA::F_DATE_START]) : '____-__-__') . ' | '
                                                    . ($pa[PA::F_DATE_END] ? date(DATE_FORMAT, $pa[PA::F_DATE_END]) : '____-__-__') . ' | '
                                                . "</span>"
                                                . "<span class='text-info' title='".$pa[PA::F_PRICE_DESCR]."'>".$pa[PA::F_PRICE_TITLE]."</span>"
                                                . (can_use(Module::MOD_PA) 
                                                    ?   "<span class='text font-monospace text-secondary small'> | </span>"
                                                        . $pa[PA::F_NET_NAME]
                                                    :   ""
                                                  );
                                                
                                        $right = '<span class="text-nowrap small">'
                                                . get_html_pa_status(__pa_age($pa))
                                                . "&nbsp;&nbsp;&nbsp;|&nbsp;&nbsp;&nbsp;"
                                                . '</span>';
                                        $title = get_html_content_left_right(
                                                    left:  $left,
                                                    right: $right,
                                                    add_class: 'w-100');
                                        return $title;
                                }
                        );
                    } else {
                        echo "<br><div class='alert alert-info' role='alert'>".__('No active prices')."</div>";
                    }
                ?>
            </div>
        </div>
        <!-- 

            [ Контент вкладки уведомлений ] 

        -->
        <div class="tab-pane fade" id="tab_notify_<?=$abon[Abon::F_ID]?>" role="tabpanel">
            <div class="container-fluid mt-4">
            <?php require DIR_INC . '/notify_view.php'; ?>
            </div>
        </div>

    </div>
</div>

<!-- Панель действий -->
<div class="row container-fluid ms-0 mt-4">
    <div class="col justify-content-start">
        
        <!-- Форма "Сверка платежей" -->
        <?php if (can_view([Module::MOD_MY_CONCILIATION, Module::MOD_CONCILIATION])) : ?>
            <a href="<?=Conciliation::URI_INTERVALS;?>/<?=$abon[Abon::F_ID];?>" class="btn btn-outline-info btn-sm me-1" target="_self" title="<?= __('Reconciliation'); ?>">
                <img src="<?=Icons::SRC_GUH_REPORT;?>" alt="" width="18" height="18"><?= __('Reconciliation'); ?></a>
        <?php endif; ?>
        
        <!-- Список платежей -->
        <?php if (can_view([Module::MOD_MY_PAYMENTS, Module::MOD_PAYMENTS])) : ?>
            <a href="<?=Pay::URI_LIST;?>/<?=$abon[Abon::F_ID];?>" class="btn btn-outline-info btn-sm me-1" target="_self" title="<?= __('Full list of subscriber payments'); ?>">
                <span class="fw-bold">₴₴</span> <?= __('Payments'); ?></a>
        <?php endif; ?>
        
        <!-- Внесение платежа -->
        <?php if (can_add([Module::MOD_PAYMENTS])) : ?>
            <a href="<?=Pay::URI_FORM;?>?<?=Abon::F_GET_ID;?>=<?=$abon[Abon::F_ID];?>" class="btn btn-outline-info btn-sm me-1" target="_self" title="<?= __('Deposit funds to your personal account'); ?>">
                <span class="fw-bold">+₴</span> <?= __('Make a payment'); ?></a>
        <?php endif; ?>
        
        <!-- Информационные уведомления -->
        <?php if (can_add([Module::MOD_NOTICE])) : ?>
            <a href="<?=Notify::URI_INFO;?>/<?=$abon[Abon::F_ID];?>" class="btn btn-outline-info btn-sm me-1" target="_self" title="<?= __('List of Information messages'); ?>">
                <span class="fw-bold">SMS</span> <?= __('Informers'); ?></a>
        <?php endif; ?>
        
        <!-- Счета -- Акты -->
        <?php if (can_view([Module::MOD_INVOICES, Module::MOD_MY_INVOICES])) : ?>
            <a href="<?=Invoice::URI_LIST;?>/<?=$abon[Abon::F_ID];?>" class="btn btn-outline-info btn-sm me-1" target="_self" title="<?= __('View the list of issued invoices and acts'); ?>">
                <i class="bi bi-receipt"></i> <?= __('Bills'); ?></a>
        <?php endif; ?>
        
    </div>
</div>

<?php
unset($abon);
unset($item);
?>