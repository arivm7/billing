<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TMikrotikDeviceARP.php
 *  Path    : billing/core/TMikrotikDeviceARP.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 27 Aug 2026 15:15:02
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of TMikrotikDeviceARP.php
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



trait TMikrotikDeviceARP {
    
    
    
    private ?array $arp = null;
    
    
    
    /**
     * 
     * ========================================================================
     * Начало блока ARP
     * 
     */

    
    
    public static function normalize_arp_row(?array $item): ?array
    {
        
        if (empty($item)) { return null; }

        return [
            
            Mik::F_ARP_ID        =>               $item[Mik::F_ARP_ID],             // *AB
            Mik::F_ARP_IP        =>               $item[Mik::F_ARP_IP],             // 192.168.77.252
            Mik::F_ARP_MAC       => normalize_mac($item[Mik::F_ARP_MAC] ?? ''),     // CC:D3:C1:E6:7A:29
            Mik::F_ARP_COMMENT   =>          trim($item[Mik::F_ARP_COMMENT] ?? ''), // Текст
            Mik::F_ARP_INTERFACE =>               $item[Mik::F_ARP_INTERFACE],      // bridge
            Mik::F_ARP_DYNAMIC   =>       mikBool($item[Mik::F_ARP_DYNAMIC]),       // =no  D - DYNAMIC
            Mik::F_ARP_DISABLED  =>       mikBool($item[Mik::F_ARP_DISABLED]),      // =no  X - DISABLED
            Mik::F_ARP_PUBLISHED =>       mikBool($item[Mik::F_ARP_PUBLISHED]),     // =no  P - PUBLISHED
            Mik::F_ARP_COMPLETE  =>       mikBool($item[Mik::F_ARP_COMPLETE]),      // =yes C - COMPLETE
            Mik::F_ARP_DHCP      =>       mikBool($item[Mik::F_ARP_DHCP] ?? ''),    // =yes H - DHCP
            Mik::F_ARP_INVALID   =>       mikBool($item[Mik::F_ARP_INVALID]),       // =no  I - INVALID
            Mik::F_ARP_STATUS    =>               $item[Mik::F_ARP_STATUS] ?? '',   // ="failed", "permanent", "reachable", "stale"
            Mik::F_ARP_VRF       =>               $item[Mik::F_ARP_VRF] ?? '',      // =main
            Mik::F_ARP_ENA       =>      !mikBool($item[Mik::F_ARP_DISABLED]),      // поле для нормализованной записи
        ];
    }    
    
    
    /**
     * Загружает полный ARP-кэш с устройства при первом обращении.
     * При ошибке сохраняет сообщение в лог и устанавливает кэш в null.
     * @return void
     */
    private function ensure_arp(): void
    {
        if ($this->arp !== null) {
            return;
        }

        try {

            $query = new Query('/ip/arp/print');
            $raw = $this->client->query($query)->read();
//            debug($raw, '$raw');
            
            $this->arp = array_values(
                array_filter(
                    array_map(
                        fn($row) => self::normalize_arp_row($row),
                        $raw
                    ),
                    fn($row) => is_array($row)
                )
            );
//            debug($this->arp, '$this->arp');
            
        } catch (\Throwable $e) {
            $this->arp = null;
            self::$messages[] = 'ensure_arp: ' . __('ARP request error | Ошибка получения ARP-таблицы | Помилка отримання ARP-таблиці');
            self::$messages[] = $e->getMessage();
        }
    }



