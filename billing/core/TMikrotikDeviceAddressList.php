<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TMikrotikDeviceAddressList.php
 *  Path    : billing/core/TMikrotikDeviceAddressList.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 27 Aug 2026 15:15:02
 *  License : GPL v3
 *
 *  @copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 *  @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



namespace billing\core;

use billing\core\base\Controller;
use billing\core\base\Model;
use config\Mik;
use config\tables\TP;
use config\Icons;
use RouterOS\Client;
use RouterOS\Query;



trait TMikrotikDeviceAddressList {


    
    /**
     * .id  list    address   creation-time        dynamic disabled comment
     * *259 TRUSTED 10.1.1.57 nov/19/2022 00:23:41 false   false    IP EXT 509 FRANSUA  
     */
    private ?array $address_list = null;



    public function get_address_list_abon(?string $ip = null, int|bool|null $ena = null /*, ?int $abon_id = null*/ ): array {
        // !!! abon_id пока не задействован
        return $this->get_address_list_items(list: Mik::L_ABON, ip: $ip, ena: $ena);
    }
    
   
    public function in_address_list_abon(?string $ip, int|bool|null $ena = null /*, ?int $abon_id = null*/ ): bool {
        // !!! abon_id пока не задействован
        return $this->in_address_list_item(list: Mik::L_ABON, ip: $ip, ena: $ena);
    }
        
    
    
    public function in_address_list_trusted(?string $ip, int|bool|null $ena = null): bool {
        return $this->in_address_list_item(list: Mik::L_TRUSTED, ip: $ip, ena: $ena);
    }
        
    
    
    public function get_list_dns(?string $ip = null, int|bool|null $ena = null): array {
        return $this->get_address_list_items(list: Mik::L_DNS, ip: $ip, ena: $ena);
    }
    
//    public function set_list_dns(string $ip, int|bool $ena, string $descr): bool {
//        return $this->set_address_list_item(self::LIST_DNS, $ip, $ena, $descr);
//    }
    
    public function in_list_dns(?string $ip, int|bool|null $ena = null): bool {
        return $this->in_address_list_item(list: Mik::L_DNS, ip: $ip, ena: $ena);
    }



    public function get_list_hackers(?string $ip = null, int|bool|null $ena = null): array {
        return $this->get_address_list_items(list: Mik::L_HACKERS, ip: $ip, ena: $ena);
    }

//    public function set_list_hackers(string $ip, int|bool $ena, string $descr): bool {
//        return $this->set_address_list_item(self::LIST_HACKERS, $ip, $ena, $descr);
//    }

    public function in_list_hackers(?string $ip, int|bool|null $ena = null): bool {
        return $this->in_address_list_item(list: Mik::L_HACKERS, ip: $ip, ena: $ena);
    }



    public function get_list_flood(?string $ip = null, int|bool|null $ena = null): array {
        return $this->get_address_list_items(list: Mik::L_FLOOD, ip: $ip, ena: $ena);
    }

//    public function set_list_flood(string $ip, int|bool $ena, string $descr): bool {
//        return $this->set_address_list_item(self::LIST_FLOOD, $ip, $ena, $descr);
//    }

    public function in_list_flood(?string $ip, int|bool|null $ena = null): bool {
        return $this->in_address_list_item(list: Mik::L_FLOOD, ip: $ip, ena: $ena);
    }

    
    
    private function unset_address_list(string $list): void {
        $list = trim($list);
        if ($list === '') {
            throw new \Exception('unset_address_list['.$list.']: ' . __('Address list name not specified | Не указано имя адресного списка | Не вказано ім\'я адресного списку'));
        }
        if ($this->address_list !== null) {
            unset($this->address_list[$list]);
        }
    }
    
    
    
