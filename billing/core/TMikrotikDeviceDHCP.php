<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TMikrotikDeviceDHCP.php
 *  Path    : billing/core/TMikrotikDeviceDHCP.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 27 Aug 2026 15:15:02
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of TMikrotikDeviceDHCP.php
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



trait TMikrotikDeviceDHCP {

    
    /*
     * 
     * ========================================================================
     * начало блока IP DHCP LEASES
     * 
     */


    
    private ?array $dhcp_lease = null;

    

    /**
     * Гарантировать, что $this->dhcp_lease загружен и нормализован.
     *
     * Логика:
     *   если cache пуст:
     *       запросить /ip/dhcp-server/lease/print
     *       нормализовать записи
     *       сохранить в cache
     */
    private function ensureDhcpLease(): void
    {
        if ($this->dhcp_lease !== null) {
            return;
        }

        try {
            $query = new Query('/ip/dhcp-server/lease/print');
            $raw = $this->client
                    ->query($query)
                    ->read();

            $this->dhcp_lease = array_values(
                array_filter(
                    array_map(
                        fn($row) => self::normalizeDhcpLeaseRow($row),
                        $raw
                    ),
                    fn($row) => is_array($row)
                )
            );

        } catch (\Throwable $e) {
            $this->dhcp_lease = null;
            self::$messages[] = 'ensureDhcpLease: ' . __('DHCP lease request error | Ошибка получения DHCP lease | Помилка отримання DHCP lease');
            self::$messages[] = $e->getMessage();
        }
    }
    
    
    
