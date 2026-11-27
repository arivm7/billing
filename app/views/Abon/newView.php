<?php
/**
 *  Project : my.ri.net.ua
 *  File    : newView.php
 *  Path    : app/views/Abon/newView.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 25 Aug 2026 00:33:00
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of newView.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */


use billing\core\App;
use billing\core\Pagination;
use config\Icons;
use config\tables\Module;
use config\tables\TP;
use config\tables\Abon;
use config\tables\User;
use config\tables\Price;
use config\tables\PA;

/**
 * Данные переданные из контроллера
 * 
 * @var int $tp_id           Выбранная техплощадка на которой регистрируется новый абонет или услуга
 * 
 * Данные для выбора абонента и выбора ТП
 * 
 * @var int $user_id         ID пользователя
 * @var int $abon_id         ID абонента, которому подключается услуга
 * @var int $cmd_check_abon  Команда проверки введённых данных ID пользователя и ID абонента
 * @var array $checked_abon  Массив результатов проверки $user_id и $abon_id, 
 *                              возвращает массив [
 *                                  user -- запись пользователя
 *                                  abon[список записей абонентов]
 *                                  error -- строка, лог ошибки
 *                              ]
 * @var array $tp_list       Списот технических площадок для которіх возможно подключение
 * 
 * Данные для подключения услуги (вычисляются в контроллере, если из формы приходит выбранное значение tp_id)
 * 
 * @var array $user     Запись данных пользователя
 * @var array $abon     Запись данных абонента
 * @var array $tp       Техническая площадка на которой подключается услуга
 * @var array $prices   Список услуг для подключения
 * @var array $pa       Запись price_apply для подключаемой услуги
 * @var array $leases   Список выданных динамических dhcp записей из техплощадки
 */


/**
 * Формирование строки вода
 * @param string $id
 * @param string $label
 * @param string $name
 * @param string $value
 * @param int $value_width
 * @param bool|int|null $readonly
 * @return string
 */
function make_row(string $id, string $label, string $name, string $value, int $value_width = 0, bool|int|null $readonly = null): string {
    $isReadonly = ($readonly === null ? !empty($value) : (bool)$readonly);
    return "\n
    <div class='row mb-3'>
        <div class='col-2 min-w-200'>
            <label for='$id' class='form-label ".($isReadonly ? 'text-secondary' : '')."'>$label</label>
        </div>
        <div class='col".($value_width ? "-$value_width" : '')."'>
            <input type='text' class='form-control ".($isReadonly ? 'text-secondary' : '')."' id='$id' 
                   name='$name' 
                   value='$value'
                   ".($isReadonly ? 'readonly' : '').">
        </div>
    </div>";
}

?>

