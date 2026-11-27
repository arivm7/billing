<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TMikrotikDeviceIpAddress.php
 *  Path    : billing/core/TMikrotikDeviceIpAddress.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 27 Aug 2026 15:01:31
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of TMikrotikDeviceIpAddress.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */




namespace billing\core;

use billing\core\base\Controller;
use billing\core\base\Model;
use config\Mik;
use config\tables\TP;
use config\Icons;
use RouterOS\Client;
use RouterOS\Query;



trait TMikrotikDeviceIpAddress {
    

    
    /*
     * 
     * ========================================================================
     * Начало блока IP ADDRESSES
     * 
     */

    private ?array $ip_address = null;
    
    
    /**
     * Гарантировать, что $this->ip_address загружен и нормализован.
     * Логика:
     * если cache пуст → запрос в MikroTik
     *      normalize
     *      cache store
     * @return void
     */
    private function ensureIpAddress(): void
    {
        if ($this->ip_address !== null) {
            return;
        }

        try {

            $query = new Query('/ip/address/print');
            
            $raw = $this->client
                ->query($query)
                ->read();

            $this->ip_address = array_map(
                fn($row) => self::normalizeIpAddressRow($row),
                $raw
            );
        
        } catch (\Throwable $e) {
            $this->arp = null;
            self::$messages[] = 'ensureArp: ' . __('IP ADDRESS request error | Ошибка получения IP ADDRESS таблицы | Помилка отримання IP ADDRESS таблиці');
            self::$messages[] = $e->getMessage();
        }
    }
    
    
    
    /**
     * Возвращает статистику
     *   Например
     *   [
     *       Mik::F_STAT_TOTAL      => 100,
     *       Mik::F_STAT_ENABLED    => 95,
     *       Mik::F_STAT_DISABLED   => 5,
     *       Mik::F_STAT_DYNAMIC    => 10,
     *       Mik::F_STAT_INVALID    => 1,
     *       Mik::F_STAT_INTERFACES => [
     *           'bridge' => 40,
     *           'vlan10' => 20,
     *           'vlan20' => 40
     *       ]
     *   ]
     * @return array
     */
    public function get_ip_address_stat(): array
    {
        $this->ensureIpAddress();

        $stat = [
            Mik::F_STAT_TOTAL    => 0,
            Mik::F_STAT_ENABLED  => 0,
            Mik::F_STAT_DISABLED => 0,
            Mik::F_STAT_DYNAMIC  => 0,
            Mik::F_STAT_INVALID  => 0,
            Mik::F_STAT_INTERFACES => [],
        ];

        foreach ($this->ip_address as $item) {

            $stat[Mik::F_STAT_TOTAL]++;

            if ($item[Mik::F_ADDR_DISABLED]) {
                $stat[Mik::F_STAT_DISABLED]++;
            } else {
                $stat[Mik::F_STAT_ENABLED]++;
            }

            if (!empty($item[Mik::F_ADDR_DYNAMIC])) {
                $stat[Mik::F_STAT_DYNAMIC]++;
            }

            if (!empty($item[Mik::F_ADDR_INVALID])) {
                $stat[Mik::F_STAT_INVALID]++;
            }

            $if = $item[Mik::F_ADDR_INTERFACE] ?? 'unknown';

            $stat[Mik::F_STAT_INTERFACES][$if] =
                ($stat[Mik::F_STAT_INTERFACES][$if] ?? 0) + 1;
        }

        return $stat;
    }
    


    
    /**
     * Валидация состояния одной записи, НЕ структуры
     * 
     * Возвращает:
     *   true → валидна
     *   false → невалидна
     *   null → “неопределённое состояние / недостаточно данных”
     * Что обычно проверяется:
     * INVALID:
     *   нет address
     *   нет ip
     *   malformed prefix
     *   empty interface
     * DISABLED:
     *   disabled = true -- считать НЕ валидным
     */
    public function validate_address_item(array $item): ?bool
    {
        // обязательные поля отсутствуют
        if (
            !isset($item[Mik::F_ADDR_ADDRESS]) ||
            !isset($item[Mik::F_ADDR_INTERFACE])
        ) {
            return null;
        }

        // пустые значения
        if (
            empty($item[Mik::F_ADDR_ADDRESS]) ||
            empty($item[Mik::F_ADDR_INTERFACE])
        ) {
            return false;
        }

        // MikroTik пометил запись как invalid
        if (!empty($item[Mik::F_ADDR_INVALID])) {
            return false;
        }

        // отключённый адрес считаем невалидным
        if (!empty($item[Mik::F_ADDR_DISABLED])) {
            return false;
        }

        $address = trim((string)$item[Mik::F_ADDR_ADDRESS]);

        // должен быть адрес либо сеть
        if (!validate_ip($address) && !is_ip_net($address)) {
            return false;
        }

        // если есть выделенный IP — проверяем его
//        if (
//            isset($item[Mik::F_ADDR_IP]) &&
//            !empty($item[Mik::F_ADDR_IP]) &&
//            !validate_ip($item[Mik::F_ADDR_IP])
//        ) {
//            return false;
//        }

        // проверяем префикс
        if (isset($item[Mik::F_ADDR_PREFIX])) {

            if (!is_numeric($item[Mik::F_ADDR_PREFIX])) {
                return false;
            }

            $prefix = (int)$item[Mik::F_ADDR_PREFIX];

            $is_ipv6 =
                isset($item[Mik::F_ADDR_IP]) &&
                strpos((string)$item[Mik::F_ADDR_IP], ':') !== false;

            if ($is_ipv6) {
                if ($prefix < 0 || $prefix > 128) {
                    return false;
                }
            } else {
                if ($prefix < 0 || $prefix > 32) {
                    return false;
                }
            }
        }

        return true;
    }
    