    private function ensureAddressList(string $list): void
    {
        $list = trim($list);
        if ($list === '') {
            throw new \Exception('ensureAddressList['.$list.']: ' . __('Address list name not specified | Не указано имя адресного списка | Не вказано ім\'я адресного списку'));
        }
            
        if (($this->address_list[$list] ?? null) !== null) { 
            return; 
        }

        try {

//            $t = microtime(true);
            $query = (new Query('/ip/firewall/address-list/print'))
                ->where(Mik::F_LIST_LIST, $list);

            $rows = $this->client
                ->query($query)
                ->read();

            if (!is_array($rows)) {
                throw new \RuntimeException('ensureAddressList['.$list.']: ' . __('Invalid RouterOS response | Неверный ответ RouterOS | Недійсна відповідь RouterOS'));
            }
            
            $normalized = [];
            foreach ($rows as $row) {
                $item = self::normalizeAddressListRow($row);
                if ($item !== null) {
                    $normalized[] = $item;
                }
            }
            $this->address_list[$list] = $normalized;
            if (!empty(MikrotikDevice::$messages)) {
                MsgQueue::msg(MsgType::INFO, MikrotikDevice::get_messages());
            }
            
//            MsgQueue::msg(MsgType::INFO, 'TIMER: in_list_abon: ' . round(microtime(true) - $t, 3) . ' sec');

        } catch (\Throwable $e) {
            $this->unset_address_list($list);
            throw new \RuntimeException('ensureAddressList['.$list.']: ' . $e->getMessage(), 0, $e);
        }
            
    }    
    
    
    
    
    /**
     * Приводит сырую строку записи адрес-листа к единому внутреннему формату.
     *
     * Принимает строки как из MikroTik API (поля .id, list, address, disabled),
     * так и из БД проекта (поля id, list, address, enabled) — формат
     * определяется по наличию {@see Mik::F_LIST_ENABLED} либо {@see Mik::F_LIST_DISABLED}.
     *
     * Валидация:
     * - имя списка (`list`) обязательно, иначе запись отбрасывается
     * - адрес должен быть валидным IP ({@see validate_ip()}) либо подсетью ({@see is_ip_net()})
     *
     * При несоответствии причина записывается в {@see self::$messages}, метод возвращает null.
     *
     * @param array $row Сырая запись с ключами по константам {@see Mik}
     *
     * @return array{
     *     id: string|null,
     *     list: string,
     *     address: string,
     *     dynamic: mixed,
     *     enabled: bool,
     *     comment: string
     * }|null Нормализованная запись либо null при невалидных данных
     */
    public static function normalizeAddressListRow(array $row): ?array
    {
        $list = trim((string) ($row[Mik::F_LIST_LIST] ?? ''));
        $address = trim((string) ($row[Mik::F_LIST_IP] ?? ''));
        $comment = trim((string) ($row[Mik::F_LIST_COMMENT] ?? ''));

        if ($list === '') {
            self::$messages[] = 'normalizeAddressListRow: ' . __('Address list name not specified | Не указано имя адрес-листа | Не вказано ім\'я адрес-листа');
            return null;
        }

        if (!(validate_ip($address) || is_ip_net($address))) {
            self::$messages[] = 'normalizeAddressListRow: ' . __('Invalid IP string format | Не верный формат строки IP | Неправильний формат рядка IP') . ' [' . $address . ']';
            return null;
        }

        if (array_key_exists(Mik::F_LIST_ENA, $row)) {
            $enabled = (bool)$row[Mik::F_LIST_ENA];
        } else {
            $enabled = !mikBool($row[Mik::F_LIST_DISABLED] ?? false);
        }
        
        $dynamic = mikBool($row[Mik::F_LIST_DYNAMIC] ?? null);


        return [
            Mik::F_LIST_ID      => $row[Mik::F_LIST_ID] ?? null,
            Mik::F_LIST_LIST    => $list,
            Mik::F_LIST_IP => $address,
            Mik::F_LIST_DYNAMIC => $dynamic,
            Mik::F_LIST_ENA => $enabled,
            Mik::F_LIST_COMMENT => $comment,
        ];
    }
    
    
    

    
    /**
     * Возвращает статистику по адресным листам
     * 
     * @return array
     */
    public function get_address_lists_stat(): array
    {
        
        try {

            $query = new Query('/ip/firewall/address-list/print');

            $address_list_full = $this->client
                ->query($query)
                ->read();

            if (!is_array($address_list_full)) {
                throw new \RuntimeException('get_address_lists_stat: ' . __('Invalid RouterOS response | Неверный ответ RouterOS | Недійсна відповідь RouterOS'));
            }

        } catch (\Throwable $e) {
            throw new \RuntimeException('get_address_lists_stat: ' . $e->getMessage(), 0, $e);
        }

        $this->address_list = [];
        $stats = [];

        foreach ($address_list_full as $row) {

            $list = $row[Mik::F_LIST_LIST] ?? null;

            if ($list === null || $list === '') {
                continue;
            }
            
            /**
             * Добавление записи в кэш соответствубщего адлесного листа
             */
            
            if (!isset($this->address_list[$list])) {
                $this->address_list[$list] = [];
            }

            $this->address_list[$list][] = $row;
            
            /**
             * Сбор статистики по адресным листам
             */
            
            if (!isset($stats[$list])) {
                $stats[$list] = [
                    Mik::F_STAT_TOTAL    => 0,
                    Mik::F_STAT_ENABLED  => 0,
                    Mik::F_STAT_DISABLED => 0,
                    Mik::F_STAT_DYNAMIC  => 0,
                    Mik::F_STAT_STATIC   => 0,
                ];
            }

            $enabled = !mikBool($row[Mik::F_LIST_DISABLED] ?? false);
            $dynamic = mikBool($row[Mik::F_LIST_DYNAMIC] ?? false);

            $stats[$list][Mik::F_STAT_TOTAL]++;

            if ($enabled) {
                $stats[$list][Mik::F_STAT_ENABLED]++;
            } else {
                $stats[$list][Mik::F_STAT_DISABLED]++;
            }

            if ($dynamic) {
                $stats[$list][Mik::F_STAT_DYNAMIC]++;
            } else {
                $stats[$list][Mik::F_STAT_STATIC]++;
            }
        }

        ksort($stats, SORT_NATURAL);

        return $stats;
    }    
    
    
    
    /**
     * Возвращает полный массив адресных листов
     * @return array
     */
    public function get_address_list_cache(): array 
    {
        return $this->address_list ?? []; 
    }
    
    
    
    /**
     * Возвращает список указанной таблицы на микротике
     * Возвращает список из адресной таблицы микротика
     * @param string|null $address_list -- строка имена адресного листа
     * @param bool $disconect_on_end -- закрыть подключение к микротику по завершению
     * @return array
     */
    public function get_address_list_table(string $list): array 
    {
        $list = trim($list);
        if ($list === '') {
            self::$messages[] = 'get_address_list_table: ' . __('address list not specified | список адресов не указан | список адрес не вказано');
            return [];
        }

        $this->ensureAddressList($list);

        return $this->address_list[$list] ?? [];
    }
    


