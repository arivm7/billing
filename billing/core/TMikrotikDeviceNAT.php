<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TMikrotikDeviceNAT.php
 *  Path    : billing/core/TMikrotikDeviceNAT.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 27 Aug 2026 15:01:31
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of TMikrotikDeviceNAT.php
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



trait TMikrotikDeviceNAT {
    

    
    private ?array $nat_rules = null;
    


    /**
     * 
     * ========================================================================
     * Начало блока NAT
     * 
     */
    

    
    private function ensureNatRules(): void
    {
        if ($this->nat_rules !== null) {
            return;
        }

        try {

            $query = new Query('/ip/firewall/nat/print');

            $raw = $this->client
                ->query($query)
                ->read();
            
            $this->nat_rules = array_values(
                array_filter(
                    array_map(fn($row) => self::normalizeNatRuleRow($row), $raw),
                    fn($row) => is_array($row)
                )
            );

        } catch (\Throwable $e) {
            $this->nat_rules = null;
            self::$messages[] = 'ensureNatRules: ' . __('NAT rules request error | Ошибка получения NAT rules таблицы | Помилка отримання NAT rules таблиці');
            self::$messages[] = $e->getMessage();
        }
    }    
    


    public static function normalizeNatRuleRow(?array $item): ?array
    {
        if (empty($item) || !is_array($item)) {
            return null;
        }

        return [
            Mik::F_NAT_ID                   => $item[Mik::F_NAT_ID] ?? null,
            Mik::F_NAT_CHAIN                => trim((string)($item[Mik::F_NAT_CHAIN] ?? '')),
            Mik::F_NAT_ACTION               => trim((string)($item[Mik::F_NAT_ACTION] ?? '')),
            Mik::F_NAT_TO_ADDRESSES         => trim((string)($item[Mik::F_NAT_TO_ADDRESSES] ?? '')),
            Mik::F_NAT_OUT_INTERFACE_LIST   => trim((string)($item[Mik::F_NAT_OUT_INTERFACE_LIST] ?? '')),
            Mik::F_NAT_SRC_ADDRESS          => trim((string)($item[Mik::F_NAT_SRC_ADDRESS] ?? '')),
            Mik::F_NAT_IN_INTERFACE_LIST    => trim((string)($item[Mik::F_NAT_IN_INTERFACE_LIST] ?? '')),
            Mik::F_NAT_OUT_INTERFACE        => trim((string)($item[Mik::F_NAT_OUT_INTERFACE] ?? '')),
            Mik::F_NAT_DST_ADDRESS          => trim((string)($item[Mik::F_NAT_DST_ADDRESS] ?? '')),
            Mik::F_NAT_TO_PORTS             => trim((string)($item[Mik::F_NAT_TO_PORTS] ?? '')),
            Mik::F_NAT_PROTOCOL             => trim((string)($item[Mik::F_NAT_PROTOCOL] ?? '')),
            Mik::F_NAT_SRC_ADDRESS_LIST     => trim((string)($item[Mik::F_NAT_SRC_ADDRESS_LIST] ?? '')),
            Mik::F_NAT_IN_INTERFACE         => trim((string)($item[Mik::F_NAT_IN_INTERFACE] ?? '')),
            Mik::F_NAT_DST_PORT             => trim((string)($item[Mik::F_NAT_DST_PORT] ?? '')),
            Mik::F_NAT_LOG                  => mikBool($item[Mik::F_NAT_LOG] ?? false),
            Mik::F_NAT_LOG_PREFIX           => trim((string)($item[Mik::F_NAT_LOG_PREFIX] ?? '')),
            Mik::F_NAT_BYTES                => (int)($item[Mik::F_NAT_BYTES] ?? 0),
            Mik::F_NAT_PACKETS              => (int)($item[Mik::F_NAT_PACKETS] ?? 0),
            Mik::F_NAT_INVALID              => mikBool($item[Mik::F_NAT_INVALID] ?? false),
            Mik::F_NAT_DYNAMIC              => mikBool($item[Mik::F_NAT_DYNAMIC] ?? false),
            Mik::F_NAT_DISABLED             => mikBool($item[Mik::F_NAT_DISABLED] ?? false),
            Mik::F_NAT_COMMENT              => trim((string)($item[Mik::F_NAT_COMMENT] ?? '')),
            Mik::F_NAT_ENA                  => !mikBool($item[Mik::F_NAT_DISABLED] ?? false),
        ];
    }
    
    
    