    /**
     * Возвращает статистику DHCP lease.
     * @return array
     */
    public function get_dhcp_lease_stat(): array
    {
        $this->ensureDhcpLease();

        $stat = [
            Mik::F_STAT_TOTAL     => 0,

            Mik::F_STAT_DYNAMIC   => 0,
            Mik::F_STAT_STATIC    => 0,

            Mik::F_STAT_ENABLED   => 0,
            Mik::F_STAT_DISABLED  => 0,
            Mik::F_STAT_BLOCKED   => 0,

            Mik::F_STAT_STATUS    => [],
            Mik::F_STAT_SERVERS   => [],
        ];

        foreach ($this->dhcp_lease as $item) {

            $stat[Mik::F_STAT_TOTAL]++;

            if (!empty($item[Mik::F_DHCP_LEASE_BLOCKED])) {
                $stat[Mik::F_STAT_BLOCKED]++;
            }            
            
            if (!empty($item[Mik::F_DHCP_LEASE_ENA])) {
                $stat[Mik::F_STAT_ENABLED]++;
            } else {
                $stat[Mik::F_STAT_DISABLED]++;
            }

            if (!empty($item[Mik::F_DHCP_LEASE_DYNAMIC])) {
                $stat[Mik::F_STAT_DYNAMIC]++;
            } else {
                $stat[Mik::F_STAT_STATIC]++;
            }

            $status = trim((string)($item[Mik::F_DHCP_LEASE_STATUS] ?? 'unknown'));
            $stat[Mik::F_STAT_STATUS][$status] =
                ($stat[Mik::F_STAT_STATUS][$status] ?? 0) + 1;

            $server = trim((string)($item[Mik::F_DHCP_LEASE_SERVER] ?? 'unknown'));
            $stat[Mik::F_STAT_SERVERS][$server] =
                ($stat[Mik::F_STAT_SERVERS][$server] ?? 0) + 1;
        }
        
        ksort($stat[Mik::F_STAT_STATUS]);
        ksort($stat[Mik::F_STAT_SERVERS]);
        
        return $stat;
    }
    

    
    /**
     * Нормализация записи lease.
     */
    public static function normalizeDhcpLeaseRow(?array $item): ?array
    {
        if (empty($item)) { return null; }

        return [
            Mik::F_DHCP_LEASE_ID                    => $item[Mik::F_DHCP_LEASE_ID] ?? null,
            Mik::F_DHCP_LEASE_ADDRESS               => trim((string)($item[Mik::F_DHCP_LEASE_ADDRESS] ?? '')),
            Mik::F_DHCP_LEASE_MAC                   => normalize_mac($item[Mik::F_DHCP_LEASE_MAC] ?? ''),
            Mik::F_DHCP_LEASE_CLIENT_ID             => trim((string)($item[Mik::F_DHCP_LEASE_CLIENT_ID] ?? '')),
            Mik::F_DHCP_LEASE_DYNAMIC               => mikBool($item[Mik::F_DHCP_LEASE_DYNAMIC] ?? false),
            Mik::F_DHCP_LEASE_BLOCKED               => mikBool($item[Mik::F_DHCP_LEASE_BLOCKED] ?? false),
            Mik::F_DHCP_LEASE_DISABLED              => mikBool($item[Mik::F_DHCP_LEASE_DISABLED] ?? false),
            Mik::F_DHCP_LEASE_ENA                   => !mikBool($item[Mik::F_DHCP_LEASE_DISABLED] ?? false),
            Mik::F_DHCP_LEASE_SERVER                => trim((string)($item[Mik::F_DHCP_LEASE_SERVER] ?? '')),
            Mik::F_DHCP_LEASE_STATUS                => strtolower(trim((string)($item[Mik::F_DHCP_LEASE_STATUS] ?? ''))),
            Mik::F_DHCP_LEASE_HOSTNAME              => trim((string)($item[Mik::F_DHCP_LEASE_HOSTNAME] ?? '')),
            Mik::F_DHCP_LEASE_COMMENT               => trim((string)($item[Mik::F_DHCP_LEASE_COMMENT] ?? '')),
            Mik::F_DHCP_LEASE_ADDRESS_LISTS         => trim((string)($item[Mik::F_DHCP_LEASE_ADDRESS_LISTS] ?? '')),
            Mik::F_DHCP_LEASE_DHCP_OPTION           => trim((string)($item[Mik::F_DHCP_LEASE_DHCP_OPTION] ?? '')),
            Mik::F_DHCP_LEASE_EXPIRES_AFTER         => trim((string)($item[Mik::F_DHCP_LEASE_EXPIRES_AFTER] ?? '')),
            Mik::F_DHCP_LEASE_LAST_SEEN             => trim((string)($item[Mik::F_DHCP_LEASE_LAST_SEEN] ?? '')),
            Mik::F_DHCP_LEASE_ACTIVE_ADDRESS        => trim((string)($item[Mik::F_DHCP_LEASE_ACTIVE_ADDRESS] ?? '')),
            Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS    => normalize_mac($item[Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS] ?? ''),
            Mik::F_DHCP_LEASE_ACTIVE_CLIENT_ID      => trim((string)($item[Mik::F_DHCP_LEASE_ACTIVE_CLIENT_ID] ?? '')),
            Mik::F_DHCP_LEASE_ACTIVE_SERVER         => trim((string)($item[Mik::F_DHCP_LEASE_ACTIVE_SERVER] ?? '')),
            Mik::F_DHCP_LEASE_ALWAYS_BROADCAST      => mikBool($item[Mik::F_DHCP_LEASE_ALWAYS_BROADCAST] ?? false),
            Mik::F_DHCP_LEASE_RADIUS                => mikBool($item[Mik::F_DHCP_LEASE_RADIUS] ?? false),
        ];
    }
    
    
    
