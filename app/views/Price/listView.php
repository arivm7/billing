<?php
/**
 *  Project : my.ri.net.ua
 *  File    : listView.php
 *  Path    : app/views/Price/listView.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 25 Aug 2026 00:31:37
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of listView.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */






/**
 * 
 * Данные из контроллера
 * 
 * @var array $prices Список прайсов
 * @var string|null $current_order Текущая сортировка
 * @var bool|int|null $has_active Фильтр активности
 * @var string $title Заголовок страницы
 * 
 */

use config\tables\Price;
use config\tables\PA;
use config\tables\Module;
use config\Icons;

// Формирование ссылок для сортировки
function makeOrderLink(string $orderBy, ?string $currentOrder, $hasActive): string
{
    $params = ['order_by' => $orderBy];
    if ($hasActive !== null) {
        $params['has_active'] = $hasActive;
    }
    return '?' . http_build_query($params);
}

// Формирование ссылки для фильтра по активности
function makeActiveFilterLink($hasActive): string
{
    $params = [];
    if ($hasActive === null) {
        $params['has_active'] = 1;
    } elseif ($hasActive === 1) {
        $params['has_active'] = 0;
    }
    // если has_active === 0, то сбрасываем фильтр (null)
    return '?' . http_build_query($params);
}

function getActiveFilterLabel($hasActive): string
{
    if ($hasActive === null) {
        return __('All | Все | Всі');
    }
    if ($hasActive === 1) {
        return __('Active | Активные | Активні');
    }
    return __('Inactive | Отключённые | Вимкнені');
}
?>

