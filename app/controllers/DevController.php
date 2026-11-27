<?php
/**
 *  Project : my.ri.net.ua
 *  File    : DevController.php
 *  Path    : app/controllers/DevController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 23 Aug 2026
 *  License : GPL v3
 *
 *  @copyright (c) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 *  @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

declare(strict_types=1);

namespace app\controllers;

use app\controllers\PaController;
use app\models\AbonModel;
use app\models\TpModel;
use billing\core\App;
use billing\core\base\View;
use billing\core\MsgQueue;
use billing\core\MsgType;
use billing\core\MikrotikDevice;
use billing\core\base\Controller;
use config\Icons;
use config\tables\Module;
use config\tables\TP;
use config\tables\PA;
use config\tables\User;
use config\tables\Abon;
use config\tables\Price;
use config\Mik;
use config\Dev;
use PAStatus;
use MikAbonStatus;
use BillAbonStatus;

/**
 * Контроллер для управления устройствами MikroTik
 */
class DevController extends AppBaseController
{



    /**
     * Преобразует DHCP lease в статическую запись на устройстве MikroTik
     *
     * @param int $tp_id ID технической площадки
     * @param string $id Внутренний ID DHCP lease (.id)
     * @return bool true — успешно, false — ошибка
     */
    public static function make_dhcp_lease_static(int $tp_id, string $id): bool
    {
        $log = '';
        $result = false;

        try {
            $dev = new MikrotikDevice(tp_id: $tp_id);
            $result = $dev->set_dhcp_lease_static(id: $id, clear_cache: true);

            if (!$result) {
                $messages = MikrotikDevice::get_messages();
                $log .= 'ERROR: ' . implode("\n", $messages);
                MsgQueue::msg(MsgType::ERROR, $messages);
                MsgQueue::msg(MsgType::ERROR, __('Failed to make DHCP lease static | Не удалось сделать DHCP-запись статической | Не вдалося зробити DHCP-запис статичним'));
            } else {
                MsgQueue::msg(MsgType::SUCCESS_AUTO, __('DHCP lease is now static | DHCP-запись теперь статична | DHCP-запис тепер статичний'));
                $log .= 'SUCCESS: DHCP lease set static';
            }

        } catch (\Exception $exc) {
            MsgQueue::msg(MsgType::ERROR, $exc->getMessage());
            MsgQueue::msg(MsgType::ERROR, __('Error connecting to MikroTik device | Ошибка подключения к устройству MikroTik | Помилка підключення до пристрою MikroTik'));
            $log .= 'EXCEPTION: ' . $exc->getMessage() . "\n" . $exc->getTraceAsString();
        }

        $log .= "\n" . 'TP_ID: ' . $tp_id . ' | DHCP_LEASE_ID: ' . $id;

        Controller::log(
            msg: $log,
            log_ip: true,
            log_filename: App::get_config('log_mik')
        );

        return $result;
    }    
    
    

    /**
     * Преобразование DHCP lease в статическую запись
     *
     * @return void
     */
    public function dhcpmkstaticAction(): void
    {
        App::ensureAutch();
        App::ensureRight(
            can_edit(Module::MOD_TP),
            __('You do not have permission to manage technical platforms | У вас нет прав для управления техплощадками | У вас немає прав для керування техмайданчиками')
        );

        $data = json_decode($_POST[Dev::POST_PREFIX] ?? '{}', true);

        $tp_id = (int)($data[Mik::F_TP_ID] ?? 0);
        $id = trim($data[Mik::F_DHCP_LEASE_ID] ?? '');

        if (empty($tp_id)) {
            MsgQueue::msg(MsgType::ERROR, __('Invalid technical platform ID | Неверный ID техплощадки | Недійсний ID техмайданчика'));
            redirect();
            return;
        }

        if (empty($id)) {
            MsgQueue::msg(MsgType::ERROR, __('DHCP lease ID not specified | Не указан ID DHCP-записи | Не вказано ID DHCP-запису'));
            redirect();
            return;
        }

        self::make_dhcp_lease_static($tp_id, $id);

        redirect();
    }



    /**
     * Удаляет запись из address-list на устройстве MikroTik
     *
     * @param int $tp_id ID технической площадки
     * @param string $list Имя адрес-листа
     * @param string $id Внутренний ID записи в RouterOS (.id)
     * @return bool true — успешно удалено, false — ошибка
     */
    public static function delete_address_list_item(int $tp_id, string $list, string $id): bool
    {
        $log = '';
        $result = false;

        try {
            $dev = new MikrotikDevice(tp_id: $tp_id);
            $result = $dev->remove_address_list_item(list: $list, id: $id, clear_cache: true);
            
            if (!$result) {
                $messages = MikrotikDevice::get_messages();
                $log .= 'ERROR: ' . implode("\n", $messages);
                MsgQueue::msg(MsgType::ERROR, $messages);
                MsgQueue::msg(MsgType::ERROR, __('Failed to delete address from MikroTik device | Не удалось удалить адрес на устройстве MikroTik | Не вдалося видалити адресу на пристрої MikroTik'));
            } else {
                MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Address successfully deleted from device | Адрес успешно удалён с устройства | Адресу успішно видалено з пристрою'));
                $log .= 'SUCCESS: Address deleted';
            }

        } catch (\Exception $exc) {
            MsgQueue::msg(MsgType::ERROR, $exc->getMessage());
            MsgQueue::msg(MsgType::ERROR, __('Error connecting to MikroTik device | Ошибка подключения к устройству MikroTik | Помилка підключення до пристрою MikroTik'));
            $log .= 'EXCEPTION: ' . $exc->getMessage() . "\n" . $exc->getTraceAsString();
        }

        $log .= "\n" . 'TP_ID: ' . $tp_id . ' | LIST: ' . $list . ' | ID: ' . $id;

        Controller::log(
            msg: $log,
            log_ip: true,
            log_filename: App::get_config('log_mik')
        );

        return $result;
    }    
    
    