    public function get_nat_rules(): array {
        $this->ensureNatRules();
        return $this->nat_rules;
    }
    
    
    
    private function getPlaceBeforeByPosition(int $position): ?string
    {
        $rules = $this->get_nat_rules();

        if (empty($rules)) {
            return null;
        }

        return $rules[$position]['.id'] ?? null;
    }
    
    
    
    /**
     * Возвращает все правила NAT 1:1 (dstnat + srcnat) из таблицы NAT
     *
     * Ищет пары правил dstnat и srcnat с action=netmap, где dstnat.dst-address = srcnat.to-addresses
     * и dstnat.to-addresses = srcnat.src-address.
     *
     * @return array Массив пар правил, каждая пара содержит Mik::F_NAT_DST ('dst') и Mik::F_NAT_SRC ('src') записи
     */
    public function get_nat_11(): array
    {
        $this->ensureNatRules();

        $dstRules = [];
        $srcRules = [];

        // Разделяем правила на dstnat и srcnat с action=netmap
        foreach ($this->nat_rules as $rule) {
            $chain = $rule[Mik::F_NAT_CHAIN] ?? '';
            $action = $rule[Mik::F_NAT_ACTION] ?? '';

            if ($chain === 'dstnat' && $action === 'netmap') {
                $dstRules[] = $rule;
            } elseif ($chain === 'srcnat' && $action === 'netmap') {
                $srcRules[] = $rule;
            }
        }

        $result = [];

        // Ищем пары правил
        foreach ($dstRules as $dst) {
            $publicIp = $dst[Mik::F_NAT_DST_ADDRESS] ?? '';
            $privateIp = $dst[Mik::F_NAT_TO_ADDRESSES] ?? '';

            if (empty($publicIp) || empty($privateIp)) {
                continue;
            }

            foreach ($srcRules as $src) {
                $srcPrivate = $src[Mik::F_NAT_SRC_ADDRESS] ?? '';
                $srcPublic = $src[Mik::F_NAT_TO_ADDRESSES] ?? '';

                if ($srcPrivate === $privateIp && $srcPublic === $publicIp) {
                    $result[] = [
                        Mik::F_NAT_DST => $dst,
                        Mik::F_NAT_SRC => $src,
                    ];
                    break;
                }
            }
        }

        return $result;
    }
    


   /**
    * Возвращает пару правил NAT 1:1 для указанной пары IP-адресов
    *
    * @param string $ip_local Приватный IP-адрес
    * @param string $ip_public Публичный IP-адрес
    * @return array|null Массив с ключами 'dst' и 'src', содержащими полные записи правил,
    *                    или null если NAT 1:1 не найден
    */
    public function get_nat_11_by_ip(string $ip_local, string $ip_public): ?array
    {
        if (!validate_ip($ip_local)) {
            throw new InvalidArgumentException('get_nat_11_by_ip: invalid private ip [' . $ip_local . ']');
        }

        if (!validate_ip($ip_public)) {
            throw new InvalidArgumentException('get_nat_11_by_ip: invalid public ip [' . $ip_public . ']');
        }

        $nat11List = $this->get_nat_11();

        foreach ($nat11List as $item) {
            $dst = $item['dst'];
            $src = $item['src'];

            // DSTNAT: публичный → приватный
            $dstPublic = $dst[Mik::F_NAT_DST_ADDRESS] ?? '';
            $dstPrivate = $dst[Mik::F_NAT_TO_ADDRESSES] ?? '';

            // SRC NAT: приватный → публичный
            $srcPrivate = $src[Mik::F_NAT_SRC_ADDRESS] ?? '';
            $srcPublic = $src[Mik::F_NAT_TO_ADDRESSES] ?? '';

            if  (
                    $dstPublic === $ip_public && $dstPrivate === $ip_local &&
                    $srcPrivate === $ip_local && $srcPublic === $ip_public
                ) 
            {
                return $item;
            }
        }

        return null;
    }
    