    /**
     * Возвращает записи из адрес-листа ROS
     *
     * Поиск всегда ведётся в рамках указанного $list.
     * Если указан $id - возвращается одна запись (остальные фильтры игнорируются).
     * Если $id не указан - поиск по $ip, $ena, $descr (все параметры опциональны).
     *
     * @param string $list Имя адрес-листа (ОБЯЗАТЕЛЬНЫЙ)
     * @param string|null $id Внутренний ID записи в ROS (.id)
     * @param string|null $ip IP-адрес (ОПЦИОНАЛЬНЫЙ)
     * @param int|bool|null $ena Состояние (включена/отключена)
     * @param string|null $descr Комментарий (поиск по началу строки)
     * @return array Массив найденных записей
     * @throws \InvalidArgumentException
     * @throws \Exception
     */
    public function get_address_list_items(
        string $list,
        ?string $id = null,
        ?string $ip = null,
        int|bool|null $ena = null,
        ?string $descr = null
    ): array
    {
        // ============================================================
        // 1. Валидация входных параметров
        // ============================================================

        $list = trim($list);
        if ($list === '') {
            throw new \InvalidArgumentException(
                'get_address_list_items: ' . __('Address table not specified | Таблица адресов не указана | Таблиця адрес не вказана')
            );
        }

        // Очистка параметров
        if ($id !== null) { $id = trim($id); if ($id === '') { $id = null; } }
        if ($ip !== null) { $ip = trim($ip); if ($ip === '') { $ip = null; } }
        if ($descr !== null) { $descr = trim($descr); if ($descr === '') { $descr = null; } }
        if ($ena !== null) { $ena = (bool)$ena; }

        // ============================================================
        // 2. Загрузка таблицы
        // ============================================================

        $address_list = $this->get_address_list_table($list);

        // ============================================================
        // 3. Поиск по ID (приоритетный) - остальные фильтры игнорируются
        // ============================================================

        if (!empty($id)) {
            foreach ($address_list as $rec) {
                if (($rec[Mik::F_LIST_ID] ?? null) === $id) {
                    return [$rec];
                }
            }
            return [];
        }

        // ============================================================
        // 4. Поиск по фильтрам (все параметры опциональны)
        // ============================================================

        $items = [];

        foreach ($address_list as $rec) {
            // Фильтр по IP (если указан)
            if ($ip !== null && ($rec[Mik::F_LIST_IP] ?? null) !== $ip) {
                continue;
            }

            // Фильтр по состоянию (если указан)
            if ($ena !== null && ($rec[Mik::F_LIST_ENA] ?? false) !== $ena) {
                continue;
            }

            // Фильтр по комментарию (если указан)
            if ($descr !== null) {
                $comment = $rec[Mik::F_LIST_COMMENT] ?? '';
                if (!str_starts_with($comment, $descr)) {
                    continue;
                }
            }

            $items[] = $rec;
        }

        return $items;
    }
    
    
    
    public function in_address_list_item(string $list, string $ip, int|bool|null $ena = null, ?string $descr = null): bool 
    {
        $list = trim($list);
        if ($list === '') {
            self::$messages[] = "in_address_list_item: " . __('Address table not specified | Таблица адресов не указана | Таблиця адрес не вказана');
            return false;
        }
        
        $ip = trim($ip);
        if ($ip === '') { 
            self::$messages[] = "in_address_list_item: " . __('IP address not specified | IP адрес не указан | IP адреса не вказана');
            return false; 
        }
        
        return !empty(
                $this->get_address_list_items(
                    list: $list,
                    ip: $ip,
                    ena: $ena,
                    descr: $descr
                )
            );        
    }
    


    /**
     * Валидация полей поиска Address-List.
     *
     * 1. Проверяет допустимые поля
     * 2. Проверяет RouterOS-инвариант:
     *    обязательно должно быть указано:
     *      - list
     *      И
     *      - id или ip
     *
     * @throws \InvalidArgumentException
     */
    private static function validate_address_list_search_fields(array $search): void
    {
        $allowed = [
            Mik::F_SEARCH_ID,
            Mik::F_SEARCH_LIST,
            Mik::F_SEARCH_IP,
            Mik::F_SEARCH_ENA,
            Mik::F_SEARCH_DESCR,
        ];

        /**
         * 1. Проверка неизвестных полей
         */
        foreach (array_keys($search) as $field) {
            if (!in_array($field, $allowed, true)) {
                throw new \InvalidArgumentException(__('Unsupported search field | Неподдерживаемое поле поиска | Непідтримуване поле пошуку') . " [$field]");
            }
        }

        /**
         * 2. RouterOS invariant:
         * [list] AND ([id] OR [ip])
         */
        
        $id   = !is_empty($search[Mik::F_SEARCH_ID]   ?? null);
        $list = !is_empty($search[Mik::F_SEARCH_LIST] ?? null);
        $ip   = !is_empty($search[Mik::F_SEARCH_IP]   ?? null);

        // Исправленное условие: нужны $list и ($id ИЛИ $ip)
        if (!$list || (!$id && !$ip)) {
            throw new \InvalidArgumentException('VALIDATE SEARCH: ' . __('required | необходимы | потрібні') . ' [list] AND ([id] OR [ip])');
        }

        
        if  (
                array_key_exists(Mik::F_SEARCH_IP, $search)
                && !validate_ip($search[Mik::F_SEARCH_IP])
                && !is_ip_net($search[Mik::F_SEARCH_IP])
            ) 
        {
            throw new \InvalidArgumentException('VALIDATE SEARCH: ' . __('Invalid IP format | Неверный формат IP | Недійсний формат IP') . ': ' . $search[Mik::F_SEARCH_IP]);
        }
        
    }