    /**
     * Удаление записи из address-list на устройстве MikroTik
     * 
     * @return void
     */
    public function ipdelAction(): void
    {
        App::ensureAutch();
        App::ensureRight(
            can_edit(Module::MOD_TP),
            __('You do not have permission to manage technical platforms | У вас нет прав для управления техплощадками | У вас немає прав для керування техмайданчиками')
        );
        
        $data = json_decode($_POST[Dev::POST_PREFIX] ?? '{}', true);

        $tp_id = (int)($data[Mik::F_TP_ID] ?? 0);
        $list = trim($data[Mik::F_SEARCH_REC][Mik::F_LIST_LIST] ?? '');
        $id = trim($data[Mik::F_SEARCH_REC][Mik::F_LIST_ID] ?? '');

        // Валидация
        if (empty($tp_id)) {
            MsgQueue::msg(MsgType::ERROR, __('Invalid technical platform ID | Неверный ID техплощадки | Недійсний ID техмайданчика'));
            redirect();
            return;
        }

        if (empty($list)) {
            MsgQueue::msg(MsgType::ERROR, __('Address list name not specified | Не указано имя адресного списка | Не вказано ім\'я адресного списку'));
            redirect();
            return;
        }

        if (empty($id)) {
            MsgQueue::msg(MsgType::ERROR, __('Record ID not specified | Не указан ID записи | Не вказано ID запису'));
            redirect();
            return;
        }
        
        self::delete_address_list_item($tp_id, $list, $id);
        
        redirect();
    }    
    
    
    
    public static function update(int $tp_id, array $search, array $update): bool {
        
        $dev = new MikrotikDevice(tp_id: $tp_id);
        $result = $dev->set_address_list_item(search: $search, update: $update);
        $log = '';

//        debug($result, '$result', die: 1);
        if (!$result) {
            $s = '<pre>' . print_r(MikrotikDevice::get_messages(), true) . '</pre>';
            MsgQueue::msg(MsgType::ERROR, $s);
            $log .= 'ERROR: ' . $s;
            $s = "Не удалось установить услугу на микротике.";
            MsgQueue::msg(MsgType::ERROR, $s);
            $log .= 'ERROR: ' . $s;
        } else {
            $s = "Данные на устройстве изменены";
            MsgQueue::msg(MsgType::SUCCESS_AUTO, $s);
            $log .= 'SUCCESS: ' . $s;
        }

        $log .= "\n"
                . 'SEARCH: ' . print_r($search)
                . 'UPDATE: ' . print_r($update);

        Controller::log(
                msg: $log,
                log_ip: true,
                log_filename: App::get_config('log_mik')
            );

        return (bool)$result;
    }
    
    
    
    function updateAction() {
        App::ensureAutch();
        App::ensureRight(can_edit(Module::MOD_TP));
        
//        $tp_id  = get_request_param('tp_id', default: 0);
//        $search = get_request_param('search', default: []);
//        $update = get_request_param('update', default: []);
        
//        debug($_POST, '$_POST', die:0);
        $data = json_decode($_POST[Dev::POST_PREFIX] ?? '{}', true);
//        debug($data, '$data', die:0);
        $tp_id  = $data[Mik::F_TP_ID];
        $search = $data[Mik::F_SEARCH_REC];
        $update = $data[Mik::F_UPDATE_REC];
        try {
            self::update($tp_id, $search, $update);
        } catch (\Exception $exc) {
            MsgQueue::msg(MsgType::ERROR, $exc->getMessage());
//          MsgQueue::msg(MsgType::ERROR, $exc->getTraceAsString());
        }
        redirect();
        
    }
    
    
    