    /**
     * Создаёт или обновляет правила NAT 1:1 для указанной пары IP-адресов
     *
     * Создаёт два правила:
     * - dstnat: перенаправляет трафик с публичного IP на приватный
     * - srcnat: маскирует исходящий трафик с приватного IP на публичный
     *
     * @param string $ip_local  Приватный IP-адрес (внутренний)
     * @param string $ip_public Публичный IP-адрес (внешний)
     * @param string $descr     Комментарий для правил
     * @return bool true в случае успеха, false при ошибке
     */
    public function set_nat_11(string $ip_local, string $ip_public, string $descr): bool
    {
        if (!validate_ip($ip_local) || !validate_ip($ip_public)) {
            self::$messages[] = 'ERROR: ' . __('Invalid IP address | Неверный IP адрес | Недійсна IP адреса');
            return false;
        }

        $this->ensureNatRules();

        $dstRuleId = null;
        $srcRuleId = null;

        // Ищем существующие правила (action=netmap)
        foreach ($this->nat_rules as $rule) {
            // dstnat: публичный IP → приватный IP
            if (
                ($rule[Mik::F_NAT_CHAIN] ?? '') === 'dstnat' &&
                ($rule[Mik::F_NAT_ACTION] ?? '') === 'netmap' &&
                ($rule[Mik::F_NAT_DST_ADDRESS] ?? '') === $ip_public &&
                ($rule[Mik::F_NAT_TO_ADDRESSES] ?? '') === $ip_local
            ) {
                $dstRuleId = $rule[Mik::F_NAT_ID];
            }

            // srcnat: приватный IP → публичный IP
            if (
                ($rule[Mik::F_NAT_CHAIN] ?? '') === 'srcnat' &&
                ($rule[Mik::F_NAT_ACTION] ?? '') === 'netmap' &&
                ($rule[Mik::F_NAT_SRC_ADDRESS] ?? '') === $ip_local &&
                ($rule[Mik::F_NAT_TO_ADDRESSES] ?? '') === $ip_public
            ) {
                $srcRuleId = $rule[Mik::F_NAT_ID];
            }
        }

        // ============================================================
        // DSTNAT правило (публичный → приватный)
        // ============================================================
        if ($dstRuleId) {
            $ok = $this->routerWriteOk('/ip/firewall/nat/set', [
                'numbers'      => $dstRuleId,
                'to-addresses' => $ip_local,
                'comment'      => $descr,
            ]);
            if (!$ok) {
                self::$messages[] = 'ERROR: ' . __('Failed to update dstnat rule | Ошибка обновления dstnat правила | Помилка оновлення dstnat правила');
                return false;
            }
        } else {
            $ok = $this->routerWriteOk('/ip/firewall/nat/add', [
                'chain'        => 'dstnat',
                'action'       => 'netmap',
                'dst-address'  => $ip_public,
                'to-addresses' => $ip_local,
                'comment'      => $descr,
            ]);
            if (!$ok) {
                self::$messages[] = 'ERROR: ' . __('Failed to create dstnat rule | Ошибка создания dstnat правила | Помилка створення dstnat правила');
                return false;
            }
        }

        // ============================================================
        // SRC NAT правило (приватный → публичный)
        // ============================================================
        if ($srcRuleId) {
            $ok = $this->routerWriteOk('/ip/firewall/nat/set', [
                'numbers'      => $srcRuleId,
                'to-addresses' => $ip_public,
                'comment'      => $descr,
            ]);
            if (!$ok) {
                self::$messages[] = 'ERROR: ' . __('Failed to update srcnat rule | Ошибка обновления srcnat правила | Помилка оновлення srcnat правила');
                return false;
            }
        } else {
            $ok = $this->routerWriteOk('/ip/firewall/nat/add', [
                'chain'        => 'srcnat',
                'action'       => 'netmap',
                'src-address'  => $ip_local,
                'to-addresses' => $ip_public,
                'comment'      => $descr,
            ]);
            if (!$ok) {
                self::$messages[] = 'ERROR: ' . __('Failed to create srcnat rule | Ошибка создания srcnat правила | Помилка створення srcnat правила');
                return false;
            }
        }

        $this->nat_rules = null;
        self::$messages[] = 'SUCCESS: ' . __('NAT 1:1 rule set | Правило NAT 1:1 установлено | Правило NAT 1:1 встановлено');
        return true;
    }


    
    /**
     * Проверяет существование NAT 1:1 для указанной пары IP
     *
     * @param string $ip_local  Приватный IP-адрес
     * @param string $ip_public Публичный IP-адрес
     * @return bool true если правила существуют
     */
    public function in_nat_11(string $ip_local, string $ip_public): bool
    {
        $this->ensureNatRules();
        $nat11 = $this->get_nat_11_by_ip($ip_local, $ip_public);
        return count($nat11) == 1;
    }
    
    
    