    public static function normalizeIpAddressRow(?array $item): ?array
    {
        if (empty($item) || !is_array($item)) {
            return null;
        }

        $address = trim((string)($item[Mik::F_ADDR_ADDRESS] ?? ''));
        $ip      = null;
        $prefix  = null;

        if (!empty($address) && str_contains($address, '/')) {

            [$ip, $prefix] = explode('/', $address, 2);

            $ip = trim($ip);

            if (!is_numeric($prefix)) {
                $prefix = null;
            } else {
                $prefix = (int)$prefix;
            }
        } else {
            $ip = $address;
        }

        return [
            Mik::F_ADDR_ID => $item[Mik::F_ADDR_ID] ?? null,
            Mik::F_ADDR_ADDRESS => $address,
            Mik::F_ADDR_IP => $ip,
            Mik::F_ADDR_PREFIX => $prefix,
            Mik::F_ADDR_NETWORK => $item[Mik::F_ADDR_NETWORK] ?? null,
            Mik::F_ADDR_INTERFACE => trim((string)($item[Mik::F_ADDR_INTERFACE] ?? '')),
            Mik::F_ADDR_COMMENT => trim((string)($item[Mik::F_ADDR_COMMENT] ?? '')),
            Mik::F_ADDR_DISABLED => mikBool($item[Mik::F_ADDR_DISABLED] ?? false),
            Mik::F_ADDR_ENA =>  !mikBool($item[Mik::F_ADDR_DISABLED] ?? false),
            Mik::F_ADDR_DYNAMIC => mikBool($item[Mik::F_ADDR_DYNAMIC] ?? false),
            Mik::F_ADDR_INVALID => mikBool($item[Mik::F_ADDR_INVALID] ?? false),
        ];
    }

    
    