    public function combineAction(): void
    {
        App::ensureAutch();
        App::ensureRight(
            can_use(Module::MOD_TP),
            __('You do not have permission to manage technical platforms | У вас нет прав для управления техплощадками | У вас немає прав для керування техмайданчиками')
        );

        $tp_id = (int)($this->route[F_ALIAS] ?? 0);

        $model = new AbonModel();
        
        if (empty($tp_id) || !$model->validate_id_tp($tp_id)) {
            MsgQueue::msg(MsgType::ERROR, __('Technical platform not specified or invalid | Техплощадка не указана или не верна | Техмайданчик не вказано або не вірний'));
            redirect(TP::URI_INDEX);
        }


        // ============================================================
        // 1. Получение данных ТП
        // ============================================================
        $tp = $model->get_tp($tp_id);

        if (empty($tp)) {
            MsgQueue::msg(MsgType::ERROR, __('Technical platform not found | Техплощадка не найдена | Техмайданчик не знайдено'));
            redirect(TP::URI_INDEX);
        }

        // ============================================================
        // 2. Подключение к MikroTik (если ТП управляемая)
        // ============================================================
        $device = null;
        $deviceState = [];
        $deviceDescription = [];
        $deviceHostname = '';
        $data_tables = [];
        $raw_tables = [];

        if ($tp[TP::F_IS_MANAGED]) {
            try {
                $device = new MikrotikDevice(tp: $tp);
                $deviceState = $device->get_state();
                $deviceDescription = $device->get_description();
                $deviceHostname = $device->get_hostname();
                
                // "Сырые" таблицы для аккордеона
                
                $raw_tables['stats'] = $device->get_interfaces_stats();
                $raw_tables['top'] = $device->get_interfaces_top();
                $raw_tables[Mik::L_ABON] = $device->get_address_list_table(Mik::L_ABON);
                $raw_tables[Mik::L_NO_ABON_WAN] = $device->get_address_list_table(Mik::L_NO_ABON_WAN);
                $raw_tables[Mik::L_NO_ABON_LAN] = $device->get_address_list_table(Mik::L_NO_ABON_LAN);
                $raw_tables[PA::TABLE] = $model->get_pa_by_tp($tp[TP::F_ID], PAStatus::ACTIVE_TODAY);
                $raw_tables[Mik::T_LEASES] = $device->get_dhcp_leases_active();
                $raw_tables[Mik::T_ARP] = $device->get_arp_items();
                $raw_tables[Mik::T_POOL] = $device->get_dhcp_pool();

                // строим таблицу PA
                $data_tables[PA::TABLE] = $this->build_pa_table_data($tp, $raw_tables, $device);
                $data_tables[Mik::L_ABON] = $this->build_mik_abon_table_data($tp, $raw_tables, $device);
                $data_tables[Mik::L_NO_ABON_LAN] = $this->build_mik_list_data($tp, $raw_tables, $device, Mik::L_NO_ABON_LAN);
                $data_tables[Mik::L_NO_ABON_WAN] = $this->build_mik_list_data($tp, $raw_tables, $device, Mik::L_NO_ABON_WAN);
                

            } catch (\Exception $e) {
                MsgQueue::msg(MsgType::ERROR, __('Failed to connect to MikroTik device | Не удалось подключиться к MikroTik | Не вдалося підключитися до MikroTik'));
                MsgQueue::msg(MsgType::ERROR, $e->getMessage());
                $device = null;
            }
        }

        // ============================================================
        // 3. Рендеринг
        // ============================================================
        View::setMeta(
            title: __('MikroTik Device Management | Управление устройством MikroTik | Керування пристроєм MikroTik') . " [{$tp[TP::F_TITLE]}]",
            descr: __('Management of MikroTik device and subscriber services | Управление устройством MikroTik и услугами абонентов | Керування пристроєм MikroTik та послугами абонентів')
        );

        $this->setVariables([
            'title' => __('MikroTik Device Management | Управление устройством MikroTik | Керування пристроєм MikroTik'),
            'tp' => $tp,
            'device_connected' => (bool)$device,
            'device_hostname' => $deviceHostname,
            'device_state' => $deviceState,
            'device_description' => $deviceDescription,
            'data_tables' => $data_tables,
            'raw_tables' => $raw_tables,
        ]);
    }

    