    /**
     * Удаляет правила NAT 1:1 для указанной пары IP
     *
     * @param string $ip_local  Приватный IP-адрес
     * @param string $ip_public Публичный IP-адрес
     * @return bool true в случае успеха
     */
    public function remove_nat_11(string $ip_local, string $ip_public): bool
    {
        if (!validate_ip($ip_local) || !validate_ip($ip_public)) {
            self::$messages[] = 'ERROR: ' . __('Invalid IP address | Неверный IP адрес | Недійсна IP адреса') . ' [' . $ip_local . '|' . $ip_public . ']';
            return false;
        }

        $this->ensureNatRules();

        $nat11 = $this->get_nat_11_by_ip($ip_local, $ip_public);

        if ($nat11 === null) {
            self::$messages[] = 'ERROR: ' . __('NAT 1:1 rules not found | Правила NAT 1:1 не найдены | Правила NAT 1:1 не знайдені');
            return false;
        }

        $dstRuleId = $nat11[Mik::F_NAT_DST][Mik::F_NAT_ID] ?? null;
        $srcRuleId = $nat11[Mik::F_NAT_SRC][Mik::F_NAT_ID] ?? null;

        if (empty($dstRuleId) || empty($srcRuleId)) {
            self::$messages[] = 'CRITICAL ERROR: ' . __('Rule ID not found | ID правила не найден | ID правила не знайдено');
            self::$messages[] = '<pre>'.print_r($nat11, true).'</pre>';
            return false;
        }

        $ok = true;
        $logMessages = [];

        // Удаление DSTNAT
        if ($this->routerWriteOk('/ip/firewall/nat/remove', ['numbers' => $dstRuleId])) {
            $logMessages[] = "DST rule [{$dstRuleId}] removed";
        } else {
            $ok = false;
            self::$messages[] = 'ERROR: ' . __('Failed to remove dstnat rule | Ошибка удаления dstnat правила | Помилка видалення dstnat правила');
        }

        // Удаление SRC NAT
        if ($this->routerWriteOk('/ip/firewall/nat/remove', ['numbers' => $srcRuleId])) {
            $logMessages[] = "SRC rule [{$srcRuleId}] removed";
        } else {
            $ok = false;
            self::$messages[] = 'ERROR: ' . __('Failed to remove srcnat rule | Ошибка удаления srcnat правила | Помилка видалення srcnat правила');
        }

        // Логирование и инвалидация кэша только если хотя бы одно удаление успешно
        if ($ok) {
            $this->nat_rules = null;
            self::$messages[] = 'SUCCESS: ' . __('NAT 1:1 rules removed | Правила NAT 1:1 удалены | Правила NAT 1:1 видалено');

            Controller::log(
                msg: 'TP[' . $this->TP[TP::F_ID] . '] ' . $this->TP[TP::F_TITLE] . "\n"
                    . implode("\n", $logMessages) . "\n"
                    . 'DST: ' . print_r($nat11[Mik::F_NAT_DST], true) . "\n"
                    . 'SRC: ' . print_r($nat11[Mik::F_NAT_SRC], true) . "\n",
                log_ip: true,
                log_filename: App::get_config('log_mik'),
            );
        }

        return $ok;
    }
    
    
    