    /**
     * Проверка полей обновления
     * @throws \InvalidArgumentException
     */
    private static function validate_address_list_update_fields(array $update): void
    {
        $allowed = [
            Mik::F_UPDATE_LIST,
            Mik::F_UPDATE_IP,
            Mik::F_UPDATE_ENA,
            Mik::F_UPDATE_DESCR,
        ];

        foreach (array_keys($update) as $field) {
            if (!in_array($field, $allowed, true)) {
                throw new \InvalidArgumentException(__('Unsupported update field | Неподдерживаемое поле обновления | Непідтримуване поле оновлення') . " [$field]");
            }
        }
        
        if  (
                isset($update[Mik::F_UPDATE_IP]) && 
                !validate_ip($update[Mik::F_UPDATE_IP]) && 
                !is_ip_net($update[Mik::F_UPDATE_IP])
            ) 
        {
            throw new \InvalidArgumentException(__('Invalid IP format | Неверный формат IP | Недійсний формат IP') . ': ' . $update[Mik::F_UPDATE_IP]);
        }
        
    }    
    
    

    
    /**
     * Возвращает нормализованные записи address-list,
     * найденные по фильтру поиска.
     *
     * Поддерживаемые параметры поиска:
     * - Mik::F_SEARCH_ID
     * - Mik::F_SEARCH_LIST
     * - Mik::F_SEARCH_IP
     * - Mik::F_SEARCH_ENA
     * - Mik::F_SEARCH_DESCR
     *
     * Если совпадений нет — возвращает пустой массив.
     *
     * При ошибке входных данных возвращает false
     * и пишет сообщение в self::$messages.
     *
     * @param array $search
     *
     * @return array|false
     */
    public function find_address_list_items(array $search): array|false
    {
        $search = remove_null_fields($search);
        try {
            self::validate_address_list_search_fields($search);
        } catch (\Throwable $exc) {
            self::$messages[] = 'find_address_list_items: ' . __('Search query validation error | Ошибка валидации поискового запроса | Помилка валідації пошукового запиту');
            self::$messages[] = $exc->getMessage();
            return false;
        }
//        debug($search, '$search');
        
        try {

            $items = $this->get_address_list_items(
                list:  $search[Mik::F_SEARCH_LIST]  ?? null,
                ip:    $search[Mik::F_SEARCH_IP]    ?? null,
                ena:   $search[Mik::F_SEARCH_ENA]   ?? null,
                id:    $search[Mik::F_SEARCH_ID]    ?? null,
                descr: $search[Mik::F_SEARCH_DESCR] ?? null
            );
            
//            debug($items, 'founded $items');

            $result = [];

            foreach ($items as $item) {
                $norm = self::normalizeAddressListRow($item);
                if ($norm === null) {
                    self::$messages[] = 'find_address_list_items: ' . __('Record normalization error | Ошибка нормализации записи | Помилка нормалізації запису');
                    self::$messages[] = print_r($item, true);
                    continue;
                }
                $result[] = $norm;
            }
            return $result;

        } catch (\Throwable $e) {
            debug($e, 'ERROR');

            self::$messages[] = 'find_address_list_items: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = $e->getMessage();
            return false;
        }
    }


    
    /**
     * Поиск по полям $search[]
     * Поддерживаемые поля: 'list', 'ip', 'ena', 'descr', 'id'. Поле 'list' обязательное.
     * Обновление всех найденных записей.
     * Меняются только явно указанные поля из $update[]
     * Поддерживаемые поля: 'list', 'ip', 'ena', 'descr'.
     * Значение поля NULL считается отсутствующим полем.
     * После изменения инвалидируется full-cache
     * @param array $search
     * @param array $update
     * @return int|false
     * false -- ошибка, 0 -- валидный вызов, но изменений нет, >0 -- количество обновлений
     */
    public function update_address_list_items(
            array $search,
            array $update
            ): int|false
    {
        // удаляет из входного массива все поля со значением null        
        $search = remove_null_fields($search);
        $update = remove_null_fields($update);
        
        if (isset($update[Mik::F_UPDATE_LIST]) && is_empty($update[Mik::F_UPDATE_LIST])) {
            unset($update[Mik::F_UPDATE_LIST]);
        }

        try {
            
            self::validate_address_list_search_fields($search);
            self::validate_address_list_update_fields($update);
            
        } catch (\Throwable $exc) {
            self::$messages[] = 'update_address_list_items: ' . __('Validation error | Ошибка валидации | Помилка валідації');
            self::$messages[] = $exc->getMessage();
            return false;
        }

        if ($update === []) {
            self::$messages[] = 'update_address_list_items: ' . __('nothing to update | нечего обновлять | нічого не оновлювати');
            return 0;
        }
        
        try {

            $items = $this->find_address_list_items($search);

            if ($items === false) {
                return false;
            }
            
            if ($items === []) {
                self::$messages[] = 'update_address_list_items: ' . __('No matching items | Нет подходящих записей | Немає відповідних записів');
                return 0;
            }

            /**
             * Проверка необходимости действия с полем
             */
            $has_update = fn(string $k)
                    => array_key_exists($k, $update);

            $updated = 0;

            foreach ($items as $item) {

                $query = (new Query('/ip/firewall/address-list/set'));

                $id = $item[Mik::F_LIST_ID] ?? null;
                if (is_empty($id)) {
                    self::$messages[] = 'update_address_list_items: ' . __('Missing id in found item | Отсутствует id в найденном элементе | Відсутній id у знайденому елементі');
                    self::$messages[] = '<pre>' . print_r($item, true) . '</pre>';
                    continue;
                }
                $query->equal('numbers', $id);

                if ($has_update(Mik::F_UPDATE_ENA)) {
                    $query->equal(Mik::F_LIST_DISABLED, $update[Mik::F_UPDATE_ENA] ? Mik::OFF : Mik::ON );
                }
                    
                if ($has_update(Mik::F_UPDATE_DESCR)) {
                    $query->equal(Mik::F_LIST_COMMENT, $update[Mik::F_UPDATE_DESCR]);
                }

                if ($has_update(Mik::F_UPDATE_IP)) {
                    $query->equal(Mik::F_LIST_IP, $update[Mik::F_UPDATE_IP]);
                }

                if ($has_update(Mik::F_UPDATE_LIST)) {
                    $query->equal(Mik::F_LIST_LIST, $update[Mik::F_UPDATE_LIST]);
                }

                $response = $this->client
                    ->query($query)
                    ->read();
                
                $parsed = self::parse_response($response);
                if ($parsed[self::F_PARSE_SUCCESS]) {
                    $updated++;
                } else {
                    self::$messages[] = 'update_address_list_items: ' . __('Record processing error | Ошибка обработки записи | Помилка обробки запису');
                    self::$messages[] = 'ITEM: <pre>'   . print_r($item,   true) . '</pre>';
                    self::$messages[] = 'UPDATE: <pre>' . print_r($update, true) . '</pre>';
                    self::$messages[] = 'RESULT: <pre>' . print_r($parsed, true) . '</pre>';
                }
            }

            $this->unset_address_list($search[Mik::F_SEARCH_LIST]);
            
            if (isset($update[Mik::F_UPDATE_LIST]) && $update[Mik::F_UPDATE_LIST] !== $search[Mik::F_SEARCH_LIST]) {
                $this->unset_address_list($update[Mik::F_UPDATE_LIST]);
            }            
            
            return $updated;

        } catch (\Throwable $e) {
            self::$messages[] = 'update_address_list_items:';
            self::$messages[] = $e->getMessage();
            self::$messages[] = '<pre>' . $e->getTraceAsString() . '</pre>';
            return false;
        }
    }
    
    