    /**
     * Формирует таблицу данных ABON для вида
     * 
     * @param array $tp Запись техплощадки
     * @param MikrotikDevice $dev Объект подключения к MikroTik
     * @return array Массив данных для таблицы
     */
    private function build_mik_abon_table_data(array $tp, array &$raw_tables, MikrotikDevice $dev): array
    {
        $tableData = [];

        // Получаем список ABON с устройства
        $abonList = $raw_tables[Mik::L_ABON];

        foreach ($abonList as $address_rec) {
            $ip = $address_rec[Mik::F_LIST_IP] ?? '';

            // Формируем строку с IP и ARP-статусом
            $ipHtml = 
                    '<span class="font-monospace'.($address_rec[Mik::F_LIST_ENA] ? '' : ' text-secondary').'" title="'. print_r($address_rec, true).'">' 
                        /**
                         * IP адрес
                         * MIK AddressList[ADDRESS]
                         */
                        . h($ip) . '<br>'
                        /**
                         * Коментарий 
                         * MIK AddressList[COMMENT]
                         */
                        . $address_rec[Mik::F_LIST_COMMENT]
                    . '</span><br>'
                    
                    /**
                     * ARP статус для IP
                     */
                    . MikrotikDevice::render_arp_status($dev->check_arp_status($ip));

            // Формируем информационное поле
            $check_mik_abon_info = $this->check_mik_abon_info_html($address_rec, $raw_tables, $dev);
            $infoHtml = $this->render_mik_abon_info_html($check_mik_abon_info);
            
            // Действия
            $actHtml = 
                    
                '<span class="font-monospace text-secondary fs-7">'
                . ($check_mik_abon_info['check_ip'] === null ? "0" : ($check_mik_abon_info['check_ip'] ? "+" : "-")) 
                . ($check_mik_abon_info['check_ip_1'] === null ? "0" : ($check_mik_abon_info['check_ip_1'] ? "+" : "-")) 
                . ($check_mik_abon_info['check_aid'] === null ? "0" : ($check_mik_abon_info['check_aid'] ? "+" : "-")) 
                . ($check_mik_abon_info['check_on_pa'] === null ? "0" : ($check_mik_abon_info['check_on_pa'] ? "+" : "-")) 
                . ($check_mik_abon_info['check_on_leases'] === null ? "0" : ($check_mik_abon_info['check_on_leases'] ? "+" : "-")) . "&nbsp;" 
                . '</span>' .

                (
                    (   // 1 ||
                        $check_mik_abon_info['check_ip'] === false ||
                        $check_mik_abon_info['check_ip_1'] === false ||
                        $check_mik_abon_info['check_aid'] === false ||
                        $check_mik_abon_info['check_on_pa'] === false ||
                        $check_mik_abon_info['check_on_leases'] === false
                    )
                    ?   ($address_rec[Mik::F_LIST_ENA] 
                            ?   render_form(
                                    uri: Dev::URI_UPDATE,
                                    data_prefix:  Dev::POST_PREFIX,
                                    data: [
                                        Mik::F_TP_ID => $tp[TP::F_ID],
                                        Mik::F_SEARCH_REC => [
                                            Mik::F_LIST_ID => $address_rec[Mik::F_LIST_ID],
                                            Mik::F_LIST_LIST => $address_rec[Mik::F_LIST_LIST],
                                        ],
                                        Mik::F_UPDATE_REC => [
                                            Mik::F_LIST_ENA => 0,
                                        ],
                                    ],
                                    src: Icons::SRC_MIK_CMD_DISABLE,
                                    class: 'btn btn-outline-secondary btn-sm m-0 px-1 py-1',
                                    title: __('Disable address | Отключение адреса | Вимкнути адресу') . "\n" . '[' . $address_rec[Mik::F_LIST_IP] . ']' . "\n" . h($address_rec[Mik::F_LIST_COMMENT]),
                                    confirm_message:  __('Confirm to disable address | Подтвердите отключение адреса | Підтвердьте, щоб вимкнути адресу') . ' [' . $address_rec[Mik::F_LIST_IP] . '] ' . h($address_rec[Mik::F_LIST_COMMENT]),
                                )

                            : render_form(
                                    uri: Dev::URI_UPDATE,
                                    data_prefix:  Dev::POST_PREFIX,
                                    data: [
                                        Mik::F_TP_ID => $tp[TP::F_ID],
                                        Mik::F_SEARCH_REC => [
                                            Mik::F_LIST_ID => $address_rec[Mik::F_LIST_ID],
                                            Mik::F_LIST_LIST => $address_rec[Mik::F_LIST_LIST],
                                        ],
                                        Mik::F_UPDATE_REC => [
                                            Mik::F_LIST_ENA => 1,
                                        ],
                                    ],
                                    src: Icons::SRC_MIK_CMD_ENABLE,
                                    class: 'btn btn-outline-secondary btn-sm m-0 me-1 px-1 py-1',
                                    title: __('Enable address | Включение адреса | Увімкнути адресу') . "\n" . '[' . $address_rec[Mik::F_LIST_IP] . ']' . "\n" . h($address_rec[Mik::F_LIST_COMMENT]),
                                    confirm_message:  __('Confirm to enable address | Подтвердите включение адреса | Підтвердьте, щоб увімкнути адресу') . ' [' . $address_rec[Mik::F_LIST_IP] . '] ' . h($address_rec[Mik::F_LIST_COMMENT]),
                                )
                        )
                    :   ''
                )
                
                . 
                    
                (
                    (   
                        $check_mik_abon_info['check_ip'] === null ||
                        $check_mik_abon_info['check_ip_1'] === false
                    )
                    ?   "&nbsp;" .
                        render_form(
                            uri: Dev::URI_IPDEL,
                            data_prefix:  Dev::POST_PREFIX,
                            data: [
                                Mik::F_TP_ID => $tp[TP::F_ID],
                                Mik::F_SEARCH_REC => [
                                    Mik::F_LIST_ID => $address_rec[Mik::F_LIST_ID],
                                    Mik::F_LIST_LIST => $address_rec[Mik::F_LIST_LIST],
                                ],
                            ],
                            src: Icons::SRC_MIK_CMD_DELETE,
                            class: 'btn btn-outline-secondary btn-sm m-0 px-1 py-1',
                            title: __('Remove record from table | Удалить запись из таблицы | Видалити запис з таблиці') . "\n" . '[' . $address_rec[Mik::F_LIST_IP] . ']' . "\n" . h($address_rec[Mik::F_LIST_COMMENT]),
                            confirm_message:  __('Confirm record deletion | Подтвердите удаление записи | Підтвердити видалення запису') . ' [' . $address_rec[Mik::F_LIST_IP] . '] ' . h($address_rec[Mik::F_LIST_COMMENT]),
                        )

                    :   ''
                )
                
                . 
                    
                (
                    (   
                        $check_mik_abon_info['check_on_leases'] === false
                    )
                    ?   "&nbsp;" .
                        render_form(
                            uri: Dev::URI_DHCP_MKSTATIC,
                            data_prefix: Dev::POST_PREFIX,
                            data: [
                                Mik::F_TP_ID => $tp[TP::F_ID],
//                                Mik::F_DHCP_LEASE_ID => $lease[Mik::F_DHCP_LEASE_ID],
                            ],
                            src: Icons::SRC_DHCP_WARN, // ваша иконка
                            text: '',
                            title: __('Make DHCP lease static | Сделать DHCP-запись статической | Зробити DHCP-запис статичним')
//                                . "\n" . '[' . ($lease[Mik::F_DHCP_LEASE_ADDRESS] ?? '') . ']'
//                                . "\n" . ($lease[Mik::F_DHCP_LEASE_MAC] ?? '')
                                  ,
                            class: 'btn btn-outline-secondary btn-sm m-0 px-1 py-1',
                            confirm_message: __('Confirm to make DHCP lease static | Подтвердите перевод DHCP-записи в статическую | Підтвердьте переведення DHCP-запису в статичний')
//                                . ' [' . ($lease[Mik::F_DHCP_LEASE_ADDRESS] ?? '') . ']',
                        )

                    :   ''
                )
                
                ;
                    
                    

            $row = [
                'ip' => $ipHtml,
                'info' => $infoHtml,
                'act' => $actHtml,
            ];

            $tableData[] = $row;
        }

        return $tableData;
    }

    