    /**
     * Нормализует запись ARP-кэша MikroTik.
     *
     * .id, address -- обязательное поле.
     * Если ROS 6, то status = null,
     * ena  = !disabled,
     * MAC в верхний регистр,
     * comment, interface, vrf  -- пустая строка, а не null.
     * 
     * Возвращает:
     * [
     *     '.id'       => '*123',
     *     'ip'        => '10.1.1.1',
     *     'mac'       => 'AA:BB:CC:DD:EE:FF',
     *     'interface' => 'bridge-lan',
     *     'ena'       => true,
     *     'dynamic'   => false,
     *     'comment'   => '',
     *     'complete'  => true,
     *     'dhcp'      => false,
     *     'invalid'   => false,
     *     'status'    => 'reachable'
     * ]
     *
     * @param array $item Сырая запись RouterOS
     * @return array|null
     */
    public static function normalizeArpRow(array $item): ?array
    {
        if (!isset($item[Mik::F_ARP_ID])) {
            return null;
        }

        if (!isset($item[Mik::F_ARP_IP])) {
            return null;
        }

        return [
            Mik::F_ARP_ID        => trim((string)$item[Mik::F_ARP_ID]),
            Mik::F_ARP_IP        => trim((string)($item[Mik::F_ARP_IP] ?? '')),
            Mik::F_ARP_MAC       => strtoupper(trim((string)($item[Mik::F_ARP_MAC] ?? ''))),
            Mik::F_ARP_INTERFACE => trim((string)($item[Mik::F_ARP_INTERFACE] ?? '')),
            Mik::F_ARP_COMMENT   => trim((string)($item[Mik::F_ARP_COMMENT] ?? '')),
            Mik::F_ARP_DYNAMIC   => mikBool($item[Mik::F_ARP_DYNAMIC] ?? false),
            Mik::F_ARP_COMPLETE  => mikBool($item[Mik::F_ARP_COMPLETE] ?? false),
            Mik::F_ARP_DHCP      => mikBool($item[Mik::F_ARP_DHCP] ?? false),
            Mik::F_ARP_INVALID   => mikBool($item[Mik::F_ARP_INVALID] ?? false),
            Mik::F_ARP_PUBLISHED => mikBool($item[Mik::F_ARP_PUBLISHED] ?? false),
            Mik::F_ARP_DISABLED  => mikBool($item[Mik::F_ARP_DISABLED] ?? false),
            Mik::F_ARP_ENA       => !mikBool($item[Mik::F_ARP_DISABLED] ?? false),
            Mik::F_ARP_STATUS    => isset($item[Mik::F_ARP_STATUS]) ? trim((string)$item[Mik::F_ARP_STATUS]) : null,
            Mik::F_ARP_VRF       => trim((string)($item[Mik::F_ARP_VRF] ?? '')
            ),
        ];
    }