    /**
     * Создать или изменить одну запись address-list.
     *
     * Результат поиска:
     *   0 записей -> создание новой записи
     *   1 запись  -> обновление найденной записи
     *   >1 записей -> ошибка состояния устройства
     *
     * Поддерживаемые поля поиска:
     *   Mik::F_SEARCH_ID
     *   Mik::F_SEARCH_LIST
     *   Mik::F_SEARCH_IP
     *   Mik::F_SEARCH_ENA
     *   Mik::F_SEARCH_DESCR
     *
     * Поддерживаемые поля обновления:
     *   Mik::F_UPDATE_LIST
     *   Mik::F_UPDATE_IP
     *   Mik::F_UPDATE_ENA
     *   Mik::F_UPDATE_DESCR
     *
     * @param array $search
     * @param array $update
     * для ветки add отсутствующие, при этом нужные, данные белутся из массива поиска.
     *
     * @return bool|null
     * true  - запись создана или обновлена
     * false - ошибка RouterOS
     * null  - ошибка параметров либо опасное состояние устройства
     *
     * @throws \InvalidArgumentException
     */
    public function set_address_list_item(
        array $search,
        array $update
    ): bool|null
    {
        /**
         * Удалить из update поля со значением null
         */
        
        $search = remove_null_fields($search);
        $update = remove_null_fields($update);

        /**
         * Проверить допустимость полей search/update
         */
        
//        debug([ '$search' => $search, '$update' => $update, ], die:1);
        
        self::validate_address_list_search_fields($search);
        self::validate_address_list_update_fields($update);
        
        /**
         * Проверить корректность параметров
         */
        if ($search === []) {
            self::$messages[] = 'set_address_list_item: ' . __('Search parameters not specified | Параметры поиска не указаны | Параметри пошуку не вказані');
            return null;
        }

        if ($update === []) {
            self::$messages[] = 'set_address_list_item: ' . __('Update options not specified | Параметры обновления не указаны | Параметри оновлення не вказані');
            return null;
        }

        /**
         * Найти записи
         */
        $items = $this->find_address_list_items($search);
//        debug($items, 'founded', die:1);

        if ($items === false) {
            self::$messages[] = 'set_address_list_item: ' . __('No records were found for the specified search term | Не найдены записи для указанного поискового запроса | Не знайдено записів для вказаного пошукового запиту');
            self::$messages[] = '<pre>' . print_r($search, true) . '</pre>';
            return false;
        }

        $count = count($items);

        /**
         * >1 записей -> DEVICE ERROR
         */
        if ($count > 1) {
            self::$messages[] = 'DEVICE ERROR: set_address_list_item: multiple records found';
            self::$messages[] = 'Found records: ' . $count;
            self::$messages[] = __('Search | Поиск | Пошук') . ': ';
            self::$messages[] = '<pre>' . print_r($search, true) . '</pre>';
            return null;
        }

        /**
         * Создание
         * 0 записей -> add_address_list_item()
         */
        if ($count === 0) {

            $list  = $update[Mik::F_UPDATE_LIST]  ?? $search[Mik::F_SEARCH_LIST]  ?? null;
            $ip    = $update[Mik::F_UPDATE_IP]    ?? $search[Mik::F_SEARCH_IP]    ?? null;
            $ena   = $update[Mik::F_UPDATE_ENA]   ?? $search[Mik::F_SEARCH_ENA]   ?? true;
            $descr = $update[Mik::F_UPDATE_DESCR] ?? $search[Mik::F_SEARCH_DESCR] ?? '';

            if (is_empty($list)) {
                self::$messages[] = 'set_address_list_item: ' . __('Adding an entry | Добавление записи | Додавання запису') . ': ' . __('Address list name not specified | Имя списка Address list не указано | Ім\'я списку Address list не вказано');
                return null;
            }

            if ($ip === null) {
                self::$messages[] = 'set_address_list_item: ' . __('Adding an entry | Добавление записи | Додавання запису') . ': ' . __('IP address not specified | IP-адрес не указан | IP-адреса не вказана');
                return null;
            }

            return $this->add_address_list_item(
                list: $list,
                ip: $ip,
                ena: $ena,
                descr: $descr
            );
        }

        /**
         * Обновление
         * 1 запись -> update_address_list_items()
         */
        $list = $update[Mik::F_UPDATE_LIST]  ?? $search[Mik::F_SEARCH_LIST]  ?? null;
        $id   = $items[0][Mik::F_LIST_ID] ?? null;

        if ($id === null) {
            self::$messages[] = 'set_address_list_item: ' . __('missing internal id | отсутствует внутренний id | відсутній внутрішній id');
            return false;
        }

        return $this->update_address_list_items(
                search: [
                    Mik::F_SEARCH_LIST => $list,
                    Mik::F_SEARCH_ID => $id
                ],
                update: $update
        ) !== false;
    }    
    
    
    