    /**
     * Получить список IP-адресов, удовлетворяющих заданным условиям.
     *
     * Все параметры являются необязательными.
     * Если параметр не указан (null), соответствующий фильтр не применяется.
     *
     * Условия поиска:
     *   - id        : точное совпадение внутреннего ID MikroTik
     *   - address   : точное совпадение адреса с префиксом
     *                 (например: 10.10.10.1/24)
     *   - ip        : точное совпадение IP-адреса
     *   - network   : точное совпадение адреса сети
     *   - interface : точное совпадение имени интерфейса
     *   - ena       : состояние записи (true = включена)
     *   - dynamic   : признак динамической записи
     *   - invalid   : признак невалидной записи
     *   - descr     : комментарий начинается с указанной строки
     *                 (без учёта регистра)
     *
     * Возвращает массив нормализованных записей.
     *
     * @return array<int,array>
     */
    public function get_ip_address_items(
        ?string $id = null,
        ?string $address = null,
        ?string $ip = null,
        ?string $network = null,
        ?string $interface = null,
        int|bool|null $ena = null,
        int|bool|null $dynamic = null,
        int|bool|null $invalid = null,
        ?string $descr = null
    ): array
    {
        $this->ensureIpAddress();

        /**
         * коментарий приведённый к одному регистру
         */
        $descr_lc = $descr !== null
            ? mb_strtolower($descr)
            : null;
        
        $result = [];
        foreach ($this->ip_address as $item) {

            if ($id !== null
                && ($item[Mik::F_ADDR_ID] ?? null) !== $id) {
                continue;
            }

            if ($address !== null
                && ($item[Mik::F_ADDR_ADDRESS] ?? null) !== $address) {
                continue;
            }

            if ($ip !== null
                && ($item[Mik::F_ADDR_IP] ?? null) !== $ip) {
                continue;
            }

            if ($network !== null
                && ($item[Mik::F_ADDR_NETWORK] ?? null) !== $network) {
                continue;
            }

            if ($interface !== null
                && ($item[Mik::F_ADDR_INTERFACE] ?? null) !== $interface) {
                continue;
            }

            if ($ena !== null 
                && (bool)$item[Mik::F_ADDR_ENA] !== (bool)$ena) {
                continue;
            }

            if ($dynamic !== null
                && (bool)$dynamic !== (bool)($item[Mik::F_ADDR_DYNAMIC] ?? false)) {
                continue;
            }

            if ($invalid !== null
                && (bool)$invalid !== (bool)($item[Mik::F_ADDR_INVALID] ?? false)) {
                continue;
            }

            if ($descr !== null) {
                $comment = mb_strtolower((string)($item[Mik::F_ADDR_COMMENT] ?? ''));
                if (!str_starts_with($comment, $descr_lc)) {
                    continue;
                }
            }

            $result[] = $item;
        }

        return $result;
    }

    