    private function build_mik_list_data(array $tp, array &$raw_tables, MikrotikDevice $dev, string $list_name): array
    {
        $tableData = [];

        // Получаем список ABON с устройства
        $abonList = $raw_tables[$list_name];

        foreach ($abonList as $list_rec) {
            $ip = $list_rec[Mik::F_LIST_IP] ?? '';
            
            $abon_rec = [];
            foreach ($raw_tables[Mik::L_ABON] as $rec) {
                if ($rec[Mik::F_LIST_IP] == $list_rec[Mik::F_LIST_IP]) {
                    $abon_rec = $rec;
                    break;
                }
            }

            // Формируем строку с IP и ARP-статусом
            $ipHtml = 
                    '<span class="font-monospace'.($list_rec[Mik::F_LIST_ENA] ? '' : ' text-secondary').'" title="'. print_r($list_rec, true).'">' 
                        /**
                         * IP адрес
                         * MIK AddressList[ADDRESS]
                         */
                        . h($ip) . '<br>'
                        /**
                         * Коментарий для этого адреса из таблицы ABON
                         * MIK AddressList[COMMENT]
                         */
                        . ($abon_rec[Mik::F_LIST_COMMENT] ?? $list_rec[Mik::F_LIST_COMMENT] ?? '-')
                    . '</span><br>'
                    
                    /**
                     * ARP статус для IP
                     */
                    . MikrotikDevice::render_arp_status($dev->check_arp_status($ip));

            // Формируем информационное поле
            if (empty($abon_rec)) {
                $infoHtml = '';
            } else {
                $check_mik_abon_info = $this->check_mik_abon_info_html($abon_rec, $raw_tables, $dev);
                $infoHtml = $this->render_mik_abon_info_html($check_mik_abon_info);
            }
            
            // Действия
            $actHtml = 
                render_form(
                    uri: Dev::URI_IPDEL,
                    data_prefix:  Dev::POST_PREFIX,
                    data: [
                        Mik::F_TP_ID => $tp[TP::F_ID],
                        Mik::F_SEARCH_REC => [
                            Mik::F_LIST_ID => $list_rec[Mik::F_LIST_ID],
                            Mik::F_LIST_LIST => $list_rec[Mik::F_LIST_LIST],
                        ],
                    ],
                    src: Icons::SRC_MIK_CMD_DELETE,
                    class: 'btn btn-outline-secondary btn-sm m-0 px-1 py-1',
                    title: __('Remove record from table | Удалить запись из таблицы | Видалити запис з таблиці') . "\n" . '[' . $list_rec[Mik::F_LIST_IP] . ']' . "\n" . h($list_rec[Mik::F_LIST_COMMENT]),
                    // confirm_message:  __('Confirm record deletion | Подтвердите удаление записи | Підтвердити видалення запису') . ' [' . $list_rec[Mik::F_LIST_IP] . '] ' . h($list_rec[Mik::F_LIST_COMMENT]),
                );
                    
                    

            $row = [
                'ip' => $ipHtml,
                'info' => $infoHtml,
                'act' => $actHtml,
            ];

            $tableData[] = $row;
        }

        return $tableData;
    }

    