<?php if (!$tp_id): ?>
    <form method="POST" action="">
        
        <!-- 
        -- --------------------------------------------------
        -- Первый шаг: 
        -- выбор пользователя/абонента и технической площадки 
        -- --------------------------------------------------
        -->
        
        <h3 class="fs-4"><?= __('Select a technical platform to connect a subscriber | Выберите техническую площадку для подключения абонента | Виберіть технічний майданчик для підключення абонента') ?></h3>
        <ul>
            <li><?= __('To create a new user, a new subscriber and add a price list to them, leave the fields empty | Для создания нового пользователя, нового абонента и добавления к ним прайса -- оставьте поля пустыми | Для створення нового користувача, нового абонента та додавання до них прайсу -- залиште поля порожніми').'.' ?></li>
            <li><?= __('To create a new subscriber for an existing user, enter only the user number | Для создания нового абонента у имеющегося пользователя -- введите только номер пользователя | Для створення нового абонента у наявного користувача -- введіть лише номер користувача').'.' ?></li>
            <li><?= __('To add a price tag to an existing subscriber, enter the subscriber number | Для добавления прайсак имеющемуся абоненту -- укажите номер абонента | Для додавання прайсак існуючому абоненту -- вкажіть номер абонента').'.' ?></li>
            <li><?= __('To check the entered data, click the [Check] button | Для проверки введённых данных нажмите кнопку [Проверить] | Щоб перевірити введені дані, натисніть кнопку [Перевірити]').'.' ?></li>
            <li><?= __('To clear the fields, click the [Clear] link | Для очистки полей нажмите ссылку [Очистить] | Щоб очистити поля, натисніть [Очистити]').'.' ?></li>
        </ul>

        <!-- 
        -- --------------------------------------
        -- Указание абонента для подкчюеня услуги
        -- --------------------------------------
        -->

        <table><tr><td>

            <div class="card">
                <div class="card-header">
                    <h3 class="fs-4"><?= __('Select a subscriber to connect to the service | Выберите абонента для подключения услуги | Виберіть абонента для підключення послуги') ?></h3>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-2 min-w-200">
                            <label for="user_id" class="form-label"><?= __('User ID | ID пользователя | ID користувача') ?></label>
                        </div>
                        <div class="col w-auto">
                            <input type="number" class="form-control w-auto" id="user_id" name="user_id" 
                                   value="<?= h($user_id) ?>" 
                                   style="min-width: 120px;"
                                   <?= ($checked_abon && isset($checked_abon['user'])) ? 'readonly' : '' ?>>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-2 min-w-200">
                            <label for="abon_id" class="form-label"><?= __('Subscriber ID | ID абонента | ID абонента') ?></label>
                        </div>
                        <div class="col w-auto">
                            <?php if ($checked_abon && isset($checked_abon[Abon::TABLE])): ?>
                                <select class="form-select w-auto" id="abon_id" name="abon_id" 
                                        style="min-width: 200px;">
                                    <option value="0"><?= __('Create a new subscriber account | Создать новую учётную запись абонента | Створити новий обліковий запис абонента') ?></option>
                                    <?php foreach ($checked_abon[Abon::TABLE] as $abon): ?>
                                        <option 
                                            value="<?= h($abon[Abon::F_ID]) ?>" 
                                            <?= ($abon[Abon::F_ID] == $abon_id) ? 'selected' : '' ?> >
                                                <?= h($abon[Abon::F_ADDRESS]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="number" class="form-control w-auto" id="abon_id" name="abon_id" 
                                       value="<?= h($abon_id) ?>"
                                       style="min-width: 120px;">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="card-footer">
                    <div class="my-3 text-center">
                        <button type="submit" class="btn btn-outline-primary" name="cmd_check_abon" value="1"><?= __('Check | Проверить | Перевірити') ?></button>
                        <a href="<?= Abon::URI_NEW ?>" class="btn btn-outline-secondary ms-2"><?= __('Clear | Очистить | Очистити') ?></a>
                    </div>
                    <div class="my-3">

                        <!-- 
                        -- -----------------------------------------
                        -- Информационный блок о выбранном абоненте
                        -- -----------------------------------------
                        -->
                        <div class="mb-0">
                            <?php if (!validate_id_model(User::TABLE, $user_id, User::F_ID)): ?>
                                <span class="text-danger">
                                    <img src="<?= Icons::SRC_ERROR ?>" width="<?= Icons::ICON_SIZE ?>" height="<?= Icons::ICON_SIZE ?>" alt="[ERROR]">&nbsp;
                                    <?= __('Create a new user | Создать нового пользователя | Створити нового користувача') ?>
                                </span>
                            <?php else: ?>
                                <span class="text-success">
                                    <img src="<?= Icons::SRC_OK ?>" width="<?= Icons::ICON_SIZE ?>" height="<?= Icons::ICON_SIZE ?>" alt="[OK]">&nbsp;
                                    <?= h($checked_abon[User::TABLE][User::F_NAME_FULL] ?? '-?-') ?>
                                </span>
                            <?php endif; ?>
                            <br>
                            <?php if (!validate_id_model(Abon::TABLE, $abon_id, Abon::F_ID)): ?>
                                <span class="text-danger">
                                    <img src="<?= Icons::SRC_ERROR ?>" width="<?= Icons::ICON_SIZE ?>" height="<?= Icons::ICON_SIZE ?>" alt="[ERROR]">&nbsp;
                                    <?= __('Create a new subscriber account | Создать новую учётную запись абонента | Створити новий обліковий запис абонента') ?>
                                </span>
                            <?php else: ?>
                                <span class="text-success">
                                    <img src="<?= Icons::SRC_OK ?>" width="<?= Icons::ICON_SIZE ?>" height="<?= Icons::ICON_SIZE ?>" alt="[OK]">&nbsp;
                                    <?php 
                                        $address = '';
                                        if ($checked_abon && isset($checked_abon[Abon::TABLE])) {
                                            foreach ($checked_abon[Abon::TABLE] as $a) {
                                                if ($a[Abon::F_ID] == $abon_id) {
                                                    $address = $a[Abon::F_ADDRESS];
                                                    break;
                                                }
                                            }
                                        }
                                        echo h($address);
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>            

            </div>



            <!-- 
            -- ------------------
            -- Список техплощадок 
            -- ------------------
            -->
            
            <div class="card mt-4">
                <div class="card-header">
                    <h3 class="fs-4"><?= __('Technical sites | Технические площадки | Технічні майданчики') ?></h3>
                </div>
                <div class="card-body">

                    <table>
                    <?php foreach ($tp_list as $tpItem): ?>
                        <tr>
                            <td>
                                <button type="submit" class="btn btn-outline-info mt-3 text-start w-100" name="tp_id" value="<?= h($tpItem[TP::F_ID]) ?>">
                                    <?= h($tpItem[TP::F_TITLE]) ?>
                                    <br>
                                    <span class="text-secondary fs-7"><?= (empty($tpItem[TP::F_ADDRESS]) ? '-' : $tpItem[TP::F_ADDRESS]) ?></span>
                                </button>
                                <br>
                            </td>
                            <td class="align-top align-start">
                                <a href="<?= TP::URI_EDIT;?>/<?= (int)$tpItem[TP::F_ID] ?>" class="btn btn-sm btn-outline-warning mt-3 mx-2" target="_blank"
                                   title="<?= __('Edit technical site parameters | Редактировать параметры техплощадки | Редагувати параметри техмайданчика') ?>">
                                    <img src="<?= Icons::SRC_EDIT_REC;?>" height="22rem" width="16rem">
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </table>

                </div>
            </div>

        </td></tr></table>
    </form>

<?php else: ?>

    <!-- 
    -- ---------------------------------------------------
    -- Второй шаг: 
    -- создание пользователя/абонента и подключение услуги 
    -- ---------------------------------------------------
    -->

    <form method="POST" action="">
    <table class="min-w-800"><tr><td>
        <!-- Скрытые поля с идентификаторами -->
        <input type="hidden" name="user_id" value="<?= h($user[User::F_ID] ?? 0) ?>">
        <input type="hidden" name="abon_id" value="<?= h($abon[Abon::F_ID] ?? 0) ?>">
        <input type="hidden" name="tp_id" value="<?= h($tp[TP::F_ID]) ?>">

        <!-- 
        -- 
        -- Блок пользователя 
        -- 
        -->

        <div class="card">
            <div class="card-header">
                <h3 class="text-center fs-4"><?= __('User | Пользователь | Користувач') ?></h3>
            </div>
            <div class="card-body">
                <?php 
                $userFields = [
                    User::F_ID          => [__('User ID | id пользователя | ID користувача'), 3],
                    User::F_NAME_FULL   => [__('Full name | Полное имя | Повне ім\'я'), 0],
                    User::F_NAME_SHORT  => [__('Short name | Краткое имя | Коротке ім\'я'), 0],
                    User::F_PHONE_MAIN  => [__('Telephone | Телефон | Телефон'), 6],
                    User::F_EMAIL_MAIN  => ['Email', 6],
                ];
                $readonly = validate_id_model(User::TABLE, $user[User::F_ID], User::F_ID);

                foreach ($userFields as $field => $data) {
                    echo make_row(
                            id: User::TABLE . '_' . $field, 
                            label: $data[0], 
                            name: User::TABLE.'['.$field.']', 
                            value: $user[$field] ?? '', 
                            value_width: $data[1],
                            readonly: $readonly);
                }
                ?>                
            </div>
        </div>

        
        <!-- 
        -- -------------
        -- Блок абонента 
        -- -------------
        -->
        
        <div class="card mt-4">
            <div class="card-header">
                <h3 class="text-center fs-4"><?= __('Subscriber | Абонент | Абонент') ?></h3>
            </div>
            <div class="card-body">
                <?php 
                $fields = [
                    Abon::F_ID          => [__('Contract number | Номер Договора | Номер Договору'), 3],
                    Abon::F_ADDRESS     => [__('Connection address | Адрес подключения | Адреса підключення'), 0],
                    Abon::F_COORD_GMAP  => [__('Geo coordinates | Координаты гео | Координати гео'), 0],
                    Abon::F_COMMENTS    => [__('Service Comments | Служебный Комментарии | Службовий Коментар'), 0],
                ];
                $readonly = validate_id_model(Abon::TABLE, $abon[Abon::F_ID], Abon::F_ID);

                foreach ($fields as $field => $data) {
                    echo make_row(
                            id: Abon::TABLE . '_' . $field, 
                            label: $data[0], 
                            name: Abon::TABLE.'['.$field.']', 
                            value: $abon[$field] ?? '', 
                            value_width: $data[1],
                            readonly: $readonly);
                }
                ?>
            </div>
        </div>
        
        

        <!-- 
        -- -------------------
        -- Подключаемая услуга 
        -- -------------------
        -->
        
        <div class="card mt-4">
            <div class="card-header">
                <h3 class="text-center fs-4"><?= __('Service | Услуга | Послуга') . ' ' . __('on TP | на ТП | на ТП') ?> <span class="text-info"><?= $tp[TP::F_TITLE] ?></span></h3>
            </div>
            <div class="card-body">
                <?php 
                $fields = [
                    PA::F_NET_NAME  => [__('Network name | Сетевое имя | Мережеве ім\'я'), 0],
                ];

                foreach ($fields as $field => $data) {
                    echo make_row(
                            id: PA::TABLE . '_' . $field, 
                            label: $data[0], 
                            name: PA::TABLE.'['.$field.']', 
                            value: '', 
                            value_width: $data[1]);
                }
                ?>

                <div class='row mb-3'>
                    <div class='col-2 min-w-200'>
                        <label for="pa_price_id" class="form-label"><?= __('Price. Connectable service | Прайс. Подключаемая усуга | Прайс. Усуга, що підключається') ?></label>
                    </div>
                    <div class='col'>
                    <select class="form-select" id="pa_price_id" name="<?= PA::TABLE ?>[<?= PA::F_PRICE_ID ?>]">
                        <?php foreach ($prices as $price): ?>
                            <option value="<?= h($price[Price::F_ID]) ?>" 
                                <?= ($price[Price::F_ID] == ($tp[TP::F_DEFAULT_PRICE_ID] ?? 0)) ? 'selected' : '' ?>>
                                <?= h($price[Price::F_TITLE]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    </div>
                </div>

                <div class="mb-3 form-check">
                    <?php if ($tp[TP::F_IS_MANAGED]): ?>
                        <!-- Управляемая ТП — чекбокс доступен -->
                        <input type="checkbox" class="form-check-input" 
                               id="pa_net_ip_service" 
                               name="<?= PA::TABLE ?>[<?= PA::F_NET_IP_SERVICE ?>]" 
                               value="1" 
                               <?= ($pa[PA::F_NET_IP_SERVICE] ? "checked" : "") ?>>
                        <label class="form-check-label" for="pa_net_ip_service">
                            <?= __('IP service. Hardware setup required | IP услуга. Требуется настройка оборудования | IP послуга. Потрібне налаштування обладнання') ?>
                        </label>
                    <?php else: ?>
                        <!-- Неуправляемая ТП — чекбокс заблокирован, значение всегда 0 -->
                        <input type="hidden" 
                               name="<?= PA::TABLE ?>[<?= PA::F_NET_IP_SERVICE ?>]" 
                               value="0">
                        <input type="checkbox" class="form-check-input" 
                               id="pa_net_ip_service" 
                               disabled
                               >
                        <label class="form-check-label text-secondary" for="pa_net_ip_service">
                            <?= __('IP service. Hardware setup required | IP услуга. Требуется настройка оборудования | IP послуга. Потрібне налаштування обладнання') ?>
                        </label>
                    <?php endif; ?>

                    <div class="text-info small mt-1">
                        <?= ($tp[TP::F_IS_MANAGED] 
                            ? __('The technical platform is managed, you can connect an IP service | Техплощадка управляемая, можно подключить IP услугу | Техмайданчик керований, можна підключити IP послугу')
                            : __('The technical site is not managed. Connection to IP service is not possible | Техплощадка не управляемая. Подключение IP услуги не возможно | Техмайданчик не керований. Підключення IP послуги не можливе')
                        ) ?>.
                    </div>
                </div>


                <!-- ------------------------------------------- -->
                <!-- Блок IP (показывается если чекбокс отмечен) -->
                <!-- ------------------------------------------- -->

                <div id="ip_block" style="display: block;">
                    <?php 
                    $fields = [
                        PA::F_NET_IP  => [__('IP address already configured on the technical site | IP адрес Уже настроенный на техплощадке | IP адреса Вже налаштована на техмайданчику'), 6],
                    ];

                    foreach ($fields as $field => $data) {
                        echo make_row(
                                id: PA::TABLE . '_' . $field, 
                                label: $data[0], 
                                name: PA::TABLE.'['.$field.']', 
                                value: '', 
                                value_width: $data[1]);
                    }
                    ?>

                    <h3 class="text-center fs-4"><hr><?= __('Select the device to connect (entry from DHCP leases) | Выберите устройство для подключения (запись из DHCP leases) | Виберіть пристрій для підключення (запис із DHCP leases)') ?><hr></h3>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>address</th>
                                <th>mac-address</th>
                                <th>last-seen</th>
                                <th>active-address</th>
                                <th>host-name</th>
                                <th>comment</th>
                                <th class="text-center"><?= __('Choice | Выбор | Вибір') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6">&nbsp;</td>
                                <td class="text-center"><input type="radio" name="dhcp_this_id" value="" checked></td>
                            </tr>
                            <?php foreach ($leases as $lease): ?>
                                <tr>
                                    <td><?= h($lease['address']) ?></td>
                                    <td><?= h($lease['mac-address']) ?></td>
                                    <td><?= h($lease['last-seen']) ?></td>
                                    <td><?= h($lease['active-address']) ?></td>
                                    <td><?= h($lease['host-name']) ?></td>
                                    <td><?= h($lease['comment']) ?></td>
                                    <td class="text-center"><input type="radio" name="dhcp_this_id" value="<?= h($lease['.id']) ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                
            </div>
        </div>
        


        <div class="text-center mt-4">
            <button type="submit" class="btn btn-success" name="cmd_create" value="1">
                <?= __('Make everything beautiful best and connect | Сделать всё супер красиво и подключить | Зробити все дуже гарно та підключити') ?>
            </button>
        </div>
        
    </td></tr></table>
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const checkbox = document.getElementById('pa_net_ip_service');
            const ipBlock = document.getElementById('ip_block');

            // Функция обновления видимости блока
            function toggleIpBlock() {
                // Для disabled чекбокса проверяем его состояние
                const isChecked = checkbox.checked;
                const isDisabled = checkbox.disabled;

                // Если чекбокс disabled, показываем блок только если он отмечен
                if (isDisabled) {
                    ipBlock.style.display = isChecked ? 'block' : 'none';
                } else {
                    ipBlock.style.display = isChecked ? 'block' : 'none';
                }
            }

            // Событие change (для активного чекбокса)
            checkbox.addEventListener('change', toggleIpBlock);

            // Начальное состояние
            toggleIpBlock();
        });
    </script>

<?php endif; ?>