    /**
     * Возвращает список ARP-записей по заданным фильтрам.
     *
     * Все фильтры работают по точному совпадению,
     * кроме $descr, который проверяется как префикс комментария.
     *
     * Если фильтры не заданы — возвращается весь ARP-кэш.
     *
     * @param string|null $id
     * @param string|null $ip
     * @param string|null $mac
     * @param string|null $interface
     * @param int|bool|null $ena
     * @param int|bool|null $dynamic
     * @param int|bool|null $complete
     * @param int|bool|null $dhcp
     * @param int|bool|null $invalid
     * @param string|null $descr
     * @return array
     */
    public function get_arp_items(
        ?string $id = null,
        ?string $ip = null,
        ?string $mac = null,
        ?string $interface = null,
        int|bool|null $ena = null,
        int|bool|null $dynamic = null,
        int|bool|null $complete = null,
        int|bool|null $dhcp = null,
        int|bool|null $invalid = null,
        ?string $descr = null): array
    {
        $this->ensure_arp();

        if ($this->arp === null) {
            return [];
        }

        if (
            $id === null
            && $ip === null
            && $mac === null
            && $interface === null
            && $ena === null
            && $dynamic === null
            && $complete === null
            && $dhcp === null
            && $invalid === null
            && $descr === null
        ) {
            return $this->arp;
        }

        if ($id !== null) { $id = trim($id); }
        if ($ip !== null) { $ip = trim($ip); }
        if ($mac !== null) { $mac = strtoupper(trim($mac)); }
        if ($interface !== null) { $interface = trim($interface); }
        if ($descr !== null) { $descr = trim($descr); }
        if ($ena !== null) { $ena = (bool)$ena; }
        if ($dynamic !== null) { $dynamic = (bool)$dynamic; }
        if ($complete !== null) { $complete = (bool)$complete; }
        if ($dhcp !== null) { $dhcp = (bool)$dhcp; }
        if ($invalid !== null) { $invalid = (bool)$invalid; }

        $result = [];

        foreach ($this->arp as $rec) {

            $item = self::normalizeArpRow($rec);

            if ($item === null) { continue; }
            if ($id !== null && $item[Mik::F_ARP_ID] !== $id) { continue; }
            if ($ip !== null && $item[Mik::F_ARP_IP] !== $ip) { continue; }
            if ($mac !== null && $item[Mik::F_ARP_MAC] !== $mac) { continue; }
            if ($interface !== null && $item[Mik::F_ARP_INTERFACE] !== $interface) { continue; }
            if ($ena !== null && $item[Mik::F_ARP_ENA] !== $ena) { continue; }
            if ($dynamic !== null && $item[Mik::F_ARP_DYNAMIC] !== $dynamic) { continue; }
            if ($complete !== null && $item[Mik::F_ARP_COMPLETE] !== $complete) { continue; }
            if ($dhcp !== null && $item[Mik::F_ARP_DHCP] !== $dhcp) { continue; }
            if ($invalid !== null && $item[Mik::F_ARP_INVALID] !== $invalid) { continue; }

            if ($descr !== null) {
                $comment = $item[Mik::F_ARP_COMMENT] ?? '';
                if (!str_starts_with($comment, $descr)) { continue; }
            }

            $result[] = $item;
        }

        return $result;
    }



    /**
     * Унифицированный поиск ARP-записей.
     *
     * Поддерживаемые поля:
     *     Mik::F_ARP_ID
     *     Mik::F_ARP_IP // ARP работает только с IP-адресами, без сетей.
     *     Mik::F_ARP_MAC
     *     Mik::F_ARP_COMMENT // поиск по префиксу
     *     Mik::F_ARP_INTERFACE
     *     Mik::F_ARP_DYNAMIC
     *     Mik::F_ARP_ENA
     *     Mik::F_ARP_COMPLETE
     *     Mik::F_ARP_DHCP
     *     Mik::F_ARP_INVALID
     *
     * @param array $search
     * @return array|false
     * false — ошибка параметров или внутренняя ошибка
     * []    — ничего не найдено
     */
    public function find_arp_items(
        array $search
    ): array|false
    {
        if ($search === []) {
            self::$messages[] = 'find_arp_items: ' . __('Search parameters not specified | Не указаны параметры поиска | Не вказані параметри пошуку');
            return false;
        }

        if (
            isset($search[Mik::F_ARP_IP])
            && !is_empty($search[Mik::F_ARP_IP])
            && !validate_ip($search[Mik::F_ARP_IP])
        ) {
            self::$messages[] = 'find_arp_items: ' . __('Invalid IP format | Неверный формат IP | Недійсний формат IP') . ': ' . $search[Mik::F_ARP_IP];
            return false;
        }

        return $this->get_arp_items(
            id:        $search[Mik::F_ARP_ID]        ?? null,
            ip:        $search[Mik::F_ARP_IP]        ?? null,
            mac:       $search[Mik::F_ARP_MAC]       ?? null,
            interface: $search[Mik::F_ARP_INTERFACE] ?? null,
            ena:       $search[Mik::F_ARP_ENA]       ?? null,
            dynamic:   $search[Mik::F_ARP_DYNAMIC]   ?? null,
            complete:  $search[Mik::F_ARP_COMPLETE]  ?? null,
            dhcp:      $search[Mik::F_ARP_DHCP]      ?? null,
            invalid:   $search[Mik::F_ARP_INVALID]   ?? null,
            descr:     $search[Mik::F_ARP_COMMENT]   ?? null
        );

    }
    
    
    
