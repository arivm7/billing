<?php
/**
 *  Project : my.ri.net.ua
 *  File    : combineView.php
 *  Path    : app/views/Dev/combineView.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 25 Aug 2026 00:33:17
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of combineView.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */


/**
 * Данные из контроллера
 * 
 * @var string $title
 * @var array  $tp
 * @var bool   $device_connected
 * @var string $device_hostname
 * @var array  $device_state
 * @var array  $device_description
 * @var array  $data_tables
 * @var array  $raw_tables
 * 
 */

//debug([
//    '$_SERVER' => $_SERVER,
//    '$device_connected' => $device_connected,
    // '$title' => $title,
    // '$tp' => $tp,
    // '$device_state' => $device_state,
//     '$device_description' => $device_description,
    // '$table_data' => $table_data,
    // '$raw_tables' => $raw_tables,
//], 'Данные из контроллера');

use billing\core\base\Lang;
use billing\core\App;
use config\tables\TP;
use config\Mik;

$danger = fn($value) => 
        '<span class="badge text-bg-danger">'.$value.'</span>';

$info = fn($value) => 
        '<span class="badge text-bg-info">'.$value.'</span>';

$warn = fn($value) => 
        '<span class="badge text-bg-warning">'.$value.'</span>';

$gray = fn($value) => 
        '<span class="text-secondary">'.$value.'</span>';

$out = fn($prefix, $field, $value) => 
        ($prefix ? '<span class="text-secondary">'.$prefix.': </span>' : '') 
        . '<span class="text-success" title="'.$field."\n".(Mik::FIELDS_DESCRIPTIONS[App::lang()][$field] ?? '-').'">'.$value.'</span>';

?>

<div class='d-flex justify-content-between align-items-top'>
    <div>
        <h3><?= $title ?></h3>
    </div>
    <div>
        <h3 class="text-info"><?= $tp[TP::F_TITLE] ?></h3>
        <h3 class="text-info"><?= $device_hostname ?></h3>
    </div>
</div>

<?php if ($device_connected): ?>
<!--
<?= get_html_table([$device_description]); ?>
<?= get_html_table([$device_state]); ?>
-->
<table class="table table-striped table-hover table-bordered">
    <tbody>
        <tr>
            <td><?= $out('BOARD',   Mik::F_RES_PLATFORM,          $device_description[Mik::F_RES_PLATFORM]) ?> | 
                <?= $out('',        Mik::F_RES_BOARD_NAME,        $device_description[Mik::F_RES_BOARD_NAME]) ?> | 
                <?= $out('',        Mik::F_RES_ARCHITECTURE_NAME, $device_description[Mik::F_RES_ARCHITECTURE_NAME]) ?> | 
                <?= $out('',        Mik::F_RES_VERSION,           $device_description[Mik::F_RES_VERSION]) ?> | 
                <?= $out('',        Mik::F_RES_FACTORY_SOFTWARE,  $device_description[Mik::F_RES_FACTORY_SOFTWARE]) ?></td>
            <td><?= $out('CPU',     Mik::F_RES_CPU_NAME,          $device_description[Mik::F_RES_CPU_NAME]) ?> | 
                <?= $out('CORE',    Mik::F_RES_CPU_COUNT,         $device_description[Mik::F_RES_CPU_COUNT]) ?> | 
                <?= $out('FREQ',    Mik::F_RES_CPU_FREQUENCY,     $device_description[Mik::F_RES_CPU_FREQUENCY]) ?></td>
        </tr>
        <tr>
            <td>
                <?= $out('MEM',     Mik::F_RES_TOTAL_MEM,         format_bytes($device_state[Mik::F_RES_TOTAL_MEM])) . $gray(' | ') ?>
                <?= $out('',        Mik::F_RES_FREE_MEM,          format_bytes($device_state[Mik::F_RES_FREE_MEM])) . $gray(' | ') ?>
                <?= $out('',        Mik::F_RES_FREE_MEM_PERCENT,       
                            ($device_state[Mik::F_RES_FREE_MEM_PERCENT] < App::get_config('mik_treshold_free_mem')
                                ? $danger($device_state[Mik::F_RES_FREE_MEM_PERCENT].'%')
                                :         $device_state[Mik::F_RES_FREE_MEM_PERCENT].'%'
                            )
                        ) ?> | 
                <?= $out('HDD',     Mik::F_RES_TOTAL_HDD_SPACE,   format_bytes($device_state[Mik::F_RES_TOTAL_HDD_SPACE])) . $gray(' | ') ?>
                <?= $out('',        Mik::F_RES_FREE_HDD_SPACE,    format_bytes($device_state[Mik::F_RES_FREE_HDD_SPACE])) . $gray(' | ') ?>
                <?= $out('',        Mik::F_RES_FREE_HDD_SPACE_PERCENT,
                            ($device_state[Mik::F_RES_FREE_HDD_SPACE_PERCENT] < App::get_config('mik_treshold_free_hdd')
                                ? $danger($device_state[Mik::F_RES_FREE_HDD_SPACE_PERCENT].'%')
                                :         $device_state[Mik::F_RES_FREE_HDD_SPACE_PERCENT].'%'
                            )
                        ) ?>
            </td>
            <td>
                <?= $out('CPU',     Mik::F_RES_CPU_LOAD,          
                            ( $device_state[Mik::F_RES_CPU_LOAD] > App::get_config('mik_treshold_cpu_load_dang')
                                ? $danger($device_state[Mik::F_RES_CPU_LOAD] . '%')
                                : ( $device_state[Mik::F_RES_CPU_LOAD] > App::get_config('mik_treshold_cpu_load_warn')
                                    ? $warn($device_state[Mik::F_RES_CPU_LOAD] . '%')
                                    : ( $device_state[Mik::F_RES_CPU_LOAD] > App::get_config('mik_treshold_cpu_load_info')
                                        ? $info($device_state[Mik::F_RES_CPU_LOAD] . '%')
                                        : $device_state[Mik::F_RES_CPU_LOAD] . '%'
                                    )
                                )
                            )
                        ) ?> |
                <?= $out('UPTIME',  Mik::F_RES_UPTIME,            format_time($device_state[Mik::F_RES_UPTIME], short: true)) ?> | 
                <?= $out('BAD',     Mik::F_RES_BAD_BLOCKS,        
                            ( $device_state[Mik::F_RES_BAD_BLOCKS] == 0 
                                ? $device_state[Mik::F_RES_BAD_BLOCKS] 
                                : '<span class="badge text-bg-danger">'.$device_state[Mik::F_RES_BAD_BLOCKS].'</span>' 
                            )
                        ) ?>
            </td>
        </tr>
    </tbody>