    /**
     * Проверка корректности установленных фильтров IP-адресов.
     *
     * Выполняет валидацию значений, используемых при фильтрации
     * списка адресов MikroTik.
     *
     * Проверяются:
     *   - IP-адреса;
     *   - адреса с префиксом (CIDR);
     *   - адреса сетей;
     *   - булевы параметры;
     *   - прочие поля фильтра, имеющие ограничения формата.
     *
     * В случае ошибки добавляет описание в self::$errors.
     *
     * @return bool
     *   true  - все фильтры корректны;
     *   false - обнаружены ошибки в параметрах фильтрации.
     */
    public function validate_filter_address(array $search): bool
    {
        $allowed = [
            Mik::F_ADDR_ID,
            Mik::F_ADDR_ADDRESS,
            Mik::F_ADDR_IP,
            Mik::F_ADDR_NETWORK,
            Mik::F_ADDR_INTERFACE,
            Mik::F_ADDR_ENA,
            Mik::F_ADDR_DYNAMIC,
            Mik::F_ADDR_INVALID,
            Mik::F_ADDR_COMMENT,
        ];

        foreach ($search as $field => $value) {

            if (!in_array($field, $allowed, true)) {
                throw new \Exception("validate_filter_ip_address: ".__('unsupported field | неподдерживаемое поле | непідтримуване поле')." '{$field}'");
            }

            switch ($field) {

                case Mik::F_ADDR_ID:

                    if (!is_string($value) || trim($value) === '') {
                        self::$errors[] = "validate_filter_ip_address: " . __('invalid id | недействительный id | недійсний id');
                        return false;
                    }
                    break;

                case Mik::F_ADDR_ADDRESS:

                    if (!is_string($value) || !is_ip_net($value)) {
                        self::$errors[] = "validate_filter_ip_address: ".__('invalid address | недействительный адрес | недійсна адреса')." '{$value}'";
                        return false;
                    }
                    break;

                case Mik::F_ADDR_IP:
                case Mik::F_ADDR_NETWORK:

                    if (!is_string($value) || !validate_ip($value)) {
                        self::$errors[] = "validate_filter_ip_address: ".__('invalid ip | неверный IP-адрес | недійсний ip')." '{$value}'";
                        return false;
                    }
                    break;

                case Mik::F_ADDR_INTERFACE:
                case Mik::F_ADDR_COMMENT:

                    if (!is_string($value)) {
                        self::$errors[] = "validate_filter_ip_address: ".__('invalid string field | недопустимое строковое поле | недійсне поле рядка')." '{$field}'";
                        return false;
                    }
                    break;

                case Mik::F_ADDR_ENA:
                case Mik::F_ADDR_DYNAMIC:
                case Mik::F_ADDR_INVALID:

                    if (
                        !is_bool($value) &&
                        !in_array($value, [0, 1], true)
                    ) {
                        self::$errors[] = "validate_filter_ip_address: ".__('invalid boolean field | недопустимое логическое поле | недійсне логічне поле')." '{$field}'";
                        return false;
                    }
                    break;
            }
        }

        return true;
    }

    
    
    /**
     * Поиск IP-адресов по ассоциативному массиву критериев.
     *
     * Поддерживаемые ключи:
     *
     *   Mik::F_ADDR_ID
     *   Mik::F_ADDR_ADDRESS
     *   Mik::F_ADDR_IP
     *   Mik::F_ADDR_NETWORK
     *   Mik::F_ADDR_INTERFACE
     *   Mik::F_ADDR_ENA
     *   Mik::F_ADDR_DYNAMIC
     *   Mik::F_ADDR_INVALID
     *   Mik::F_ADDR_COMMENT
     *
     * Для поля Mik::F_ADDR_COMMENT выполняется поиск по началу строки
     * без учёта регистра.
     *
     * Все условия объединяются по логике AND.
     *
     * Пример:
     *
     * <code>
     * $items = $mik->find_address_items([
     *     Mik::F_ADDR_INTERFACE => 'bridge',
     *     Mik::F_ADDR_ENA       => true,
     * ]);
     * </code>
     *
     * @param array $search Критерии поиска.
     *
     * @return array|false
     *   Массив найденных записей 
     *   либо false, если ошибка параметров.
     */
    public function find_ip_address_items(array $search): array|false
    {
        $search = remove_null_fields($search);
        
        if (!$this->validate_filter_address($search)) {
            return false;
        }
        $result = $this->get_ip_address_items(
            id        : $search[Mik::F_ADDR_ID] ?? null,
            address   : $search[Mik::F_ADDR_ADDRESS] ?? null,
            ip        : $search[Mik::F_ADDR_IP] ?? null,
            network   : $search[Mik::F_ADDR_NETWORK] ?? null,
            interface : $search[Mik::F_ADDR_INTERFACE] ?? null,
            ena       : $search[Mik::F_ADDR_ENA] ?? null,
            dynamic   : $search[Mik::F_ADDR_DYNAMIC] ?? null,
            invalid   : $search[Mik::F_ADDR_INVALID] ?? null,
            descr     : $search[Mik::F_ADDR_COMMENT] ?? null,
        );
        return $result;
    }
    
    
    