    /**
     * Проверка существования ARP-записи.
     *
     * Все указанные параметры участвуют в поиске.
     * Если параметр равен null — он не участвует в фильтрации.
     *
     * @param string|null $ip
     * @param string|null $mac
     * @param string|null $interface
     * @param int|bool|null $ena
     * @return bool|null
     * true  -- запись найдена
     * false -- запись не найдена
     * null  -- ошибка параметров
     */
    public function in_arp_item(
        ?string $ip = null,
        ?string $mac = null,
        ?string $interface = null,
        int|bool|null $ena = null
    ): bool|null
    {
        if ($ip !== null) {
            $ip = trim($ip);
            if ($ip === '') { $ip = null; }
        }

        if ($mac !== null) {
            $mac = trim($mac);
            if ($mac === '') { $mac = null; }
        }

        if ($interface !== null) {
            $interface = trim($interface);
            if ($interface === '') { $interface = null; }
        }        
        
        
        if (
            $ip === null && $mac === null
            && $interface === null && $ena === null
        ) {
            self::$messages[] = 'in_arp_item: ' . __('Search parameters not specified');
            return null;
        }

        if ($ip === null && $mac === null) {
            self::$messages[] = 'in_arp_item: ' . __('IP or MAC required | Требуется IP или MAC | Потрібен IP або MAC');
            return null;
        }

        if ($ip !== null && !validate_ip($ip)) {
            self::$messages[] = 'in_arp_item: ' . __('Incorrect IP address | Не верный IP-адрес | Не вірна IP-адреса');
            return null;
        }

        if ($mac !== null && !validate_mac($mac)) {
            self::$messages[] = 'in_arp_item: ' . __('Incorrect MAC address | Не верный MAC-адрес | Не вірна MAC-адреса');
            return null;
        }        

        return count(
            $this->get_arp_items(
                ip:        $ip,
                mac:       $mac,
                interface: $interface,
                ena:       $ena)) > 0;
    }
    


    /**
     * Удаляет ARP-запись по id.
     *
     * При успешном удалении:
     * - если $clear_cache=true, ARP-кэш инвалидируется полностью;
     * - если $clear_cache=false, запись удаляется из локального кэша.
     *
     * @param string $id
     * @param bool $clear_cache
     * @return bool
     * true  — запись успешно удалена
     * false — ошибка удаления или некорректные параметры
     */
    public function remove_arp_item(string $id, bool $clear_cache = false): bool
    {
        $id = trim($id);

        if ($id === '') {
            self::$messages[] = 'remove_arp_item: ' . __('record id not specified | id записи не указан | id запису не вказано');
            return false;
        }

        $this->ensure_arp();

        try {

            $query = (new Query('/ip/arp/remove'))
                ->equal('numbers', $id);
            $response = $this->client
                ->query($query)
                ->read();
            
            $parsed = self::parse_response($response);
            if ($parsed[self::F_PARSE_SUCCESS]) {
                if ($clear_cache) {
                    $this->arp = null;
                } else {
                    if ($this->arp !== null) {
                        foreach ($this->arp as $k => $row) {
                            if (($row[Mik::F_ARP_ID] ?? null) === $id) {
                                unset($this->arp[$k]);
                                break;
                            }
                        }
                    }
                }
                return true;
            }

            self::$messages[] = 'remove_arp_item: ' . __('Error deleting record | Ошибка удаления записи | Помилка видалення запису');
            self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
            self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');
            return false;

        } catch (\Throwable $e) {
            self::$messages[] = 'remove_arp_item: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = 'id: ' . $id;
            self::$messages[] = $e->getMessage();
            return false;
        }
    }