</table>



<div class="accordion" id="accordion1">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse1" aria-expanded="false" aria-controls="collapse1">
                <?= __('Raw tables from the device | Сырые таблицы из устройства | Необроблені таблиці з пристрою'); ?>
            </button>
        </h2>
        <div id="collapse1" class="accordion-collapse collapse" data-bs-parent="#accordion1">
            <div class="accordion-body">
                <div class="container-fluid">
                    <ul class="nav nav-tabs" id="myTab" role="tablist">
                        <?php foreach ($raw_tables as $t_title => $t): ?>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" data-bs-toggle="tab" href="#tab_<?= md5('RAW_'.$t_title) ?>" role="tab"><?= $t_title ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="tab-content" id="myTabContent">
                        <?php foreach ($raw_tables as $t_title => $t): ?>
                            <div class="tab-pane fade" id="tab_<?= md5('RAW_'.$t_title) ?>" role="tabpanel"> <!-- show active -->
                                <h3><?= $t_title ?></h3>
                                <?= get_html_table(t: $t, show_No: 1); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapse2" aria-expanded="true" aria-controls="collapse2">
                <?= __('Analytical tables | Аналитичские таблицы | Аналітичні таблиці'); ?>
            </button>
        </h2>
        <div id="collapse2" class="accordion-collapse collapse show" data-bs-parent="#accordion1">
            <div class="accordion-body">
                <div class="container-fluid">
                    <ul class="nav nav-tabs" id="myTab" role="tablist">
                        <?php foreach ($data_tables as $t_title => $t): ?>
                            <li class="nav-item" role="presentation">
                                <a class="nav-link" data-bs-toggle="tab" href="#tab_<?= md5($t_title) ?>" role="tab"><?= $t_title ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="tab-content" id="myTabContent">
                        <?php foreach ($data_tables as $t_title => $t): ?>
                            <div class="tab-pane fade" id="tab_<?= md5($t_title) ?>" role="tabpanel"> <!-- show active -->
                                <h3><?= $t_title ?></h3>
                                <?= get_html_table(t: $t, show_No: 1); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php else: ?>

<h4 class="text-danger"><?= __('Error connecting to the device. | Ошибка подключения к устройству | Помилка підключення до пристрою'); ?></h4>
        
<?php endif; ?>