    private function check_mik_abon_info_html(array $list_rec, array &$raw_tables, MikrotikDevice $dev): array
    {
        $model = new AbonModel();
        
        /**
         * Проверка адрес или сеть
         */
        $ip = $list_rec[Mik::F_LIST_IP];
        
        if (is_ip_net($ip)) {
            /** 
             * Это СЕТЬ
             */
            $check_ip = !$list_rec[Mik::F_LIST_ENA];
            $render_ip = 
                get_html_check_img(
                    status:  $list_rec[Mik::F_LIST_ENA],
                    alt:  '[NET]',
                    img_true: Icons::SRC_ICON_MIK_ABON_NET_ON,
                    img_false: Icons::SRC_ICON_MIK_ABON_NET_OFF,
                    title_true: __('Network address | Адрес сети | Мережева адреса'). ".\n"
                                . __('Potential Vulnerability | Потенциаьная уязвимость | Потенційна вразливість'). ".\n"
                                . __('Subscriber access does not control this | Абонентский доступ это не контроллирует | Абонентський доступ не контролює це'). ".",
                    title_false: __('Network address | Адрес сети | Мережева адреса'). ".\n"
                                . __('As long as recording is disabled, it\'s safe | Пока запись отключена -- это безопасно | Якщо запис вимкнено, це безпечно'). ".\n"
                                . __('Subscriber access does not control this | Абонентский доступ это не контроллирует | Абонентський доступ не контролює це'). "."
                );

        } else {
            /** 
             * Это IP Адрес
             */
            $check_ip = ($list_rec[Mik::F_LIST_ENA] ?: null);
            $render_ip = 
                get_html_check_img(
                    status:  $list_rec[Mik::F_LIST_ENA],
                    alt:  '[IP]',
                    img_true: Icons::SRC_ICON_IP_GREEN,
                    img_false: Icons::SRC_ICON_IP_GRAY,
                    title_true: __('Device IP address | IP Адрес устройства | Адреса пристрою'). ".\n"
                                . __('Enabled | Включён | Включений'). ".",
                    title_false: __('Device IP address | IP Адрес устройства | Адреса пристрою'). ".\n"
                                . __('Off | Выключен | Виключений'). "."
                );
        }
        
        
        
        /**
         * Проверяет количество адресов в листе
         */
        $count_ip = 0;
        foreach ($raw_tables[Mik::L_ABON] as $id => $rec) {
            if ($list_rec[Mik::F_LIST_IP] == $rec[Mik::F_LIST_IP]) {
                $count_ip++;
            }
        }
        if ($count_ip == 1) {
            $check_ip_1 = true;
            $render_ip_1 = 
                get_html_img(
                    src: Icons::SRC_ICON_IP_1_GREEN,
                    alt:  '[1]',
                    title: __('IP address in the list one | IP адрс в списке один | IP-адреса в списку один')
                );
        } elseif ($count_ip > 1) {
            $check_ip_1 = false;
            $render_ip_1 = 
                get_html_img(
                    src: Icons::SRC_ICON_IP_1_RED,
                    alt:  '[>]',
                    title: __('IP address in the list must be one | IP адрс в списке должен быть один | IP-адреса у списку має бути ода')
                );
        } else {
            $check_ip_1 = null;
            $render_ip_1 = 
                get_html_img(
                    src: Icons::SRC_ICON_IP_1_GRAY,
                    alt:  '[0]',
                    title: __('IP address in the list one | IP адрс в списке один | IP-адреса в списку один')
                );
        }
        
        
        
        /**
         * Провера ID по коментарию
         */
        $aid = parce_aid_from_str($list_rec[Mik::F_LIST_COMMENT]);
        switch ($aid) {
            case MikAbonStatus::ABON_XZ:
                $check_aid = !$list_rec[Mik::F_LIST_ENA];
                $render_aid = 
                    get_html_check_img(
                        status:  $check_aid,
                        alt:  '[NA]',
                        img_true: Icons::SRC_ABON_NA,
                        img_false: Icons::SRC_ABON_NA_RED,
                        title: __(MikAbonStatus::LABEL_i18n[$aid])
                    );
                break;

            case MikAbonStatus::ABON_SW:
                $check_aid = true;
                $render_aid = 
                    get_html_img(
                        src: Icons::SRC_SW,
                        alt:  '[SW]',
                        title: __(MikAbonStatus::LABEL_i18n[$aid])
                    );
                break;
                
            case MikAbonStatus::ABON_0:
                $check_aid = true;
                $render_aid = 
                    get_html_img(
                        src: Icons::SRC_ABON_0,
                        alt:  '[0]',
                        title: __(MikAbonStatus::LABEL_i18n[$aid])
                    );
                break;

            default:
                $abon_state = $model->get_abon_state($aid);
                switch ($abon_state) {
                    
                    case BillAbonStatus::WARN_PAY:          // Есть активные прайсы, должник в статусе "Требуется уведомление"
                    case BillAbonStatus::WARN_OFF:         // Есть активные прайсы, должник в статусе "Нужно отключать"
                    case BillAbonStatus::OK:            // Есть активные прайсы, "+" на ЛС
                            $check_aid = $list_rec[Mik::F_ADDR_ENA];
                        break;

                    case BillAbonStatus::ABON_0:        // Нулевой абон -- служебный ИД
                    case BillAbonStatus::NA:            // Вообще не абон. Не прошел валидность ИД
                    case BillAbonStatus::OFF:           // Не плательщик
                    case BillAbonStatus::LONG_PAUSED:   // долго на паузе, т.е. потенциальный OFF
                    case BillAbonStatus::PAUSED:        // Отключены прайсы, но, плательщик
                            $check_aid = !$list_rec[Mik::F_ADDR_ENA];
                        break;
                    
                    default:
                        case BillAbonStatus::SW:            // Свитч
                            $check_aid = true;
                        break;
                }
                
                $render_aid = (
                        $check_aid 
                        ?     $model->get_abon_state_img($aid)
                        // : '!'.$model->get_abon_state_img($aid)
                        : get_html_img(
                                src: Icons::SRC_ABON_ERROR,
                                alt:  '[!]',
                                title: __(MikAbonStatus::LABEL_i18n[$aid] ?? 'Subscriber must be disconnected | Абонент должен быть отключён | Абонент повинен бути відключений')
                            )
                    );
                break;
        }        
        
        
        
        /**
         * Проверка IP в ПА
         */
        $result_on_pa = self::check_on_pa_list($list_rec, $raw_tables[PA::TABLE]);
        $check_on_pa = $result_on_pa['status'];
        $render_on_pa = self::render_on_pa_list($result_on_pa);


        
        /**
         * Проверка IP в DHCP LEASES
         */
        $result_on_leases = $dev->check_dhcp_status($ip);
        $check_on_leases = $result_on_leases['status'];
        $render_on_leases = MikrotikDevice::render_dhcp_status($result_on_leases);
            

        
        return [
            'check_ip' => $check_ip,
            'render_ip' => $render_ip,
            
            'check_ip_1' => $check_ip_1,
            'render_ip_1' => $render_ip_1,
            
            'check_aid' => $check_aid,
            'render_aid' => $render_aid,

            'check_on_pa' => $check_on_pa,
            'render_on_pa' => $render_on_pa,

            'check_on_leases' => $check_on_leases,
            'render_on_leases' => $render_on_leases,
            
            'url_abon' => $model->url_abon_form((int)$aid)
        ];
    }

    