    /**
     * Получает информацию о NAT 1:1 по приватному IP
     *
     * @param string $ip_local Приватный IP-адрес
     * @return array|null Массив с ключами 'dst' и 'src', содержащими полные записи правил,
     *                    или null если NAT 1:1 не найден
     */
    public function get_nat_11_by_local_ip(string $ip_local): ?array
    {
        if (!validate_ip($ip_local)) {
            self::$messages[] = 'ERROR: ' . __('Invalid IP address | Неверный IP адрес | Недійсна IP адреса');
            return null;
        }

        $nat11List = $this->get_nat_11();

        if (empty($nat11List)) {
            return null;
        }

        foreach ($nat11List as $pair) {
            $dst = $pair[Mik::F_NAT_DST];
            $src = $pair[Mik::F_NAT_SRC];

            $dstPrivate = $dst[Mik::F_NAT_TO_ADDRESSES] ?? '';
            $srcPrivate = $src[Mik::F_NAT_SRC_ADDRESS] ?? '';

            // В правильно сформированной паре оба поля равны приватному IP
            if ($dstPrivate === $ip_local || $srcPrivate === $ip_local) {
                return $pair;
            }
        }

        return null;
    }
    
    

    /**
     * Проверяет наличие и состояние NAT 1:1 для указанной пары IP-адресов
     *
     * @param string $ip_local  Приватный IP-адрес (PA::F_NET_IP)
     * @param string $ip_public Публичный IP-адрес (PA::F_NET_NAT11)
     * @return array{
     *          status: bool,
     *          msg: string,
     *          pair: array|null,
     *          enabled: bool|null
     *          }
     */
    function check_nat11(string $ip_local, string $ip_public): array
    {
        if (empty($ip_local)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не указан'),
                'pair' => null,
                'enabled' => null,
            ];
        }

        if (!validate_ip($ip_local)) {
            return [
                'status' => false,
                'msg' => __('IP адрес не верен'),
                'pair' => null,
                'enabled' => null,
            ];
        }

        if (empty($ip_public)) {
            return [
                'status' => false,
                'msg' => __('Публичный IP для NAT не указан'),
                'pair' => null,
                'enabled' => null,
            ];
        }

        if (!validate_ip($ip_public)) {
            return [
                'status' => false,
                'msg' => __('Публичный IP не верен'),
                'pair' => null,
                'enabled' => null,
            ];
        }

        $this->ensureNatRules();
        $pair = $this->get_nat_11_by_ip($ip_local, $ip_public);

        if ($pair === null) {
            return [
                'status' => false,
                'msg' => __('NAT 1:1 не найден'),
                'pair' => null,
                'enabled' => null,
            ];
        }

        // Проверяем, что оба правила активны
        $dst = $pair['dst'];
        $src = $pair['src'];
        $bothEnabled = !mikBool($dst[Mik::F_NAT_DISABLED] ?? false) && 
                       !mikBool($src[Mik::F_NAT_DISABLED] ?? false);