    /**
     * Проверка одной записи lease.
     */
    public function validate_dhcp_lease_item(array $item): bool
    {
        if  (
                (
                    !isset($item[Mik::F_DHCP_LEASE_ADDRESS]) ||
                    !isset($item[Mik::F_DHCP_LEASE_MAC]) ||
                    !isset($item[Mik::F_DHCP_LEASE_STATUS])
                ) 
                ||
                (
                    empty($item[Mik::F_DHCP_LEASE_ADDRESS]) ||
                    empty($item[Mik::F_DHCP_LEASE_MAC]) ||
                    empty($item[Mik::F_DHCP_LEASE_STATUS])
                )
            )
        {
            self::$messages[] = 'validate_dhcp_lease_item: ' . __('Error in fields | Ошибка в полях | Помилка у полях') . ': [' . Mik::F_DHCP_LEASE_ADDRESS . '|' . Mik::F_DHCP_LEASE_MAC . '|' . Mik::F_DHCP_LEASE_STATUS . ']';
            return false;
        }

        if (!validate_ip($item[Mik::F_DHCP_LEASE_ADDRESS])) {
            self::$messages[] = 'validate_dhcp_lease_item: ' . __('Error in fields | Ошибка в полях | Помилка у полях') . ': [' . Mik::F_DHCP_LEASE_ADDRESS . ']';
            return false;
        }

        if (!validate_mac($item[Mik::F_DHCP_LEASE_MAC])) {
            self::$messages[] = 'validate_dhcp_lease_item: ' . __('Error in fields | Ошибка в полях | Помилка у полях') . ': [' . Mik::F_DHCP_LEASE_MAC . ']';
            return false;
        }


        if (
            isset($item[Mik::F_DHCP_LEASE_ACTIVE_ADDRESS]) &&
            !empty($item[Mik::F_DHCP_LEASE_ACTIVE_ADDRESS]) &&
            !validate_ip($item[Mik::F_DHCP_LEASE_ACTIVE_ADDRESS])
        ) {
            self::$messages[] = 'validate_dhcp_lease_item: ' . __('Error in fields | Ошибка в полях | Помилка у полях') . ': [' . Mik::F_DHCP_LEASE_ACTIVE_ADDRESS . ']';
            return false;
        }

        if (
            isset($item[Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS]) &&
            !empty($item[Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS]) &&
            !validate_mac($item[Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS])
        ) {
            self::$messages[] = 'validate_dhcp_lease_item: ' . __('Error in fields | Ошибка в полях | Помилка у полях') . ': [' . Mik::F_DHCP_LEASE_ACTIVE_MAC_ADDRESS . ']';
            return false;
        }

        return true;
    }
    
    
    