    /**
     * Добавление записи в /ip/firewall/address-list
     * @param string $list
     * @param string $ip
     * @param int|bool $ena
     * @param string $descr
     * @return bool
     */
    public function add_address_list_item(
        string $list,
        string $ip,
        int|bool $ena = true,
        string $descr = '',
        bool $clear_cache = true): bool 
    {
        $list  = trim($list);
        $ip    = trim($ip);
        $descr = trim($descr);        
        $disabled = (bool)$ena ? Mik::OFF : Mik::ON;
        
        if ($list === '') {
            self::$messages[] = 'add_address_list_item: ' . __('address list not specified | список адресов не указан | список адрес не вказано');
            return false;
        }

        if ( !validate_ip($ip) && !is_ip_net($ip) ) {
            self::$messages[] = 'add_address_list_item: ' . __('Invalid IP format | Неверный формат IP | Недійсний формат IP') . " [$ip]";
            return false;
        }

        try {
            $query = (new Query(
                '/ip/firewall/address-list/add'
            ))
                ->equal(Mik::F_LIST_LIST, $list)
                ->equal(Mik::F_LIST_IP, $ip)
                ->equal(Mik::F_LIST_DISABLED, $disabled);

            if ($descr !== '') {
                $query->equal(Mik::F_LIST_COMMENT, $descr);
            }

            $response = $this->client
                ->query($query)
                ->read();

            $parsed = self::parse_response($response);

            if ($parsed[self::F_PARSE_SUCCESS]) { //  && ($parsed[self::F_PARSE_ID] !== null) -- подумать !!!
                
                $recordId = $parsed[self::F_PARSE_ID];

                if (!is_string($recordId) || trim($recordId) === '') {
                    throw new \UnexpectedValueException(
                        'add_address_list_item: RouterOS returned success without record id. Response: '
                        . print_r($response, true)
                    );
                }

                $recordId = trim($recordId);
                
                if ($clear_cache) {
                    // Очистка кэша
                    $this->unset_address_list($list);
                } else {
                    // Добавление записи в существующий кэш
                    if ($this->address_list === null) {
                        $this->address_list ??= [];
                    }
                    if (!isset($this->address_list[$list])) {
                        $this->address_list[$list] ??= [];
                    }
                    $this->address_list[$list][] = [
                        Mik::F_LIST_ID       => $recordId,
                        Mik::F_LIST_LIST     => $list,
                        Mik::F_LIST_IP  => $ip,
                        Mik::F_LIST_DISABLED => $disabled,
                        Mik::F_LIST_COMMENT  => $descr,
                        Mik::F_LIST_DYNAMIC  => Mik::OFF,
                    ];
                }
                
                return true;
                
            } else {
                self::$messages[] = 'add_address_list_item: ' . __('Error adding data | Ошибка добавления данных | Помилка додавання даних');
                self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
                self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');                
                return false;
            }

        } catch (\UnexpectedValueException $e) {
            throw $e;

        } catch (\Throwable $e) {
            self::$messages[] = 'add_address_list_item: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = $e->getMessage();
            return false;
        }
    }
    