    /**
     * Получить запись IP-адреса по внутреннему идентификатору MikroTik.
     *
     * @param string $id
     *   Внутренний идентификатор записи (.id).
     *
     * @return array|null
     *   Нормализованная запись IP-адреса или null,
     *   если запись не найдена.
     */
    public function get_ip_address_item(string $id): array|null {
        return $this->find_ip_address_items([Mik::F_ADDR_ID => $id])[0] ?? null;
    }

    
    
    /**
     * Проверяет наличие IP-адреса в списке адресов MikroTik.
     *
     * Поиск выполняется по нормализованному кэшу адресов,
     * загружаемому методом ensureAddress().
     *
     * Дополнительно может выполняться фильтрация по интерфейсу
     * и состоянию записи (включена/отключена).
     *
     * @param string|null $ip
     *   Проверяемый IP-адрес.
     *
     * @param string|null $interface
     *   Имя интерфейса. Если указано, поиск выполняется только
     *   среди адресов данного интерфейса.
     *
     * @param int|bool|null $ena
     *   Состояние записи:
     *     true  - только включённые адреса;
     *     false - только отключённые адреса;
     *     null  - не учитывать состояние.
     *
     * @return bool|null
     *   true  - адрес найден;
     *   false - адрес не найден;
     *   null  - ошибка входных параметров.
     */    
    public function in_ip_address_item(
        ?string $ip,
        ?string $interface = null,
        int|bool|null $ena = null): ?bool
    {
        if (!validate_ip($ip)) {
            self::$errors[] = 'in_address_item: ' . __('invalid ip address | неверный IP-адрес | недійсна IP-адреса');
            return null;
        }

        $this->ensureIpAddress();

        foreach ($this->ip_address as $item) {

            if (($item[Mik::F_ADDR_IP] ?? null) !== $ip) {
                continue;
            }

            if ($interface !== null && ($item[Mik::F_ADDR_INTERFACE] ?? null) !== $interface) { 
                continue;
            }

            if ($ena !== null && (bool)($item[Mik::F_ADDR_ENA]) !== (bool)$ena) {
                continue;
            }
            return true;
        }
        return false;
    }

    

    /**
     * Проверяет, является ли запись IP-адреса активной.
     *
     * Активной считается запись, которая:
     *   - включена (ENA=true);
     *   - не помечена как INVALID.
     *
     * @param array $item
     *   Нормализованная запись IP-адреса.
     *
     * @return bool
     */
    public static function is_ip_address_active(array $item): bool {
        return $item[Mik::F_ADDR_ENA] && !$item[Mik::F_ADDR_INVALID];
    }
    
    
    