    /**
     * Удаление ARP-записей по фильтру.
     *
     * Поддерживаются те же поля поиска, что и в find_arp_items().
     *
     * @param array $search
     * @param bool $stop_on_error
     * @return int|false
     * false — ошибка поиска или прерывание по ошибке удаления
     * 0     — записи не найдены
     * >0    — количество успешно удалённых записей
     */
    public function remove_arp_items(
        array $search,
        bool $stop_on_error = false
    ): int|false
    {
        $items = $this->find_arp_items($search);

        if ($items === false) { return false; }

        if ($items === []) {
            self::$messages[] = 'remove_arp_items: ' . __('No matching items | Нет подходящих записей | Немає відповідних записів');
            return 0;
        }

        $removed = 0;

        foreach ($items as $item) {

            $id = $item[Mik::F_ARP_ID] ?? null;

            if ($id === null) {
                self::$messages[] = 'remove_arp_items: ' . __('Record id not found | Не найден id записи | Не знайдено id запису');
                self::$messages[] = print_r($item, true);
                if ($stop_on_error) { return false; }
                continue;
            }

            $ok = $this->remove_arp_item(
                id: $id,
                clear_cache: false
            );

            if ($ok) {
                $removed++;
                continue;
            }

            if ($stop_on_error) { return false; }
        }

        $this->arp = null;
        return $removed;
    }    
    
    

    /**
     * Статистика ARP-таблицы.
     *
     * Возвращает количество записей по различным признакам,
     * а также распределение по интерфейсам.
     *
     * [
     *     Mik::F_ARP_TOTAL     => 1000,
     *     Mik::F_ARP_DYNAMIC   => 950,
     *     Mik::F_ARP_ENABLED   => 955,
     *     Mik::F_ARP_DISABLED  => 5,
     *     Mik::F_ARP_PUBLISHED => 50,
     *     Mik::F_ARP_COMPLETE  => 500,
     *     Mik::F_ARP_DHCP      => 50,
     *     Mik::F_ARP_INVALID   => 5,
     *     Mik::F_ARP_INTERFACES => [
     *         'bridge-lan' => 500,
     *         'vlan10'     => 300,
     *         'ether1'     => 200,
     *     ]
     * ]
     *
     * @return array
     */
    public function get_arp_stat(): array
    {
        $this->ensure_arp();

        if (empty($this->arp)) {
            return [];
        }

        $result = [
            Mik::F_ARP_TOTAL     => 0,
            Mik::F_ARP_DYNAMIC   => 0,
            Mik::F_ARP_ENABLED   => 0,
            Mik::F_ARP_DISABLED  => 0,
            Mik::F_ARP_PUBLISHED => 0,
            Mik::F_ARP_COMPLETE  => 0,
            Mik::F_ARP_DHCP      => 0,
            Mik::F_ARP_INVALID   => 0,
            Mik::F_ARP_INTERFACES => [],
        ];

        foreach ($this->arp as $row) {

            $result[Mik::F_ARP_TOTAL]++;

            if (mikBool($row[Mik::F_ARP_DYNAMIC] ?? false)) {
                $result[Mik::F_ARP_DYNAMIC]++;
            }

            if (mikBool($row[Mik::F_ARP_DISABLED] ?? false)) {
                $result[Mik::F_ARP_DISABLED]++;
            } else {
                $result[Mik::F_ARP_ENABLED]++;
            }

            if (mikBool($row[Mik::F_ARP_PUBLISHED] ?? false)) {
                $result[Mik::F_ARP_PUBLISHED]++;
            }

            if (mikBool($row[Mik::F_ARP_COMPLETE] ?? false)) {
                $result[Mik::F_ARP_COMPLETE]++;
            }

            if (mikBool($row[Mik::F_ARP_DHCP] ?? false)) {
                $result[Mik::F_ARP_DHCP]++;
            }

            if (mikBool($row[Mik::F_ARP_INVALID] ?? false)) {
                $result[Mik::F_ARP_INVALID]++;
            }

            $iface = trim((string)($row[Mik::F_ARP_INTERFACE] ?? ''));

            if ($iface !== '') {

                if (!isset($result[Mik::F_ARP_INTERFACES][$iface])) {
                    $result[Mik::F_ARP_INTERFACES][$iface] = 0;
                }

                $result[Mik::F_ARP_INTERFACES][$iface]++;
            }
        }

        ksort($result[Mik::F_ARP_INTERFACES], SORT_NATURAL);

        return $result;
    }

    
    