    /**
     * Добавляет записи в address-list из массива.
     * Если запись уже существует — пропускается.
     * Действия:
     * -- нормализовать строку через normalizeAddressListRow()
     * -- проверить наличие через in_address_list_item()
     * -- если есть — пропустить
     * -- если нет — добавить через add_address_list_item()
     * -- Посчитать успешные добавления
     *
     * Формат строки:
     * [
     *     'list'  => string,
     *     'ip'    => string,
     *     'ena'   => bool,
     *     'descr' => string
     * ]
     */
    public function add_address_list_from_array(array $list_items): int|false
    {
        if ($list_items === []) {
            self::$messages[] = 'add_address_list_from_array: ' . __('Empty input array | Пустой входной массив | Порожній вхідний масив');
            return false;
        }

        $added_count = 0;
        $lists = []; // изменённые адресные листы
        foreach ($list_items as $raw_item) {

            $item = self::normalizeAddressListRow($raw_item);

            if ($item === null) {
                self::$messages[] = 'add_address_list_from_array: ' . __('Record normalization error | Ошибка нормализации записи | Помилка нормалізації запису');
                self::$messages[] = print_r($raw_item, true);
                continue;
            }

            if ($this->in_address_list_item(
                    list:  $item[Mik::F_LIST_LIST],
                    ip:    $item[Mik::F_LIST_IP],
                    ena:   $item[Mik::F_LIST_ENA])) 
            {
                continue;
            }

            if ($this->add_address_list_item(
                    list:  $item[Mik::F_LIST_LIST],
                    ip:    $item[Mik::F_LIST_IP],
                    ena:   $item[Mik::F_LIST_ENA],
                    descr: $item[Mik::F_LIST_COMMENT],
                    clear_cache: false)) 
            {
                $added_count++;
                $lists[$item[Mik::F_LIST_LIST]] = true;
            }
        }
        
        foreach (array_keys($lists) as $list) {
            $this->unset_address_list($list);
        }
        
        return $added_count;
    }



    /**
     * Удаляет запись из RouterOS address-list по её внутреннему идентификатору.
     *
     * Выполняет команду: /ip/firewall/address-list/remove
     *
     * После успешного удаления кэш address-list:
     * - полностью инвалидируется, если $clear_cache = true;
     * - либо локально обновляется удалением соответствующей записи,
     *   если $clear_cache = false.
     *
     * Локальное обновление кэша используется для массовых операций,
     * чтобы избежать повторного чтения полного списка с устройства
     * после каждого удаления.
     *
     * При ошибке RouterOS сообщение и категория ошибки сохраняются
     * в self::$messages.
     *
     * @param string $id
     *   Внутренний идентификатор записи RouterOS
     *   (например: "*774").
     *
     * @param bool $clear_cache
     *   Очистить локальный кэш после успешного удаления.
     *
     * @return bool
     *   true  — запись успешно удалена;
     *   false — запись не удалена, идентификатор некорректен
     *           либо RouterOS вернул ошибку выполнения.
     */    
    public function remove_address_list_item(string $list, string $id, bool $clear_cache = false): bool
    {
        $list = trim($list);
        if ($list === '') {
            self::$messages[] = 'remove_address_list_item: ' . __('Address list name not specified | Имя адресного списка не указано | Ім\'я адресного списку не вказано');
            return false;
        }

        $id = trim($id);
        if ($id === '') {
            self::$messages[] = 'remove_address_list_item: ' . __('record id not specified | id записи не указан | id запису не вказано');
            return false;
        }

        try {

            $query = (new Query('/ip/firewall/address-list/remove'))
                ->equal('numbers', $id);

            $response = $this->client
                ->query($query)
                ->read();

            $parsed = self::parse_response($response);

            if ($parsed[self::F_PARSE_SUCCESS]) {

                if ($clear_cache) {
                    $this->unset_address_list($list);
                } else {
                    if (isset($this->address_list[$list])) {
                        foreach ($this->address_list[$list] as $k => $row) {
                            if (($row[Mik::F_LIST_ID] ?? null) === $id) {
                                unset($this->address_list[$list][$k]);
                                if ($this->address_list[$list] === []) {
                                    $this->unset_address_list($list);
                                }
                                break;
                            }
                        }
                    }                    
                }
                return true;
            }

            self::$messages[] = 'remove_address_list_item: ' . __('Error deleting record | Ошибка удаления записи | Помилка видалення запису');
            self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
            self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');
            return false;

        } catch (\Throwable $e) {
            self::$messages[] = 'remove_address_list_item: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = $e->getMessage();
            return false;
        }
    }    
    