    /**
     * Формирует HTML с информацией об абоненте
     * 
     * @param int|string $abonId ID абонента или тип записи
     * @param string $type Тип записи
     * @param string $comment Полный комментарий
     * @return string HTML-код
     */
    private function render_mik_abon_info_html(array $result): string
    {
        
        $html = '';
        $html .= $result['render_ip'];
        $html .= "&nbsp;";
        $html .= $result['render_ip_1'];
        $html .= "&nbsp;";
        $html .= $result['render_aid'];
        $html .= "&nbsp;";
        $html .= $result['render_on_pa'];
        $html .= "&nbsp;";
        $html .= $result['render_on_leases'];
        $html .= "&nbsp;";
        
        $html .= '<br>';
        
        $html .= $result['url_abon'];
        
        return $html;
    }    
    
    
    /**
     * Формирует таблицу данных PA для вида
     *
     * @return array Массив данных для таблицы
     */
    private function build_pa_table_data(array $tp, array $raw_tables , MikrotikDevice $dev): array
    {
        $tableData = [];
        $abonModel = new AbonModel();
        $pa_list = $raw_tables[PA::TABLE];
                
        foreach ($pa_list as $pa) {
            $abon = $abonModel->get_abon($pa[PA::F_ABON_ID]);
            $user = $abonModel->get_user($abon[Abon::F_USER_ID]);
            $price = $abonModel->get_price($pa[PA::F_PRICE_ID]);

            $ip = $pa[PA::F_NET_IP] ?? '';
            $mac = $pa[PA::F_NET_MAC] ?? '';
            $isIpService = (bool)($pa[PA::F_NET_IP_SERVICE] ?? false);
            $ipServiceHtml = get_html_CHECK((bool)($pa[PA::F_NET_IP_SERVICE] ?? false), title: __('This is an IP service that requires IP addresses | Это IP услуга, требующая наличия IP-адресов | Це IP-сервіс, для якого потрібні IP-адреси') . '. ' . Mik::L_TRUSTED) . "\n"; // ($isIpService ? '✅' : '❌');

            // Проверки (только если IP-сервис включён)
            if ($isIpService) {
                $abonStatus = $dev->check_abon_status($ip);
                $trustedStatus = $dev->check_trusted_status($ip, (bool)($pa[PA::F_NET_IP_TRUSTED] ?? false));
                $dhcpStatus = $dev->check_dhcp_status($ip);
                $arpStatus = $dev->check_arp_status($ip);
                $macStatus = $dev->check_mac_status($ip, $mac);

                $nat11 = ($pa[PA::F_NET_NAT11] 
                        ? '<span class="font-monospace">' . $pa[PA::F_NET_NAT11] . '</span>' . '<br>' . "\n"  
                          . MikrotikDevice::render_nat11($dev->check_nat11($pa[PA::F_NET_IP], $pa[PA::F_NET_NAT11]))
                        : "-");
                $onAbonIp = ($pa[PA::F_NET_ON_ABON_IP] ?? '-');
                $ipStatus = '<span class="font-monospace">' . $ip . '</span>' . '<br>' . "\n" 
                        . MikrotikDevice::render_arp_status($arpStatus) . "<br>\n" 
                        . MikrotikDevice::render_abon_status($abonStatus) . ' ' 
                        . MikrotikDevice::render_dhcp_status($dhcpStatus);
                $macStatusHtml = '<span class="font-monospace">' . ($pa[PA::F_NET_MAC] ?? '<span class="text-secondary">--:--:--:--:--:--</span>') . '</span>' . '<br>' . "\n" 
                        . MikrotikDevice::render_mac_status($macStatus)
                        . ( $arpStatus['status'] && !$macStatus['status'] 
                                ? '<br>' 
                                    . PaController::render_update_form(
                                        data:   [ PA::F_ID => $pa[PA::F_ID],
                                                  PA::F_NET_MAC => $arpStatus['arp'][Mik::F_ARP_MAC] ],
                                        text:   'ARP=>MAC', 
                                        title:  __('Copy value from ARP table to MAC service parameter record | Скопировать значение из таблицы ARP в запись параметров услуги MAC | Копіювати значення з таблиці ARP до запису сервісних параметрів MAC'))
                                : '' );
                $trustedHtml = get_html_CHECK((bool)($pa[PA::F_NET_IP_TRUSTED] ?? false), title: __('В таблице') . ' ' . Mik::L_TRUSTED) . '<br>' . "\n" 
                        . MikrotikDevice::render_trusted_status($trustedStatus);
            } else {
                $nat11 = null;
                $onAbonIp = null;
                $ipStatus = null;
                $macStatusHtml = null;
                $trustedHtml = null;
            }

            // Информационное поле
            $info = ''
                . '<table>'
                . '<tr><td valign=top>'.url_user_form($user[User::F_ID]).'</td>'.'<td>'."&nbsp;".$user[User::F_NAME_FULL].'</td></tr>'
                . '<tr><td valign=top>'.url_abon_form($abon[Abon::F_ID]).'</td>'.'<td>'."&nbsp;".$abon[Abon::F_ADDRESS].'</td></tr>'
                . '<tr><td valign=top>'.__('Price | Прайс | Прайс').'</td>'     
                    .'<td>'."&nbsp;"
                        .url_price_form($price[Price::F_ID], has_img: true, icon_width: 18, icon_height: 18, target: TARGET_BLANK)
                        .' | '.$pa[PA::F_NET_NAME]
                    .'</td></tr>'
                . '<tr><td>'.'</td>'                                 .'<td>'."&nbsp;".'<span class="font-monospace">'.date('Y-m-d', $pa[PA::F_DATE_START]) . ' - ' . ($pa[PA::F_DATE_END] ? date('Y-m-d', $pa[PA::F_DATE_END]) : '____-__-__').'</span></td></tr>'
                . '</table>';

            $row = [
                '<span title="pa_id'."\n".'ID прайсового фрагмента">ID</span>' => url_pa_form($pa[PA::F_ID]),
                'info' => $info,
                '<span title="IP Service">S</span>' => $ipServiceHtml,
                '<span title="IP in '.Mik::L_TRUSTED.'">T</span>' => $trustedHtml,
                'ip' => $ipStatus,
                'mac_status' => $macStatusHtml,
                'nat11' => $nat11,
                'on_abon_ip' => $onAbonIp,
            ];

            $tableData[] = $row;
        }

        return $tableData;
    }
    
    