    private function validate_arp_item(array $item): bool
    {
        // базовый критерий (универсальный сейчас)
        if (!($item[Mik::F_ARP_COMPLETE] ?? false)) {
            return false;
        }

        if ($item[Mik::F_ARP_INVALID] ?? false) {
            return false;
        }        
        
        // ROS v7 дополнительная защита
        if ( ($item[Mik::F_ARP_STATUS] ?? null) === 'failed' ) {
            return false;
        }
        
        return true;
    }    
    
    
    
    
    /**
     * Поля возвращаемого массива resolve_arp_items()
     */
    public const F_ARP_RESOLV_STATUS = 'status'; // ARP_STATUS_ERROR | ARP_STATUS_OK_SINGLE | ARP_STATUS_OK_MULTI | ARP_STATUS_NOT_FOUND
    public const F_ARP_RESOLV_FOUND  = 'found';  // Весь список найденных arp записей
    public const F_ARP_RESOLV_ACTIVE = 'active';  // Список активных записей из найденных
    
    /**
     * Значения поля [F_ARP_RESOLV_STATUS]
     */
    public const ARP_STATUS_ERROR = 'ERROR';            // Ошибка запроса к устройству
    public const ARP_STATUS_OK_SINGLE = 'OK_SINGLE';    // Валиднная запись одна
    public const ARP_STATUS_OK_MULTI = 'OK_MULTI';      // Валидных записей несколько
    public const ARP_STATUS_NOT_FOUND = 'NOT_FOUND';    // Валидных записей нет

    
    /**
     * Возвращает массив найденных ARP-записей и выделяет активные записи
     * [
     *      F_ARP_RESOLV_STATUS => ARP_STATUS_ERROR | ARP_STATUS_OK_SINGLE | ARP_STATUS_OK_MULTI | ARP_STATUS_NOT_FOUND
     *      F_ARP_RESOLV_FOUND  => [Полный список]
     *      F_ARP_RESOLV_ACTIVE => [Список активных]
     * ]
     * @param array $search
     * @return array
     */
    public function resolve_arp_items(array $search): array
    {
        $found = $this->find_arp_items($search);

        /**
         * Ошибка запроса
         */
        if ($found === false) {
            return [
                self::F_ARP_RESOLV_STATUS => self::ARP_STATUS_ERROR,
                self::F_ARP_RESOLV_FOUND  => [],
                self::F_ARP_RESOLV_ACTIVE  => [],
            ];
        }        
        
        /**
         * Записи есть.
         * Выбираем валидные
         */
        $valid = [];
        foreach ($found as $item) {
            if ($this->validate_arp_item($item)) {
                $valid[] = $item;
            }
        }
        
        $count_valid = count($valid);
        
        if ($count_valid === 0) {
            return [
                self::F_ARP_RESOLV_STATUS => self::ARP_STATUS_NOT_FOUND,
                self::F_ARP_RESOLV_FOUND  => $found,
                self::F_ARP_RESOLV_ACTIVE  => []
            ];
        }

        if ($count_valid === 1) {
            return [
                self::F_ARP_RESOLV_STATUS => self::ARP_STATUS_OK_SINGLE,
                self::F_ARP_RESOLV_FOUND  => $found,
                self::F_ARP_RESOLV_ACTIVE  => $valid
            ];
        }

        /**
         * MULTIPLE valid entries
         * → потенциально нормальная ситуация для ARP
         */
        return [
            self::F_ARP_RESOLV_STATUS => self::ARP_STATUS_OK_MULTI,
            self::F_ARP_RESOLV_FOUND  => $found,
            self::F_ARP_RESOLV_ACTIVE  => $valid
        ];
    }    
    