        return [
            'status' => $bothEnabled,
            'msg' => ($bothEnabled 
                ? __('NAT 1:1 найден и активен')
                : __('NAT 1:1 найден, но отключен')),
            'pair' => $pair,
            'enabled' => $bothEnabled,
        ];
    }
    


    /**
     * Генерирует HTML-код для отображения статуса NAT 1:1
     *
     * @param array{
     *          status: bool,
     *          msg: string,
     *          pair: array|null,
     *          enabled: bool|null
     *          } $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_nat11(array $result): string
    {
        // NAT не найден
        if ($result['enabled'] === null) {
            return self::render_simple_status(
                $result,
                src_false: Icons::SRC_RED,
                class_false: 'text-danger',
                msg: 'NAT 1:1 '.__('not found | не найден | не знайдений')
            );
        }

        // NAT найден, но отключен
        if (!$result['enabled']) {
            return self::render_simple_status(
                $result,
                src_false: Icons::SRC_RED,
                class_false: 'text-danger',
                msg: 'NAT 1:1 '.__('found, disabled | найден, отключён | знайдено, вимкнено')
            );
        }

        // NAT найден и активен
        $title = $result['msg'];

        // Добавляем комментарий из пары правил, если есть
        if ($result['pair'] !== null) {
            $dst = $result['pair'][Mik::F_NAT_DST];
            $src = $result['pair'][Mik::F_NAT_SRC];

            $dstComment = $dst[Mik::F_NAT_COMMENT] ?? '';
            $srcComment = $src[Mik::F_NAT_COMMENT] ?? '';
            $comment = 'dst: ' . $dstComment . "\n" . 'src: ' . $srcComment;

            $title .= "\n" . __('Comment | Комментарий | Коментар') . ': ' . "\n" . $comment;

            // Добавляем информацию о публичном/приватном IP
            $publicIp = $dst[Mik::F_NAT_DST_ADDRESS] ?? '';
            $privateIp = $dst[Mik::F_NAT_TO_ADDRESSES] ?? '';

            if (!empty($publicIp) && !empty($privateIp)) {
                $title .= "\n" . __('Public IP | Публичный IP | Публічний IP') . ': ' . $publicIp;
                $title .= "\n" . __('Private IP | Приватный IP | Приватний IP') . ': ' . $privateIp;
            }
        }

        return '<span class="text-success" title="' . h($title) . '">'
             . '<img src="' . Icons::SRC_OK . '" width="' . Icons::ICON_SIZE . '" height="' . Icons::ICON_SIZE . '" alt="[NAT]">'
             . ' NAT 1:1'
             . '</span>';
    }  
    
    
    
    
    public function get_nat_maskarade(): array {
        throw new \Exception('get_nat_maskarade: Не наисан');
    }
    
    
    
    public function get_nat_netmap(): array
    {
        $rules = $this->get_nat_rules();

        $result = [];

        foreach ($rules as $r) {
            if (
                ($r['chain'] ?? '') === 'dstnat' &&
                ($r['action'] ?? '') === 'netmap'
            ) {
                $result[] = [
                    'proto'        => $r['protocol'] ?? '',
                    'port_public'  => $r['dst-port'] ?? '',
                    'ip_local'     => $r['to-addresses'] ?? '',
                    'port_local'   => $r['to-ports'] ?? '',
                    'enabled'      => !mikBool($r['disabled'] ?? 'true'),
                    'comment'      => $r['comment'] ?? '',
                ];
            }
        }

        return $result;
    }
    
    

    public function set_nat_netmap(
        string $proto,
        string $port_public,
        string $ip_local,
        string $port_local,
        string $descr
    ): array {

        if (!validate_ip($ip_local)) {
            self::$messages[] = 'Неверный IP';
            return [];
        }

        $rules = $this->get_nat_rules();

        $ruleId = null;

        foreach ($rules as $r) {
            if (
                ($r['chain'] ?? '') === 'dstnat' &&
                ($r['action'] ?? '') === 'netmap' &&
                ($r['protocol'] ?? '') === $proto &&
                ($r['dst-port'] ?? '') === $port_public
            ) {
                $ruleId = $r['.id'];
                break;
            }
        }

        if ($ruleId) {
            $this->connector->exec('/ip/firewall/nat/set', [
                'numbers'      => $ruleId,
                'to-addresses' => $ip_local,
                'to-ports'     => $port_local,
                'comment'      => $descr,
            ]);
        } else {
            $this->connector->exec('/ip/firewall/nat/add', [
                'chain'        => 'dstnat',
                'protocol'     => $proto,
                'dst-port'     => $port_public,
                'action'       => 'netmap',
                'to-addresses' => $ip_local,
                'to-ports'     => $port_local,
                'comment'      => $descr,
            ]);
        }

        return [
            'proto'        => $proto,
            'port_public'  => $port_public,
            'ip_local'     => $ip_local,
            'port_local'   => $port_local,
            'comment'      => $descr,
        ];
    }    



    public function in_nat_netmap(
        ?string $proto = null,
        ?string $port_public = null,
        ?string $ip_local = null,
        ?string $port_local = null,
        ?string $descr = null
    ): bool {

        $list = $this->get_nat_netmap();

        foreach ($list as $r) {

            if ($proto !== null && $r['proto'] !== $proto) { continue; }
            if ($port_public !== null && $r['port_public'] !== $port_public) { continue; }
            if ($ip_local !== null && $r['ip_local'] !== $ip_local) { continue; }
            if ($port_local !== null && $r['port_local'] !== $port_local) { continue; }
            if ($descr !== null && $r['comment'] !== $descr) { continue; }

            return true;
        }

        return false;
    }    
    
    
    
    



    public const NAT_LOCAL_NETMAP_COMMENT       = 'NAT for local netmap';
    public const NAT_LOCAL_NETMAP_CHAIN         = 'srcnat';
    public const NAT_LOCAL_NETMAP_ACTION        = 'src-nat';
    public const NAT_LOCAL_NETMAP_OUT_INTERFACE = 'bridge_LAN';


    protected function build_nat_local_netmap_rule(
        string $src_subnet,
        string $dst_subnet,
        string $to_ip,
        bool $disabled = false
    ): array
    {
        return [
            'chain'         => self::NAT_LOCAL_NETMAP_CHAIN,
            'action'        => self::NAT_LOCAL_NETMAP_ACTION,
            'comment'       => self::NAT_LOCAL_NETMAP_COMMENT,
            'src-address'   => $src_subnet,
            'dst-address'   => $dst_subnet,
            'out-interface' => self::NAT_LOCAL_NETMAP_OUT_INTERFACE,
            'to-addresses'  => $to_ip,
            'disabled'      => $disabled ? Mik::ON : Mik::OFF,
        ];
    }



    public function get_nat_local_netmap(
        string $src_subnet,
        string $dst_subnet,
        string $to_ip
    ): ?array
    {
        $rules = $this->connector->exec('/ip/firewall/nat/print', [
            '?chain'         => self::NAT_LOCAL_NETMAP_CHAIN,
            '?action'        => self::NAT_LOCAL_NETMAP_ACTION,
            '?comment'       => self::NAT_LOCAL_NETMAP_COMMENT,
            '?src-address'   => $src_subnet,
            '?dst-address'   => $dst_subnet,
            '?to-addresses'  => $to_ip,
        ]);

        return $rules[0] ?? null;
    }



    public function in_nat_local_netmap(
        string $src_subnet,
        string $dst_subnet,
        string $to_ip
    ): bool
    {
        return $this->get_nat_local_netmap(
            src_subnet : $src_subnet,
            dst_subnet : $dst_subnet,
            to_ip      : $to_ip,
        ) !== null;
    }



    public function set_nat_local_netmap(
        string $src_subnet,
        string $dst_subnet,
        string $to_ip,
        bool $disabled = false
    ): array
    {
        $rule = $this->get_nat_local_netmap(
            src_subnet : $src_subnet,
            dst_subnet : $dst_subnet,
            to_ip      : $to_ip,
        );

        if ($rule) {

            $this->connector->exec('/ip/firewall/nat/set', [
                '.id'           => $rule['.id'],
                'disabled'      => $disabled ? Mik::ON : Mik::OFF,
                'out-interface' => self::NAT_LOCAL_NETMAP_OUT_INTERFACE,
            ]);

            return $this->get_nat_local_netmap(
                src_subnet : $src_subnet,
                dst_subnet : $dst_subnet,
                to_ip      : $to_ip,
            );
        }

        $add_data = $this->build_nat_local_netmap_rule(
            src_subnet : $src_subnet,
            dst_subnet : $dst_subnet,
            to_ip      : $to_ip,
            disabled   : $disabled,
        );

        $this->connector->exec('/ip/firewall/nat/add', $add_data);

        return $this->get_nat_local_netmap(
            src_subnet : $src_subnet,
            dst_subnet : $dst_subnet,
            to_ip      : $to_ip,
        );
    }



    public function del_nat_local_netmap(
        string $src_subnet,
        string $dst_subnet,
        string $to_ip
    ): bool
    {
        $rule = $this->get_nat_local_netmap(
            src_subnet : $src_subnet,
            dst_subnet : $dst_subnet,
            to_ip      : $to_ip,
        );

        if (!$rule) {
            return false;
        }

        $this->connector->exec('/ip/firewall/nat/remove', 
                [
                    '.id' => $rule['.id'],
                ]);

        return true;
    }

    

    /**
     * 
     * Конец блока NAT
     * ========================================================================
     * 
     */

    
    
    
    
}