    /**
     * Получить список lease по фильтрам.
     */
    public function get_dhcp_lease_items(
        ?string $id = null,
        ?string $address = null,
        ?string $mac = null,
        ?string $server = null,
        ?string $status = null,
        int|bool|null $ena = null,
        int|bool|null $dynamic = null,
        int|bool|null $blocked = null,
        ?string $descr = null
    ): array
    {
        $this->ensureDhcpLease();

        $descr_lc = $descr !== null
            ? mb_strtolower(ltrim($descr))
            : null;

        $status_lc = $status !== null
            ? mb_strtolower($status)
            : null;

        $mac = $mac !== null
            ? normalize_mac($mac)
            : null;

        $result = [];

        foreach ($this->dhcp_lease as $item) {

            if (
                $id !== null &&
                ($item[Mik::F_DHCP_LEASE_ID] ?? null) !== $id
            ) {
                continue;
            }

            if (
                $address !== null &&
                ($item[Mik::F_DHCP_LEASE_ADDRESS] ?? null) !== $address
            ) {
                continue;
            }

            if (
                $mac !== null &&
                strtoupper((string)($item[Mik::F_DHCP_LEASE_MAC] ?? '')) !== $mac
            ) {
                continue;
            }

            if (
                $server !== null &&
                ($item[Mik::F_DHCP_LEASE_SERVER] ?? null) !== $server
            ) {
                continue;
            }

            if (
                $status !== null &&
                mb_strtolower((string)($item[Mik::F_DHCP_LEASE_STATUS] ?? '')) !== $status_lc
            ) {
                continue;
            }

            if (
                $ena !== null &&
                (bool)($item[Mik::F_DHCP_LEASE_ENA] ?? false) !== (bool)$ena
            ) {
                continue;
            }

            if (
                $dynamic !== null &&
                (bool)($item[Mik::F_DHCP_LEASE_DYNAMIC] ?? false) !== (bool)$dynamic
            ) {
                continue;
            }

            if (
                $blocked !== null &&
                (bool)($item[Mik::F_DHCP_LEASE_BLOCKED] ?? false) !== (bool)$blocked
            ) {
                continue;
            }

            if ($descr !== null) {

                $comment = mb_strtolower((string)($item[Mik::F_DHCP_LEASE_COMMENT] ?? ''));

                if (!str_starts_with($comment, $descr_lc)) {
                    continue;
                }
            }

            $result[] = $item;
        }

        return $result;
    }
    
    
    /**
     * Проверка фильтров.
     */
    public function validate_filter_dhcp_lease(array $search): bool
    {
        $allowed = [
            Mik::F_DHCP_LEASE_ID,
            Mik::F_DHCP_LEASE_ADDRESS,
            Mik::F_DHCP_LEASE_MAC,
            Mik::F_DHCP_LEASE_SERVER,
            Mik::F_DHCP_LEASE_STATUS,
            Mik::F_DHCP_LEASE_ENA,
            Mik::F_DHCP_LEASE_DYNAMIC,
            Mik::F_DHCP_LEASE_BLOCKED,
            Mik::F_DHCP_LEASE_COMMENT,
        ];

        foreach ($search as $field => $value) {

            if (!in_array($field, $allowed, true)) {
                throw new \Exception("validate_filter_dhcp_lease: " . __('unsupported field | неподдерживаемое поле | непідтримуване поле') . " '{$field}'");
            }

            switch ($field) {

                case Mik::F_DHCP_LEASE_ID:
                    if (!is_string($value) || trim($value) === '') {
                        self::$messages[] = 'validate_filter_dhcp_lease: ' . __('invalid id | недействительный id | недійсний id');
                        return false;
                    }
                    break;

                case Mik::F_DHCP_LEASE_ADDRESS:
                    if (!is_string($value) || !validate_ip($value)) {
                        self::$messages[] = 'validate_filter_dhcp_lease: ' . __('invalid ip address | неверный IP-адрес | недійсна IP-адреса') . " '{$value}'";
                        return false;
                    }
                    break;

                case Mik::F_DHCP_LEASE_MAC:
                    if (!is_string($value) || !validate_mac($value)) {
                        self::$messages[] = 'validate_filter_dhcp_lease: ' . __('invalid mac address | неверный MAC-адрес | недійсна MAC-адреса') . " '{$value}'";
                        return false;
                    }
                    break;

                case Mik::F_DHCP_LEASE_SERVER:
                case Mik::F_DHCP_LEASE_STATUS:
                case Mik::F_DHCP_LEASE_COMMENT:
                    if (!is_string($value)) {
                        self::$messages[] = 'validate_filter_dhcp_lease: ' . __('invalid string field | недопустимое строковое поле | недійсне поле рядка') . " '{$field}'";
                        return false;
                    }
                    break;

                case Mik::F_DHCP_LEASE_ENA:
                case Mik::F_DHCP_LEASE_DYNAMIC:
                case Mik::F_DHCP_LEASE_BLOCKED:
                    if (
                        !is_bool($value)
                        &&
                        !in_array($value, [0, 1], true)
                    ) {
                        self::$messages[] = 'validate_filter_dhcp_lease: ' . __('invalid boolean field | недопустимое логическое поле | недійсне логічне поле') . " '{$field}'";
                        return false;
                    }
                    break;
            }
        }
        return true;
    }    
    
    
    