    /**
     * Проверяет наличие ARP-записи для указанного IP-адреса
     *
     * @param string $ip Проверяемый IP-адрес
     * @return array{status: bool, msg: string, arp: array|null}
     *         status - true если ARP-запись сть и она активна
     *         msg - краткое сообщение для отображения
     *         arp - найденная ARP-запись или null
     */
    function check_arp_status(string $ip): array
    {
        if (empty($ip)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не указан'),
                'arp' => null,
            ];
        }

        if (!validate_ip($ip)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не верен'),
                'arp' => null,
            ];
        }

        $arp = $this->find_arp_items([ Mik::F_ARP_IP => $ip ]);

        if (!empty($arp)) {
            $item = $arp[0];
            $isComplete =  mikBool($item[Mik::F_ARP_COMPLETE] ?? false);
            $isInvalid  =  mikBool($item[Mik::F_ARP_INVALID]  ?? false);
            $isEnabled  = !mikBool($item[Mik::F_ARP_DISABLED] ?? false);

            if ($isInvalid) {
                return [
                    'status' => false,
                    'msg' => __('ARP-запись невалидна'),
                    'arp' => $item,
                ];
            }

            if (!$isComplete) {
                return [
                    'status' => false,
                    'msg' => __('ARP-запись не завершена'),
                    'arp' => $item,
                ];
            }

            if (!$isEnabled) {
                return [
                    'status' => false,
                    'msg' => __('ARP-запись отключена'),
                    'arp' => $item,
                ];
            }

            return [
                'status' => true,
                'msg' => __('ARP-запись найдена, активна'),
                'arp' => $item,
            ];
        }

        return [
            'status' => false,
            'msg' => __('ARP-запись не найдена'),
            'arp' => null,
        ];
    }



    /**
     * Генерирует HTML-код для отображения статуса ARP-записи
     *
     * @param array{status: bool, msg: string, arp: array|null} $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_arp_status(array $result): string
    {
        if (empty($result['arp'])) { // !$result['status']
            return MikrotikDevice::render_simple_status($result, 
                    src_false: Icons::SRC_GRAY,
                    class_false: 'text-secondary',
                    msg: h($result['msg']));
        }

        $item = $result['arp'];
        $mac = $item[Mik::F_ARP_MAC] ?? '';
        $interface = $item[Mik::F_ARP_INTERFACE] ?? '';
        $status = $item[Mik::F_ARP_STATUS] ?? '';

        // Формируем строку флагов
        $flagStr = '<span class="font-monospace">'
            
            //    const F_ARP_DYNAMIC   = 'dynamic';      // =no  D - DYNAMIC
            //    const F_ARP_DISABLED  = 'disabled';     // =no  X - DISABLED
            //    const F_ARP_PUBLISHED = 'published';    // =no  P - PUBLISHED
            //    const F_ARP_COMPLETE  = 'complete';     // =yes C - COMPLETE
            //    const F_ARP_DHCP      = 'dhcp';         // =yes H - DHCP
            //    const F_ARP_INVALID   = 'invalid';      // =no  I - INVALID    text-danger
            
            . ($item[Mik::F_ARP_DYNAMIC] 
                ? '<span class="text-success   fw-bold" title="D|S - DYNAMIC|STATIC">D</span>' 
                : '<span class="text-secondary fw-bold" title="D|S - DYNAMIC|STATIC">S</span>')
            . ($item[Mik::F_ARP_DISABLED] 
                ? '<span class="text-danger    fw-bold" title="X|E - DISABLED|ENABLED">X</span>' 
                : '<span class="text-success   fw-bold" title="X|E - DISABLED|ENABLED">E</span>')
//            . ($item[Mik::F_ARP_PUBLISHED] 
//                ? '<span class="text-success   fw-bold" title="P - PUBLISHED">P</span>' 
//                : '<span class="text-secondary fw-bold" title="P - PUBLISHED">P</span>')
            . ($item[Mik::F_ARP_COMPLETE] 
                ? '<span class="text-success   fw-bold" title="C|I - COMPLETE|INCOMPLETE">C</span>' 
                : '<span class="text-danger    fw-bold" title="C|I - COMPLETE|INCOMPLETE">I</span>')
            . ($item[Mik::F_ARP_DHCP] 
                ? '<span class="text-secondary fw-bold" title="From DHCP">H</span>' 
                : '<span class="text-success   fw-bold" title="No from DHCP">H</span>')
            . ($item[Mik::F_ARP_INVALID] 
                ? '<span class="text-danger    fw-bold" title="V|I - VALID/INVALID">I</span>' 
                : '<span class="text-success   fw-bold" title="V|I - VALID/INVALID">V</span>')
            . '</span>';

        // Детальная подсказка
        $title = "" . print_r($item, true) . "\n"
               . $result['msg']
               . "\n" . __('MAC | MAC | MAC') . ': ' . ($mac ?: '--:--:--:--:--:--')
               . "\n" . __('Interface | Интерфейс | Інтерфейс') . ': ' . ($interface ?: '-')
               . "\n" . __('Status | Статус | Статус') . ': ' . ($status ?: '-');

        return '<span title="' . h($title) . '" class="font-monospace">'
             . $flagStr
             . ' ' . h($mac)
             . '</span>';
    }


    
    /**
     * Проверяет соответствие MAC-адреса из PA с MAC-адресом из ARP-таблицы
     *
     * @param string $ip IP-адрес из PA::F_NET_IP
     * @param string $mac MAC-адрес из PA::F_NET_MAC
     * @return array{status: bool, msg: string}
     *         status - true если MAC совпадают
     *         msg - краткое сообщение для отображения
     */
    function check_mac_status(string $ip, string $mac): array
    {
        if (empty($ip)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не указан'),
            ];
        }

        if (!validate_ip($ip)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не верен'),
            ];
        }

        if (empty($mac)) {
            return [
                'status' => false,
                'msg' => __('MAC адрес не указан'),
            ];
        }

        if (!validate_mac($mac)) {
            return [
                'status' => false,
                'msg' => __('MAC адрес не верен'),
            ];
        }

        $arp = $this->find_arp_items([ Mik::F_ARP_IP => $ip ]);

        if (empty($arp)) {
            return [
                'status' => false,
                'msg' => __('ARP-запись не найдена'),
            ];
        }

        $arpItem = $arp[0];
        $arpMac = normalize_mac($arpItem[Mik::F_ARP_MAC] ?? '');
        $paMac = normalize_mac($mac);

        if (empty($arpMac)) {
            return [
                'status' => false,
                'msg' => __('MAC в ARP-записи не указан'),
            ];
        }

        if ($arpMac === $paMac) {
            return [
                'status' => true,
                'msg' => __('MAC совпадает с ARP'),
            ];
        }

        return [
            'status' => false,
            'msg' => __('MAC не совпадает с ARP'),
        ];
    }



    /**
     * Генерирует HTML-код для отображения статуса проверки MAC
     *
     * @param array{status: bool, msg: string} $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_mac_status(array $result): string
    {
        return  self::render_simple_status(
                        $result, 
                        src_false: Icons::SRC_GRAY, 
                        class_false: 'text-secondary', 
                        msg: h($result['msg']));
    }




    /**
     * 
     * Конец блока ARP
     * ========================================================================
     * 
     */
    
    
    
    
    
}