    /**
     * Scoped-safe sync address-list items.
     *
     * Синхронизирует RouterOS address-list только внутри списков,
     * присутствующих во входном массиве.
     *
     * Не затрагивает списки, отсутствующие во входных данных.
     *
     * Алгоритм:
     *  1. Группировка входных данных по list
     *  2. Группировка текущего состояния по list
     *  3. Diff выполняется внутри каждого list отдельно
     *  4. Применение add/remove внутри scope
     *  5. Кэш инвалидируется один раз в конце
     *
     * @param array $raw_items
     * @param bool $stop_on_error
     *
     * @return int|false -- количество выполненных операций
     */
    public function sync_address_list_scoped(array $raw_items, bool $stop_on_error = false): int|false
    {
        
        $make_key = static fn(string $address, bool|int $ena): string => $address . "#" . (int)$ena;
        
//        debug($raw_items, '$raw_items', die:0);
        
        if ($raw_items === []) {
            self::$messages[] = 'sync_address_list_scoped: empty input';
            return false;
        }
        
        
        
        /**
         * 1. GROUP INPUT BY LIST
         * 
         * $desired[$list][$key] = $item;
         * 
         */
        $desired = [];

        foreach ($raw_items as $raw) {

            $item = self::normalizeAddressListRow($raw);

            if ($item === null) {
                if ($stop_on_error) {
                    return false;
                }
                continue;
            }

            $list = $item[Mik::F_LIST_LIST];
            
            $key = $make_key($item[Mik::F_LIST_IP], $item[Mik::F_LIST_ENA]);

            $desired[$list][$key] = $item;
        }
        
        $lists = array_keys($desired);
        
        foreach ($lists as $list) {
            ksort($desired[$list]);
        }
        

        
        /**
         * 2. ГРУППИРОВАТЬ ТЕКУЩЕЕ СОСТОЯНИЕ ПО СПИСКАМ
         */
        $current = [];

        foreach ($lists as $list) {
            
            $this->ensureAddressList($list);
            
            foreach ($this->address_list[$list] as $raw) {

                $item = self::normalizeAddressListRow($raw);

                if ($item === null) {
                    if ($stop_on_error) {
                        self::$messages[] = 'sync_address_list_scoped: ' . __('After normalization, an empty entry was returned | После нормализации вернулась пустая запись | Після нормалізації повернувся порожній запис');
                        self::$messages[] = 'RAW: ' . print_r($raw, true);
                        return false;
                    }
                    continue;
                }

                $key = $make_key($item[Mik::F_LIST_IP], $item[Mik::F_LIST_ENA]);

                $current[$list][$key] = $item;
            }
            if (!empty($current[$list])) {
                ksort($current[$list]);
            }
        }

        
        
        /**
         * 3. SCOPED SYNC PER LIST
         */
        
        $count_completed = 0;
        
        foreach ($desired as $list => $desired_items) {

            $current_items = $current[$list] ?? [];

            $to_del = array_diff_key($current_items, $desired_items);
            $to_add = array_diff_key($desired_items, $current_items);

//            MsgQueue::msg(MsgType::SUCCESS, '<pre>' . print_r([$to_add, $to_del], true) . '</pre>');
            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('Таблица %10s', $list) . ' ' . __('в _базе_ содержит %4s записей', count($desired_items))));
            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('Таблица %10s', $list) . ' ' . __('на устр. содержит %4s записей', count($current_items))));
            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('План добавления %4d записей', count($to_add))));
            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('План ..удаления %4d записей', count($to_del))));
            
            
            
            /**
             * DELETE
             */
            $count_delete = 0;
            foreach ($to_del as $item) {
                $ok = $this->remove_address_list_item(
                        list: $item[Mik::F_LIST_LIST],
                        id: $item[Mik::F_LIST_ID],
                        clear_cache: false
                );

                if ($ok) {
                    $count_delete++;
                } elseif ($stop_on_error) {
                    self::$messages[] = 'sync_address_list_scoped: ' . __('Error deleting entry | Ошибка удаления записи | Помилка видалення запису');
                    self::$messages[] = 'ITEM: ' . print_r($item, true);
                    if ($stop_on_error) {
                        return false;
                    }                    
                }
            }

            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('Удалено.. %4d записей', $count_delete)));
            
            /**
             * ADD
             */
            $count_added = 0;
            foreach ($to_add as $item) {

                $ok = $this->add_address_list_item(
                        list:   $item[Mik::F_LIST_LIST],
                        ip:     $item[Mik::F_LIST_IP],
                        ena:    $item[Mik::F_LIST_ENA],
                        descr:  $item[Mik::F_LIST_COMMENT] ?? '',
                        clear_cache: false
                );

                if ($ok) {
                    $count_added++;
                } elseif ($stop_on_error) {
                    self::$messages[] = 'sync_address_list_scoped: ' . __('Error adding entry | Ошибка добавления записи | Помилка додавання запису');
                    self::$messages[] = 'ITEM: ' . print_r($item, true);
                    if ($stop_on_error) {
                        return false;
                    }                    
                }
            }

            MsgQueue::msg(MsgType::SUCCESS, str_replace(' ', '&nbsp;', __('Добавлено %4d записей', $count_added)));
            
            /**
             * 4. FINAL CACHE INVALIDATION (safe)
             */
            $this->unset_address_list($list);
            
            $count_completed += ($count_added + $count_delete);
            
        }

        MsgQueue::msg(MsgType::SUCCESS, __('Результат операции') . ':');
        foreach ($desired as $list => $unused) {
            $this->ensureAddressList($list);
            if (count($desired[$list]) == count($this->address_list[$list])) {
                $msg_type = MsgType::SUCCESS;
            } else {
                $msg_type = MsgType::ERROR;
            }
            MsgQueue::msg($msg_type, str_replace(' ', '&nbsp;', __('Table | Таблица | Таблиця') . ' ' . $list . ' '
                    . __('on device contains %4s entries | на устройстве содержит %4s записей | на пристрої містить %4s записів', count($this->address_list[$list])) . ', ' 
                    . '(' . __('there should be %4s entries | должно быть %4s записей | має бути %4s записів', count($desired[$list])) . ')'));
        }
        
        return $count_completed;
    }    
    
    
    
    
    
}