    /**
     * Проверяет статус ABON-записи микротика на соответствие прайсовым фрагментам
     *
     * @param array $address_rec Нормализованная запись из /ip/address_list/list=ABON
     *                        с полями: address, list, dynamic, enabled, comment
     * @param array $pa_list Массив записей price_apply
     * @return array{
     *     status: bool|null,   // true - запись соответствует ожидаемому состоянию, false - не соответствует, null - gray
     *     message: string,     // сообщение о результате
     *     active_pa_list: array|null,  // найденный активный PA или null
     *     inactive_pa_list: array|null // найденный неактивный PA или null
     * }
     */
    public static function check_on_pa_list(array $address_rec, array &$pa_list): array
    {
        $ip = $address_rec[Mik::F_ADDR_ADDRESS] ?? '';
        $aid = parce_aid_from_str($address_rec[Mik::F_ADDR_COMMENT] ?? '');
        $ena = $address_rec['ena'] ?? true;

        if ($aid == MikAbonStatus::ABON_SW) {
            return [
                'status' => null,
                'message' => __('Service device | Служебное устройство | Сервісний пристрій'),
                'active_pa_list' => null,
                'inactive_pa_list' => null,
            ];
        }
        
//        debug(['$abon_rec'=>$abon_rec]);
    
        // Если IP не указан
        if (empty($ip) || !(validate_ip($ip) || is_ip_net($ip))) {
            return [
                'status' => null,
                'message' => __('IP address is missing or incorrect | IP адрес не указан или не верен | IP-адреса відсутня або неправильна'),
                'active_pa_list' => null,
                'inactive_pa_list' => null,
            ];
        }

        // Если IP это сеть
        if (is_ip_net($ip)) {
            return [
                'status' => null,
                'message' => __('This is an ip network | Это ip сеть | Це ip-мережа'),
                'active_pa_list' => null,
                'inactive_pa_list' => null,
            ];
        }

        // Разделяем PA на активные и неактивные
        $active_pa_list = [];
        $inactive_pa_list = [];

        foreach ($pa_list as $pa) {
            if  (
                    // PA закрыт.
                    ($pa[PA::F_CLOSED] == 1) || 
                    // Проверяем, содержит ли PA нужный IP
                    ($ip !== ($pa[PA::F_NET_IP] ?? ''))
                ) 
            {
                continue; // Пропускаем
            }
            
//            echo $pa[PA::F_NET_IP]."<br>";
            
            $pa_age = __pa_age($pa);

            if ($pa_age->value & PAStatus::ACTIVE_TODAY->value) {
                $active_pa_list[] = $pa;
            } elseif ($pa_age->value & PAStatus::INACTIVE->value) {
                $inactive_pa_list[] = $pa;
            }
        }

        $has_active = count($active_pa_list) > 0;
        $has_inactive = count($inactive_pa_list) > 0;
        
//        debug(['$active_pa_list'=>$active_pa_list, '$inactive_pa_list'=>$inactive_pa_list]);

        // ============================================================
        // Запись включена (ena = true)
        // ============================================================
        if ($ena) {
           
            // ✅ Запись включена и есть активный PA → OK
            if ($has_active) {
                return [
                    'status' => true,
                    'message' => __('Запись активна, есть активный прайсовый фрагмент | Запись активна, есть активный прайсовый фрагмент | Запис активна, є активний прайсовий фрагмент'),
                    'active_pa_list' => $active_pa_list,
                    'inactive_pa_list' => $inactive_pa_list ?: null,
                ];
            }

            // ❌ Запись включена, но нет активного PA
            if ($has_inactive) {
                // Есть неактивные PA → показываем их список
                $pa_info = [];
                foreach ($inactive_pa_list as $pa) {
                    $pa_info[] = sprintf(
                        'ID:%s ABON:%d [%s — %s]',
                        url_pa_form($pa[PA::F_ID]),
                        $pa[PA::F_ABON_ID],
                        $pa[PA::F_DATE_START_STR] ?? '____-__-__',
                        $pa[PA::F_DATE_END_STR] ?? '____-__-__'
                    );
                }

                return [
                    'status' => false,
                    'message' => __('Запись включена, но нет активного PA | Запись включена, но нет активного PA | Запис включена, але немає активного PA') . '. ' 
                                . __('Найдены неактивные PA: %s | Найдены неактивные PA: %s | Знайдено неактивні PA: %s', implode('; ', $pa_info)),
                    'active_pa_list' => null,
                    'inactive_pa_list' => $inactive_pa_list,
                ];
            }

            // ❌ Запись включена, но PA для этого IP вообще нет
            return [
                'status' => false,
                'message' => __('Запись включена, но прайсовый фрагмент для этого IP не найден | Запись включена, но прайсовый фрагмент для этого IP не найден | Запис включена, але прайсовий фрагмент для цього IP не знайдено'),
                'active_pa_list' => null,
                'inactive_pa_list' => null,
            ];
        }

        // ============================================================
        // Запись отключена (ena = false)
        // ============================================================
        if (!$has_active) {
            // ✅ Запись отключена и нет активного PA → OK
            return [
                'status' => true,
                'message' => __('Запись отключена, активных PA нет | Запись отключена, активных PA нет | Запис вимкнена, активних PA немає'),
                'active_pa_list' => null,
                'inactive_pa_list' => $inactive_pa_list ?: null,
            ];
        }

        // ❌ Запись отключена, но есть активный PA
        return [
            'status' => false,
            'message' => __('Запись отключена, но есть активный(е) PA: %s | Запись отключена, но есть активный(е) PA: %s | Запис вимкнена, але є активний(і) PA: %s',
                implode(', ', array_map(fn($pa) => 'ID:' . $pa[PA::F_ID], $active_pa_list))),
            'active_pa_list' => $active_pa_list,
            'inactive_pa_list' => $inactive_pa_list ?: null,
        ];
    }
    
    

    /**
     * Сокращённая версия для использования в таблицах
     * Возвращает HTML-строку с индикатором статуса
     *
     * @param array $abon_rec Нормализованная запись из ABON
     * @param array $pa_list Массив PA
     * @return string HTML-код с индикатором
     */
    public static function render_on_pa_list(array $result): string
    {

        if ($result['status'] === null) {
            return get_html_img(
                    src: Icons::SRC_ICON_PA_GRAY,
                    title:  $result['message'],
                );
        } else {
            return get_html_check_img(
                status: $result['status'],
                title:  $result['message'],
                img_true: Icons::SRC_ICON_PA_GREEN,
                img_false: Icons::SRC_ICON_PA_RED
            );
        }
    }
    
    

    
    
    
    
    
    
    
    
    
    
    
    
    
    
    

}