    /**
     * Поиск lease по массиву критериев.
     */
    public function find_dhcp_lease_items(array $search): array|false
    {
        $search = remove_null_fields($search);

        if (!$this->validate_filter_dhcp_lease($search)) {
            return false;
        }

        return $this->get_dhcp_lease_items(
            id      : $search[Mik::F_DHCP_LEASE_ID] ?? null,
            address : $search[Mik::F_DHCP_LEASE_ADDRESS] ?? null,
            mac     : $search[Mik::F_DHCP_LEASE_MAC] ?? null,
            server  : $search[Mik::F_DHCP_LEASE_SERVER] ?? null,
            status  : $search[Mik::F_DHCP_LEASE_STATUS] ?? null,
            ena     : $search[Mik::F_DHCP_LEASE_ENA] ?? null,
            dynamic : $search[Mik::F_DHCP_LEASE_DYNAMIC] ?? null,
            blocked : $search[Mik::F_DHCP_LEASE_BLOCKED] ?? null,
            descr   : $search[Mik::F_DHCP_LEASE_COMMENT] ?? null,
        );
    }
    
    
    
    
    /**
     * Получить lease по id.
     */
    public function get_dhcp_lease_item(string $id): array
    {
        return $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_ID => $id
        ])[0] ?? [];
    }

    
    
    public function get_dhcp_lease_by_ip(string $ip, null|int|bool $ena = null ): array
    {
        return $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_ADDRESS => $ip,
            Mik::F_DHCP_LEASE_ENA => (bool)$ena,
        ])[0] ?? [];
    }

    
    
    public function get_dhcp_lease_by_mac(string $mac): array
    {
        return $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_MAC => $mac,
            Mik::F_DHCP_LEASE_ENA => true,
        ])[0] ?? [];
    }
    
    
    
    /**
     * Проверка существования lease.
     */
    public function in_dhcp_lease_item(
        ?string $ip,
        ?string $mac = null,
        ?string $ena = null
    ): bool|null
    {
        $found = $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_ADDRESS => $ip,
            Mik::F_DHCP_LEASE_MAC => $mac,
            Mik::F_DHCP_LEASE_ENA => $ena,
        ]);
        
        if ($found === null) {
            return null;
        } else {
            return boolval($found);
        }
    }

    
    
    /**
     * Активна ли lease.
     */
    public static function is_dhcp_lease_active(array $item): bool
    {
        return
            !empty($item[Mik::F_DHCP_LEASE_ENA])
            &&
            !empty($item[Mik::F_DHCP_LEASE_STATUS])
            &&
            strtolower((string)($item[Mik::F_DHCP_LEASE_STATUS] ?? null)) === 'bound';
    }
    
    
    /**
     * Удалить lease.
     */
    public function remove_dhcp_lease_item(string $id, bool $clear_cache = false): bool
    {
        $id = trim($id);

        if ($id === '') {
            self::$messages[] = 'remove_dhcp_lease_item: ' . __('record id not specified | id записи не указан | id запису не вказано');
            return false;
        }

        $this->ensureDhcpLease();
        
        $item = $this->get_dhcp_lease_item($id);
        if ($item === null) {
            self::$messages[] = 'remove_dhcp_lease_item: ' . __('record not found | запись не найдена | запис не знайдено');
            return false;
        }

        try {

            $query = (new Query('/ip/dhcp-server/lease/remove'))
                ->equal('numbers', $id);

            $response = $this->client
                ->query($query)
                ->read();

            $parsed = self::parse_response($response);
            if ($parsed[self::F_PARSE_SUCCESS]) {
                if ($clear_cache) {
                    $this->dhcp_lease = null;
                } else {
                    if ($this->dhcp_lease !== null) {
                        foreach ($this->dhcp_lease as $k => $row) {
                            if (($row[Mik::F_DHCP_LEASE_ID] ?? null) === $id) 
                            {
                                unset($this->dhcp_lease[$k]);
                                break;
                            }
                        }
                    }
                }
                return true;
            }

            self::$messages[] = 'remove_dhcp_lease_item: ' . __('Error deleting record | Ошибка удаления записи | Помилка видалення запису');
            self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
            self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');
            return false;

        } catch (\Throwable $e) {

            self::$messages[] = 'remove_dhcp_lease_item: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = 'id: ' . $id;
            self::$messages[] = $e->getMessage();
            return false;
        }
    }    


    /**
     * Сделать запись lease статической
     */
    public function set_dhcp_lease_static(string $id, bool $clear_cache = false): bool
    {
        $id = trim($id);

        if ($id === '') {
            self::$messages[] = 'set_dhcp_lease_static: ' . __('record id not specified | id записи не указан | id запису не вказано');
            return false;
        }

        $this->ensureDhcpLease();

        $item = $this->get_dhcp_lease_item($id);

        if ($item === null) {
            self::$messages[] = 'set_dhcp_lease_static: ' . __('record not found | запись не найдена | запис не знайдено');
            return false;
        }

        if ($item[Mik::F_DHCP_LEASE_DYNAMIC] === false) {
            self::$messages[] = 'set_dhcp_lease_static: ' . __('Запись уже статична');
            return true;
        }

        try {

            $query = (new Query('/ip/dhcp-server/lease/make-static'))
                ->equal('numbers', $id);

            $response = $this->client
                ->query($query)
                ->read();

            $parsed = self::parse_response($response);
            if ($parsed[self::F_PARSE_SUCCESS]) {
                if ($clear_cache) {
                    $this->dhcp_lease = null;
                } else {
                    foreach ($this->dhcp_lease as $k => $row) {
                        if (($row[Mik::F_DHCP_LEASE_ID] ?? null) === $id) {
                            unset($this->dhcp_lease[$k]);
                            break;
                        }
                    }
                }
                return true;
            }

            self::$messages[] = 'set_dhcp_lease_static: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = 'message: ' . ($parsed[self::F_PARSE_MESSAGE] ?? '-');
            self::$messages[] = 'category: ' . ($parsed[self::F_PARSE_CATEGORY] ?? '-');
            return false;

        } catch (\Throwable $e) {

            self::$messages[] = 'set_dhcp_lease_static: ' . __('Operation failed | Ошибка операции | Помилка операції');
            self::$messages[] = 'id: ' . $id;
            self::$messages[] = $e->getMessage();

            return false;
        }
    }


    /**
     * Получить активные lease.
     */
    public function get_dhcp_leases_active(): array
    {
        $this->ensureDhcpLease();
        $result = [];
        foreach ($this->dhcp_lease as $item) {
            if (self::is_dhcp_lease_active($item)) {
                $result[] = $item;
            }
        }
        return $result;
    }
    
    

    /**
     * Получить dynamic lease.
     */
    public function get_dhcp_leases_dynamic(): array
    {
        $this->ensureDhcpLease();
        $result = [];
        foreach ($this->dhcp_lease as $item) {
            if ( $item[Mik::F_DHCP_LEASE_ENA] && $item[Mik::F_DHCP_LEASE_DYNAMIC] ) 
            {
                $result[] = $item;
            }
        }
        return $result;
    }
    
    

    /**
     * Получить static lease.
     */
    public function get_dhcp_leases_static(): array
    {
        $this->ensureDhcpLease();
        $result = [];
        foreach ($this->dhcp_lease as $item) {
            if ( $item[Mik::F_DHCP_LEASE_ENA] && !$item[Mik::F_DHCP_LEASE_DYNAMIC] ) 
            {
                $result[] = $item;
            }
        }
        return $result;
    }
    
    

    public function in_dhcp_leases_ip(string $ip): bool
    {
        $this->ensureDhcpLease();
        $result = $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_ADDRESS => $ip,
            Mik::F_DHCP_LEASE_ENA => true,
        ]);
        return count($result ?? []) > 0;
    }



    /**
     * MAC уже присутствует?
     */
    public function in_dhcp_leases_mac(string $mac): bool
    {
        $this->ensureDhcpLease();
        $mac = normalize_mac($mac);
        $result = $this->find_dhcp_lease_items([
            Mik::F_DHCP_LEASE_MAC => $mac,
            Mik::F_DHCP_LEASE_ENA => true,
        ]);
        return count($result ?? []) > 0;
    }



    /**
     * Есть ли активная lease для MAC.
     */
    public function has_dhcp_lease_active(string $mac): bool
    {
        $this->ensureDhcpLease();
        $mac = normalize_mac($mac);
        $result = [];
        foreach ($this->dhcp_lease as $item) {
            if  (
                    $item[Mik::F_DHCP_LEASE_ENA] 
                    && $item[Mik::F_DHCP_LEASE_MAC] === $mac
                    && self::is_dhcp_lease_active($item)
                )
            {
                $result[] = $item;
            }
        }
        return count($result ?? []) > 0;
    }
    
    
    /**
     * Получить static lease.
     */
    public function has_dhcp_lease_static(string $ip): bool
    {
        $this->ensureDhcpLease();
        $result = [];
        foreach ($this->dhcp_lease as $item) {
            if  (
                    $item[Mik::F_DHCP_LEASE_ENA]
                    && $item[Mik::F_DHCP_LEASE_ADDRESS] === $ip
                    && !$item[Mik::F_DHCP_LEASE_DYNAMIC]
                )
            {
                $result[] = $item;
            }
        }
        return count($result ?? []) > 0;
    }


    
    /*
     * 
     * Конец блока IP DHCP LEASES
     * ========================================================================
     * 
     */
    
    
    
    /**
     * 
     * ========================================================================
     * Начало блока IP DHCP POOL
     * 
     */
    

    
    private ?array $dhcp_pool = null;
    

    
    public static function normalize_dhcp_pool_row(?array $item): ?array
    {
        //    /ip/pool/print        
        //    Columns: NAME, RANGES, TOTAL, USED, AVAILABLE
        //    #  NAME  RANGES                 TOTAL  USED  AVAILABLE
        //    0  dhcp  10.1.4.101-10.1.4.199     99    80         19
        
        if (empty($item)) { return null; }

        return [
            Mik::F_DHCP_POOL_NAME    => $item['name'] ?? '',
            Mik::F_DHCP_POOL_RANGES  => $item['ranges'] ?? '',
            Mik::F_DHCP_POOL_TOTAL   => (int)($item['total'] ?? 0),
            Mik::F_DHCP_POOL_USED    => (int)($item['used'] ?? 0),
            Mik::F_DHCP_POOL_AVAILABLE => (int)($item['available'] ?? 0),
        ];
    }    
    
    
    
    private function ensure_dhcp_pool(): void
    {
        if ($this->dhcp_pool !== null) {
            return;
        }

        try {
            
            // Получаем все DHCP-пулы с устройства
            $query = new Query('/ip/pool/print');
            $raw = $this->client->query($query)->read();            
            
            $this->dhcp_pool = array_values(
                array_filter(
                    array_map(
                        fn($row) => self::normalize_dhcp_pool_row($row),
                        $raw
                    ),
                    fn($row) => is_array($row)
                )
            );

        } catch (\Throwable $e) {
            $this->dhcp_pool = null;
            self::$messages[] = 'ensure_dhcp_pool: ' . __('DHCP pool request error | Ошибка получения DHCP pool | Помилка отримання DHCP pool');
            self::$messages[] = $e->getMessage();
        }
    }
    
        
    
    function get_dhcp_pool(): array {
        $this->ensure_dhcp_pool();
        return $this->dhcp_pool;
    }
    


    /**
     * Проверяет, входит ли IP-адрес в диапазон(ы) DHCP-пула на устройстве
     *
     * @param string $ip Проверяемый IP-адрес
     * @return bool true если IP входит в любой из диапазонов DHCP-пула
     */
    public function ip_in_dhcp_pool(string $ip): bool
    {
        if (empty($ip) || !validate_ip($ip)) {
            return false;
        }

        // Получаем все DHCP-пулы с устройства
        $pools = $this->get_dhcp_pool();

        foreach ($pools as $pool) {
            $ranges = $pool[Mik::F_DHCP_POOL_RANGES] ?? '';
            if (empty($ranges)) {
                continue;
            }

            // Диапазоны могут перечисляться через запятую
            foreach (explode(',', $ranges) as $range) {
                $range = trim($range);
                if (empty($range)) {
                    continue;
                }

                // Проверяем вхождение IP в диапазон (формат "10.1.4.101-10.1.4.199")
                if (ip_in_range($ip, $range)) {
                    return true;
                }
            }
        }

        return false;
    }    
    
    

    /**
     * Проверяет статус DHCP-записи для IP-адреса
     *
     * @param string $ip Проверяемый IP-адрес
     * @return array{status: bool, msg: string}
     *         status - true если DHCP-запись найдена и статична, либо IP вне диапазона выдачи
     *         msg - краткое сообщение для отображения
     */
    function check_dhcp_status(string $ip): array
    {
        if (empty($ip)) {
            return [
                'status' => false,
                'msg' => __('No Address Set | IP адрес не указан | Не вказано IP-адресу'),
            ];
        }

        if (is_ip_net($ip)) {
            return [
                'status' => null,
                'msg' => __('This is an IP network | Это IP сеть | Це IP-мережа'),
            ];
        }

        if (!validate_ip($ip)) {
            return [
                'status' => false,
                'msg' => __('IP address is incorrect | IP адрес не верен | Неправильна IP-адреса'),
            ];
        }

        // Получаем DHCP-запись
        $lease = $this->get_dhcp_lease_by_ip(ip: $ip, ena: 1);

        $isAvailable = !empty($lease[Mik::F_DHCP_LEASE_ID]);
        $isStatic = !mikBool($lease[Mik::F_DHCP_LEASE_DYNAMIC] ?? true);
        
        if ($isAvailable) {
            
            // Запись есть
            
            if ($isStatic) {
                return [
                'status' => true,
                'msg' => __('DHCP record exists, static | DHCP-запись есть, статична | Запис DHCP існує, статичний'),
                ];
            } else {
                return [
                'status' => false,
                'msg' => __('DHCP record exists, dynamic | DHCP-запись есть, динамическая | Існує запис DHCP, динамічний'),
                ];
            }
        }

        // Записи нет
        
        if ($this->ip_in_dhcp_pool($ip)) {
            return [
                'status' => false,
                'msg' => __('There is no record in leases, IP is in the range of DHCP pool | Записи в leases нет, IP входит в диапазон выдачи DHCP | Немає запису в орендах, IP знаходиться в діапазоні видачі DHCP'),
            ];
        } else {
            return [
                'status' => true,
                'msg' => __('There is no record in leases, IP is not in the range of DHCP pool. The record is not required | Записи в leases нет, IP не входит в диапазон выдачи DHCP. Запись не обязательно | Немає запису в орендах, IP не в діапазоні видачі DHCP. Запис не потрібен'),
            ];
        }
    }
    
    
    
    /**
     * Генерирует HTML-код для отображения статуса DHCP
     *
     * @param array{status: bool, msg: string} $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_dhcp_status(array $result): string
    {
        return 
        ( $result['status'] === null
                ? get_html_img(
                    src: Icons::SRC_DHCP_GRAY,
                    alt:  '[-]',
                    title: $result['msg'] 
                  )
                : self::render_simple_status(
                    $result, 
                    src_true: Icons::SRC_DHCP_OK,
                    src_false: Icons::SRC_DHCP_ERROR
                  )
                
        );
    }



    /*
     * 
     * Конец блока IP DHCP POOL
     * ========================================================================
     * 
     */


    
}