<div class="container-fluid">
    <div class="row mb-3">
        <div class="col">
            <h1><?= h($title) ?></h1>
        </div>
        <div class="col text-end">
            <?php if (can_add(Module::MOD_PRICE)): ?>
                <a href="<?= Price::URI_EDIT ?>" class="btn btn-success">
                    <img src="<?= Icons::SRC_PLUS ?>" width="16" height="16" alt="[+]">
                    <?= __('Create new price | Создать новый прайс | Створити новий прайс') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="row mb-3">
        <div class="col">
            <div class="btn-group" role="group">
                <a href="<?= makeActiveFilterLink($has_active) ?>" class="btn btn-outline-secondary btn-sm">
                    <?= __('Filter | Фильтр | Фільтр') ?>: <?= getActiveFilterLabel($has_active) ?>
                </a>
            </div>
        </div>
    </div>

    <?php if (empty($prices)): ?>
        <div class="alert alert-info">
            <?= __('No prices found | Прайсы не найдены | Прайси не знайдено') ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover table-bordered">
                <thead> <!-- class="table-light"-->
                    <tr>
                        <th style="text-align: right; width: 60px;">
                            <a href="<?= makeOrderLink(Price::ORDER_BY_F_ID_ASC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by ID ascending | Сортировка по ID по возрастанию | Сортування за ID за зростанням') ?>">▲</a>
                            <a href="<?= makeOrderLink(Price::ORDER_BY_F_ID_DESC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by ID descending | Сортировка по ID по убыванию | Сортування за ID за спаданням') ?>">▼</a>
                            <?= __('ID') ?>
                        </th>
                        <th style="text-align: center; width: 60px;">
                            <?= __('Active | Актив | Актив') ?>
                        </th>
                        <th>
                            <a href="<?= makeOrderLink(Price::ORDER_BY_F_TITLE_ASC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by title ascending | Сортировка по названию по возрастанию | Сортування за назвою за зростанням') ?>">▲</a>
                            <a href="<?= makeOrderLink(Price::ORDER_BY_F_TITLE_DESC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by title descending | Сортировка по названию по убыванию | Сортування за назвою за спаданням') ?>">▼</a>
                            <?= __('Title | Название | Назва') ?>
                        </th>
                        <th style="text-align: center; min-width: 120px;">
                            <a href="<?= makeOrderLink(Price::ORDER_BY_AUTO_ASC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by PP30A ascending | Сортировка по PP30A по возрастанию | Сортування за PP30A за зростанням') ?>">▲</a>
                            <a href="<?= makeOrderLink(Price::ORDER_BY_AUTO_DESC, $current_order, $has_active) ?>" 
                               title="<?= __('Sort by PP30A descending | Сортировка по PP30A по убыванию | Сортування за PP30A за спаданням') ?>">▼</a>
                            <?= __('Price | Стоимость | Вартість') ?>
                        </th>
                        <th style="text-align: center; min-width: 120px;">
                            <?= __('Actions | Действия | Дії') ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prices as $price): ?>
                        <?php 
                            $ppd = (float)$price[Price::F_PAY_PER_DAY];
                            $ppm = (float)$price[Price::F_PAY_PER_MONTH];
                            $pp30a = $ppd * 30 + $ppm;
                            $isActive = (bool)$price[Price::F_ACTIVE];
                            $color = $isActive ? ($pp30a < 0 ? 'red' : 'green') : 'gray';
                            $paCount = $price['pa_count'] ?? 0;
                        ?>
                        <tr>
                            <td style="text-align: right; vertical-align: middle;">
                                <?= h($price[Price::F_ID]) ?>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <?= get_html_CHECK(
                                    $isActive,
                                    title_on: __('Price is active | Прайс активен | Прайс активний'),
                                    title_off: __('Price is inactive | Прайс отключён | Прайс вимкнено')
                                ) ?>
                            </td>
                            <td style="vertical-align: middle;">
                                <span style="font-size: 1.1em; color: <?= $color ?>; font-weight: <?= $isActive ? 'bold' : 'normal' ?>;">
                                    <?= h($price[Price::F_TITLE]) ?>
                                </span>
                                <?php if (!empty($price[Price::F_DESCRIPTION])): ?>
                                    <br>
                                    <span style="color: gray; font-size: 0.85em;">
                                        <?= h($price[Price::F_DESCRIPTION]) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center; vertical-align: middle;">
                                <span style="font-size: 1.1em; color: <?= $pp30a < 0 ? 'red' : 'blue' ?>;">
                                    <?= number_format($pp30a, 2) ?>
                                </span>
                                <br>
                                <span style="color: <?= $ppd > 0 ? 'green' : ($ppd < 0 ? 'red' : 'gray') ?>; font-size: 0.85em;">
                                    <?= number_format($ppd, 2) ?>
                                </span>
                                <span style="color: gray;">|</span>
                                <span style="color: <?= $ppm > 0 ? 'green' : ($ppm < 0 ? 'red' : 'gray') ?>; font-size: 0.85em;">
                                    <?= number_format($ppm, 2) ?>
                                </span>
                            </td>
                            <td style="text-align: left; vertical-align: middle;">
                                <?php if (can_edit(Module::MOD_PRICE)): ?>
                                    <a href="<?= Price::URI_EDIT . '/' . $price[Price::F_ID] ?>" 
                                       class="btn btn-sm btn-outline-primary"
                                       title="<?= __('Edit price | Редактировать прайс | Редагувати прайс') ?>">
                                        <img src="<?= Icons::SRC_EDIT_REC ?>" width="16" height="16" alt="[EDIT]">
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can_view(Module::MOD_ABON) && $paCount > 0): ?>
                                    <span class="badge bg-info" 
                                          title="<?= __('Number of attached price fragments | Количество прикреплённых прайсовых фрагментов | Кількість прикріплених прайсових фрагментів') ?>">
                                        PA: <?= $paCount ?>
                                    </span>
                                <?php endif; ?>
                                
                                <?php if (!$isActive): ?>
                                    <span class="badge bg-secondary">
                                        <?= __('Inactive | Отключён | Вимкнено') ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="row mt-3">
            <div class="col">
                <span class="text-muted">
                    <?= __('Total | Всего | Всього') ?>: <?= count($prices) ?>
                </span>
            </div>
        </div>
    <?php endif; ?>
</div>