    /**
     * Удаляет запись IP-адреса из устройства MikroTik.
     *
     * Для удаления используется внутренний идентификатор записи (.id).
     *
     * После успешного удаления:
     *   - при $clear_cache = true локальный кэш адресов сбрасывается;
     *   - при $clear_cache = false запись удаляется только из локального кэша.
     *
     * @param string $id
     *   Внутренний идентификатор записи MikroTik (.id).
     *
     * @param bool $clear_cache
     *   Сбрасывать ли весь локальный кэш после удаления.
     *
     * @return bool|null
     *   true  - запись успешно удалена;
     *   false - ошибка удаления, запись не найдена или
     *           запрещено удаление последнего активного адреса;
     *   null  - ошибка взаимодействия с устройством.
     */
    public function remove_ip_address_item(string $id, bool $clear_cache = true): bool|null
    {
        if (empty($id)) {
            self::$messages[] = 'remove_ip_address_item: ' . __('empty id | пустой ID | порожній ID');
            return false;
        }
        
        $this->ensureIpAddress();
        
        $remove_item = $this->get_ip_address_item($id);
        
        if (empty($remove_item)) {
            self::$messages[] = 'remove_ip_address_item: ' . __('There is no record with the specified id | Записи с указанным id нет | Записи із зазначеним id немає');
            return false;
        }
        
        if (self::is_ip_address_active($remove_item)) {
            /**
             * Количество активных ip адресов
             */
            $count_ena = 0;
            foreach ($this->ip_address as $item) {
                if (self::is_ip_address_active($item)) { $count_ena++; }
            }

            /**
             * Нельзя удалять единственный активный IP-адрес.
             */
            if ($count_ena <= 1) {
                self::$messages[] = 'remove_ip_address_item: ' . __('You cannot delete the only active IP address | Нельзя удалять единственный активный ip адрес | Не можна видаляти єдину активну ip адресу');
                return false;
            }
        }
        
        try {

            $query = (new Query('/ip/address/remove'))
                ->equal('numbers', $id);
            $response = $this->client
                ->query($query)
                ->read();
            
            $parsed = self::parse_response($response);

            if ($parsed[self::F_PARSE_SUCCESS]) {

                if ($clear_cache) {
                    $this->ip_address = null;
                } else {
                    if ($this->ip_address !== null) {
                        foreach ($this->ip_address as $k => $row) {
                            if (($row[Mik::F_ADDR_ID] ?? null) === $id) {
                                unset($this->ip_address[$k]);
                                break;
                            }
                        }
                    }
                }
                return true;
            }

            self::$messages[] = 'remove_ip_address_item: ' . __('Error deleting record | Ошибка удаления записи | Помилка видалення запису');
            self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
            self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');
            return false;

        } catch (\Throwable $e) {
            self::$messages[] = 'remove_ip_address_item: ' . __('Device operation error | Ошибка операции с устройством | Помилка операції з пристроєм');
            self::$messages[] = 'id: ' . $id;
            self::$messages[] = $e->getMessage();
            return null;
        }
    }        

    

    /**
     * Поиск интерфейсного IP-адреса по произвольному IP из сети.
     *
     * На вход получает IP-адрес, например:
     *   10.10.10.5
     *
     * Возвращает запись из списка /ip/address, сеть которой
     * содержит указанный IP.
     *
     * Например, для записи:
     *   10.10.10.1/24
     *
     * будут найдены адреса:
     *   10.10.10.1
     *   10.10.10.5
     *   10.10.10.254
     *
     * @param string $ip
     *
     * @return array|null
     *   Найденная запись или null.
     */
    public function find_ip_address_by_ip(string $ip): ?array
    {
        if (!validate_ip($ip)) {
            self::$errors[] = 'find_ip_address_by_ip: ' . __('invalid ip address | неверный IP-адрес | недійсна IP-адреса');
            return null;
        }

        $this->ensureIpAddress();

        $ip_long = ip2long($ip);

        foreach ($this->ip_address as $item) {

            $network = $item[Mik::F_ADDR_NETWORK] ?? null;
            $prefix  = $item[Mik::F_ADDR_PREFIX] ?? null;

            if (
                !validate_ip($network) ||
                !is_numeric($prefix)
            ) {
                // continue;
                throw new \Exception('find_ip_address_by_ip: ' . __('Cache structure violation | Нарушение структуры кэша | Порушення структури кешу') . '<pre>' . print_r($item, true) . '</pre>');
            }

            $mask = -1 << (32 - (int)$prefix);

            if (
                ($ip_long & $mask) ===
                (ip2long($network) & $mask)
            ) {
                return $item;
            }
        }

        return null;
    }
    
    public function resolve_interface_by_ip(string $ip): ?string
    {
        throw new \Exception('Не написана');
    }
    
    
    
    /**
     * Проверка существования сети
     */
    public function in_address_network(string $network): bool
    {
        throw new \Exception('Не написана');
    }
    
    
    /*
     * 
     * Конец блока IP ADDRESSES
     * ========================================================================
     * 
     */
    
    
    
    
    
}