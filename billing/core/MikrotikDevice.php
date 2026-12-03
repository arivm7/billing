<?php
/**
 *  Project : my.ri.net.ua
 *  File    : MikrotikDevice.php
 *  Path    : billing/core/MikrotikDevice.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 14 Jun 2026 21:56:27
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Description of MikrotikDevice.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



namespace billing\core;

use billing\core\base\Controller;
use billing\core\base\Model;
use billing\core\TMikrotikDeviceNAT;
use billing\core\TMikrotikDeviceDHCP;
use billing\core\TMikrotikDeviceAddressList;
use billing\core\TMikrotikDeviceARP;
use billing\core\TMikrotikDeviceIpAddress;
use config\Mik;
use config\tables\TP;
use config\Icons;
use RouterOS\Client;
use RouterOS\Query;

require_once DIR_LIBS . '/functions.php';

/**
 * Класс для работы с устройствами Mikrotik
 */
class MikrotikDevice extends NetworkDevice {

    const DEBUG_TIMERS = 1;
    
    const CONNECT_TIMEOUT  = 3; // Ожидание ответа при подключении
    const CONNECT_ATTEMPTS = 1; // количество попыток подключения
    const CONNECT_DELAY = 0;    // Задержка после попытки подключения
    const SOCKET_TIMEOUT = 3;   // сек — ожидание ответа после подключения


    use TMikrotikDeviceNAT;
    use TMikrotikDeviceDHCP;
    use TMikrotikDeviceAddressList;
    use TMikrotikDeviceARP;
    use TMikrotikDeviceIpAddress;
    
//    const NAT_UV_POSITION = 0;  // Позиция правил переадресации
//    const NAT_11_POSITION = 1;  // 1:1 NAT всегда сразу после них
    
    /**
     * [uptime] => 7w4d3h26m36s
     * [version] => 6.44.1 (stable)
     * [build-time] => Mar/13/2019 08:38:51
     * [factory-software] => 6.28
     * [free-memory] => 6750208
     * [total-memory] => 33554432
     * [cpu] => MIPS 24Kc V7.4
     * [cpu-count] => 1
     * [cpu-frequency] => 650
     * [cpu-load] => 3 %
     * [free-hdd-space] => 7532544
     * [total-hdd-space] => 16777216
     * [write-sect-since-reboot] => 14778
     * [write-sect-total] => 66960
     * [bad-blocks] => 0
     * [architecture-name] => smips
     * [board-name] => hAP lite
     * [platform] => MikroTik
     */
    private ?array $resource = null;
    
    /**
     * /system/identity
     * @var string
     */
    private string $hostname = '';
    
    /**
     * /ip/route/print'
     * ->where('dst-address', '0.0.0.0/0');
     * @var array
     */
    private ?array $gateways = null;
    
    private ?array $filter_rules = null;
    
    private ?array $ip_services = null;
    
    public Client $client;
    
    public static array $messages = [];

    public array $TP = [];
    
    
    
    /**
     * Создаёт объект подключения к микротику
     * Для подключения нужно передать или ID ехплощадки или массив параметров техплощадки.
     * @param int|null $tp_id -- ID техплощадки
     * @param array|null $tp -- Массив с параметрами техплощадки
     * @throws \Exception
     * @return false|MikroLink -- Возвращаемій объект.
     */
    public function __construct(?int $tp_id = null, ?array $tp = null, ?bool $ssl = null) {
        
        if (is_null($tp_id) && is_null($tp)) {
            throw new Exception('NetworkDevice::__construct -- ' 
                    . __('Technical site parameters not specified | Не указаны параметры техплощадки | Не вказано параметрів техмайданчика') . '. ' 
                    . __('You need to provide the ID of the technical site or the record of the technical site | Нужно передать ID техплощадки или запись техплощадки | Потрібно передати ID техмайданчика або запис техмайданчика'));
        }
        $model = new Model();
        if (!empty($tp) && is_array($tp)) {
            if (!empty($tp[TP::F_ID])) {
                /*
                 * имеющаяся ТП
                 */
                if (!$model->validate_id_tp($tp[TP::F_ID])) {
                    throw new Exception('NetworkDevice::__construct -- ' . __('Invalid technical site entry | Не верная запись техплощадки | Неправильний запис техмайданчика'));
                }
            } else {
                /*
                 * Новая ТП
                 */
                if (empty($tp[TP::F_MIK_IP]) || !validate_ip($tp[TP::F_MIK_IP])) {
                    throw new Exception('NetworkDevice::__construct -- ' . __('Не верный ip доступа к техплощадке'));
                }
                if (empty($tp[TP::F_MIK_PORT]) && empty($tp[TP::F_MIK_PORT_SSL])) {
                    throw new Exception('NetworkDevice::__construct -- ' . __('Не верный порт доступа к техплощадке'));
                }
                if (empty($tp[TP::F_MIK_LOGIN]) || empty($tp[TP::F_MIK_PASSWD])) {
                    throw new Exception('NetworkDevice::__construct -- ' . __('Не верные данные авторизации'));
                }
            }
            $this->TP = $tp;
        } else {
            if (!$model->validate_id(TP::TABLE, $tp_id, TP::F_ID)) {
                throw new Exception('NetworkDevice::__construct -- ' . __('Неверный id техплощадки'));
            }
            $this->TP = $model->get_tp($tp_id);
        }
        
        
        
        if (is_null($ssl)) {
            if (!empty($this->TP[TP::F_MIK_PORT_SSL])) { 
                $ssl = true; 
            } else { 
                $ssl = false; 
            }
        }
        
        $client = self::mik_connector(
                ip:     $this->TP[TP::F_MIK_IP],
                login:  $this->TP[TP::F_MIK_LOGIN],
                pass:   $this->TP[TP::F_MIK_PASSWD],
                port:   ($ssl ? $this->TP[TP::F_MIK_PORT_SSL] : $this->TP[TP::F_MIK_PORT]),
                ssl:    $ssl);
               
        if (!$client) {
            $ip = $this->TP[TP::F_MIK_IP] ?? '?';
            $messages = self::get_messages(); // очищает массив
            throw new \Exception(
                'Ошибка подключения к Mikrotik [' . $ip . ']' . PHP_EOL 
                . '<pre>' . print_r($messages, true) . '</pre>'
            );
        }
        
        $this->client = $client;
        
    }



    /**
     * Возвращает массив сообщений 
     * и очищает его.
     * @return type
     */
    public static function get_messages(): array {
        $messages = self::$messages;
        self::$messages = [];
        return $messages;
    }
    
    
    
    public static function mik_connector(string $ip, string $login, string $pass, int $port, bool $ssl): Client|false {

        set_error_handler(function($errno, $errstr) {
            throw new \RuntimeException($errstr, $errno);
        });

        /**
         * List of available configuration parameters
         * 
         * Parameter    	Type 	Default 	Description
         * host         	string          	(required) Address of Mikrotik RouterOS
         * user         	string          	(required) Username
         * pass         	string          	(required) Password
         * port         	int             	RouterOS API port number for access (if not set use 8728 or 8729 if SSL enabled)
         * ssl 	bool     	false 	Enabl           ssl support (if port is not set this parameter must change default port to ssl port)
         * ssl_options   	array 	details 	See https://www.php.net/manual/en/context.ssl.php
         * legacy       	bool 	false        	Устарело, будет удалено из версии 1.5.0: Поддержка устаревшей схемы авторизации (true - до 6.43, false - после 6.43)
         * timeout      	int 	10      	Max timeout for connecting to RouterOS (in seconds)
         * socket_timeout 	int 	30      	Максимальное время ожидания чтения из RouterOS (в секундах)
         * socket_blocking 	bool 	true    	Set blocking mode on a socket stream
         * socket_options 	array 	details 	See https://www.php.net/manual/en/context.socket.php
         * attempts     	int 	10      	Count of attempts to establish TCP session
         * delay        	int 	1       	Delay between attempts in seconds
         * ssh_port     	int 	22      	Number of SSH port for exporting configuration
         * ssh_timeout  	int 	30      	Max timeout from router via SSH (in seconds)
         * ssh_private_key 	string 	~/.ssh/id_rsa 	Full path to required private key
         */
        
        $start = microtime(true);
        
        try {
            $client = new Client([
                'host' => $ip,
                'user' => $login,
                'pass' => $pass,
                'port' => $port,
                'ssl'  => $ssl,
                'timeout' => self::CONNECT_TIMEOUT,         // Максимальное время ожидания подключения к RouterOS (в секундах)
                'attempts' => self::CONNECT_ATTEMPTS,       // Количество попыток установить TCP-сессию
                'delay' => self::CONNECT_DELAY,             // Задержка между попытками в секундах
                'socket_timeout' => self::SOCKET_TIMEOUT,   // Максимальное время ожидания чтения из RouterOS (в секундах)

            ]);
            
            $elapsed = round(microtime(true) - $start, 3);
            self::$messages[] = "Ok Connected to {$ip}:{$port} in {$elapsed}sec";
            return $client;

        } catch (\Throwable $e) {
            $elapsed = round(microtime(true) - $start, 3);
            self::$messages[] = __('Error connecting to device | Ошибка подключения к устройству | Помилка підключення до пристрою') . ': ' . ($ssl ? 'ssl':'plain') .'://' . $ip . ':' . $port . ' @' . $login ;
            self::$messages[] = "Error Connection to {$ip}:{$port} failed after {$elapsed}s";
            self::$messages[] = $e->getMessage();
            return false;
        } finally {
            restore_error_handler();
        }
    }
        
    
    
    private function routerRead(string $command, array $where = []): array
    {
        $query = new Query($command);

        foreach ($where as $key => $value) {
            if ($value === null) {
                continue;
            }

            $key = (string) $key;
            if (str_starts_with($key, '?')) {
                $key = substr($key, 1);
            }

            $query->where($key, (string) $value);
        }

        $response = $this->client
            ->query($query)
            ->read();

        return is_array($response) ? $response : [];
    }



    private function routerWrite(string $command, array $params = []): array
    {
        $query = new Query($command);

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $key = (string) $key;
            if ($key === '.id') {
                $key = 'numbers';
            }

            $query->equal($key, (string) $value);
        }

        $response = $this->client
            ->query($query)
            ->read();

        return is_array($response) ? $response : [];
    }



    private function routerWriteHasError(array $response): bool
    {
        return isset($response['after']['message']) || isset($response['!trap']) || isset($response['!fatal']);
    }



    private function routerWriteErrorMessage(array $response): string
    {
        if (isset($response['after']['message'])) {
            return (string) $response['after']['message'];
        }

        if (isset($response['!trap']['message'])) {
            return (string) $response['!trap']['message'];
        }

        if (isset($response['!fatal']['message'])) {
            return (string) $response['!fatal']['message'];
        }

        return print_r($response, true);
    }



    private function routerWriteOk(string $command, array $params = []): bool
    {
        try {
            $response = $this->routerWrite($command, $params);

            if ($this->routerWriteHasError($response)) {
                self::$messages[] = $command . ': ' . $this->routerWriteErrorMessage($response);
                return false;
            }

            return true;

        } catch (\Throwable $e) {
            self::$messages[] = $command . ': ' . $e->getMessage();
            return false;
        }
    }



    private function routerWriteReturnId(string $command, array $params = []): string|false
    {
        try {
            $response = $this->routerWrite($command, $params);

            if ($this->routerWriteHasError($response)) {
                self::$messages[] = $command . ': ' . $this->routerWriteErrorMessage($response);
                return false;
            }

            $id = $response['after']['ret'] ?? null;
            if (!is_string($id) || trim($id) === '') {
                throw new \UnexpectedValueException(
                    $command . ': RouterOS returned success without record id. Response: '
                    . print_r($response, true)
                );
            }

            return trim($id);

        } catch (\UnexpectedValueException $e) {
            throw $e;

        } catch (\Throwable $e) {
            self::$messages[] = $command . ': ' . $e->getMessage();
            return false;
        }
    }



    const F_PARSE_SUCCESS  = 'success';
    const F_PARSE_ID       = 'id';
    const F_PARSE_MESSAGE  = 'message';
    const F_PARSE_CATEGORY = 'category';
    
    /**
     * Разбирает ответ микротика при операциях изменяющих состояние и возвращает массив ответов
     * success определяется фактом отсутствия ошибки (message), а category — уточняет её класс.
     * @param array $response
     * @return array
     */
    private static function parse_response(array $response): array
    {
        $after = $response['after'] ?? [];

        $message = $after['message'] ?? null;
        $category = $after['category'] ?? null;
        $id = $after['ret'] ?? null;

        return [
            self::F_PARSE_SUCCESS  => $message === null,
            self::F_PARSE_ID       => $id,
            self::F_PARSE_MESSAGE  => $message,
            self::F_PARSE_CATEGORY => $category,
        ];
    }    
    
    
    
    /**
     *  /system resource print
     *                  uptime: 3h33m37s
     *                 version: 6.47.1 (stable)
     *              build-time: Jul/08/2020 12:34:22
     *      | factory-software: 6.36.1 | (v6) — это самая первая версия RouterOS, которая была установлена на вашем устройстве с завода.
     *      |  minimum-version: 6.45.9 | (v7) — это минимальная версия RouterOS, до которой можно откатить устройство в данный момент.
     *                                 | В более новых версиях RouterOS поле factory-software было переименовано в minimum-version
     *             free-memory: 115.0MiB
     *            total-memory: 256.0MiB
     *                     cpu: MIPS 1004Kc V2.15
     *               cpu-count: 4
     *           cpu-frequency: 880MHz
     *                cpu-load: 26%
     *          free-hdd-space: 3352.0KiB
     *         total-hdd-space: 16.3MiB
     * write-sect-since-reboot: 3860
     *        write-sect-total: 3860
     *              bad-blocks: 0%
     *       architecture-name: mmips
     *              board-name: hEX
     *                platform: MikroTik
     * 
     * @param $mik класс, подключенный к микротику
     * @param boolean $disconect_on_end
     * @return array
     */
    private function ensureResource(): void
    {
        if (!$this->resource) { 

            $response = $this->client
                ->query(new Query('/system/resource/print'))
                ->read();

            $this->resource = $response[0];

        }
    }
    
    
    
    public function get_cpu_count(): int {
        $this->ensureResource();
        return $this->resource['cpu-count'] ?? 0; // cpu-count: 4
    }

    public function get_cpu_frequency(): int {
        return self::parseFrequency($this->resource['cpu-frequency'] ?? 0); // cpu-frequency: 880MHz
    }

    public function get_cpu_load(): int {
        $this->ensureResource();
        return self::parsePercent($this->resource['cpu-load'] ?? 0); // cpu-load: 26%
    }

    public function get_cpu_name(): string {
        $this->ensureResource();
        return $this->resource['cpu'] ?? ''; // cpu: MIPS 1004Kc V2.15
    }

    public function get_factory(): string {
        $this->ensureResource();
        //  | factory-software: 6.36.1 | (v6) — это самая первая версия RouterOS, которая была установлена на вашем устройстве с завода.
        //  |  minimum-version: 6.45.9 | (v7) — это минимальная версия RouterOS, до которой можно откатить устройство в данный момент.
        //                             | В более новых версиях RouterOS поле factory-software было переименовано в minimum-version
        return $this->resource[Mik::F_RES_MINIMUM_VERSION] ?? $this->resource[Mik::F_RES_FACTORY_SOFTWARE] ?? ''; 
    }

    public function get_uptime(): int {
        $this->ensureResource();
        
        $pattern = '/(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?/';
        
        $uptime = $this->resource['uptime'];  // uptime: 3h33m37s

        if (!preg_match($pattern, $uptime, $m)) {
            return 0;
        }

        $weeks   = (int)($m[1] ?? 0);
        $days    = (int)($m[2] ?? 0);
        $hours   = (int)($m[3] ?? 0);
        $minutes = (int)($m[4] ?? 0);
        $seconds = (int)($m[5] ?? 0);

        return
            $weeks   * 7 * 24 * 3600 +
            $days    * 24 * 3600 +
            $hours   * 3600 +
            $minutes * 60 +
            $seconds;        
    }
    
    public function get_hdd_bad_blocks(): int {
        $this->ensureResource();
        return self::parsePercent($this->resource[Mik::F_RES_BAD_BLOCKS] ?? 0);  // bad-blocks: 0%
    }

    public function get_hdd_free(): int {
        $this->ensureResource();
        return self::parseSize($this->resource[Mik::F_RES_FREE_HDD_SPACE] ?? 0);  // free-hdd-space: 3352.0KiB
    }

    public function get_hdd_total(): int {
        $this->ensureResource();
        return self::parseSize($this->resource[Mik::F_RES_TOTAL_HDD_SPACE] ?? 0);  // total-hdd-space: 16.3MiB
    }
    
    public function get_memory_total(): int {
        $this->ensureResource();
        return self::parseSize($this->resource[Mik::F_RES_TOTAL_MEM] ?? 0);  // total-memory: 256.0MiB
    }

    public function get_memory_free(): int {
        $this->ensureResource();
        return self::parseSize($this->resource[Mik::F_RES_FREE_MEM] ?? 0);  // free-memory: 115.0MiB
    }



    public function get_state(): array {
        // $this->ensureResource();
        return  [
            Mik::F_RES_UPTIME           => $this->get_uptime(),         // *          uptime: 3h33m37s
            Mik::F_RES_TOTAL_MEM        => $this->get_memory_total(),   // *    total-memory: 256.0MiB
            Mik::F_RES_FREE_MEM         => $this->get_memory_free(),    // *     free-memory: 115.0MiB
            Mik::F_RES_CPU_LOAD         => $this->get_cpu_load(),       // *        cpu-load: 26%
            Mik::F_RES_TOTAL_HDD_SPACE  => $this->get_hdd_total(),      // * total-hdd-space: 16.3MiB
            Mik::F_RES_FREE_HDD_SPACE   => $this->get_hdd_free(),       // *  free-hdd-space: 3352.0KiB
            Mik::F_RES_BAD_BLOCKS       => $this->get_hdd_bad_blocks(), // *      bad-blocks: 0%
            
            Mik::F_RES_FREE_MEM_PERCENT => (int) (100 * $this->get_memory_free() / $this->get_memory_total()),
            Mik::F_RES_FREE_HDD_SPACE_PERCENT  => (int) (100 * $this->get_hdd_free() / $this->get_hdd_total()),
        ];
        
    }



    public function get_description(): array {
        $this->ensureResource();
        return [
            Mik::F_RES_PLATFORM          => $this->resource[Mik::F_RES_PLATFORM] ?? '',          // *          platform: MikroTik
            Mik::F_RES_BOARD_NAME        => $this->resource[Mik::F_RES_BOARD_NAME] ?? '',        // *        board-name: hEX
            Mik::F_RES_CPU_NAME          => $this->resource[Mik::F_RES_CPU_NAME] ?? '',          // *               cpu: MIPS 1004Kc V2.15
            Mik::F_RES_CPU_COUNT         => $this->resource[Mik::F_RES_CPU_COUNT] ?? '',         // *         cpu-count: 9
            Mik::F_RES_CPU_FREQUENCY     => $this->resource[Mik::F_RES_CPU_FREQUENCY] ?? '',     // *     cpu-frequency: 1000MHz            
            Mik::F_RES_ARCHITECTURE_NAME => $this->resource[Mik::F_RES_ARCHITECTURE_NAME] ?? '', // * architecture-name: mmips
            Mik::F_RES_VERSION           => $this->resource[Mik::F_RES_VERSION] ?? '',           // *           version: 6.47.1 (stable)
            Mik::F_RES_FACTORY_SOFTWARE  => $this->get_factory(),                                // *  factory-software: 6.36.1
        ];
    }



    public function get_gateways(): array
    {
        if (empty($this->gateways)) {
            try {
                
                $query = (new Query('/ip/route/print'))
                        ->where('dst-address', '0.0.0.0/0');
                
                $this->gateways = $this->client
                        ->query($query)
                        ->read();
                
                if (empty($this->gateways)) {
                    self::$messages[] = __('There are no default routes in the /ip/route table | В таблице /ip/route отсутствуют маршруты по умолчанию | У таблиці /ip/route відсутні маршрути за замовчуванням');
                }
            } catch (\Throwable $e) {
                $this->gateways = [];
                self::$messages[] = __('Error getting default routes | Ошибка получения маршрутов по умолчанию | Помилка отримання маршрутів за замовчуванням');
                self::$messages[] = $e->getMessage();
            }
        }
        return $this->gateways;
    }    

    
    
    public function get_hostname(): string {
        if (empty($this->hostname)) {
            try {
                $query = new Query('/system/identity/print');
                $response = $this->client->query($query)->read();
                if (empty($response)) {
                    self::$messages[] = __('RouterOS returned empty response identity | RouterOS вернул пустой ответ identity | RouterOS повернув порожню відповідь identity');
                    $this->hostname = '';
                } else {
                    $this->hostname = $response[0]['name'] ?? '';
                }
            } catch (\Throwable $e) {
                self::$messages[] = __('Hostname request error | Ошибка запроса имени хоста | Помилка запиту імені хоста');
                self::$messages[] = $e->getMessage();
                $this->hostname = '';
            }
        }
        return $this->hostname;
    }

    

    public function get_interfaces(): array {
        return $this->routerRead('/interface/print');
    }



    
    
    
    
    public function get_interface_lists(?bool $dynamic = null): array {
        $rows = $this->routerRead('/interface/list/print');
        $lists = [];
        foreach ($rows as $row) {
            $match =
                (is_null($dynamic) ? true : (mikBool($row['dynamic']) === $dynamic));
            
            if ($match) {
                $lists[] = $row;
            }
        }
        return $lists;
    }

    public function get_interface_list_members(): array {
        return $this->routerRead('/interface/list/member/print');
    }




























    // [chain] => input
    // [action] => drop
    // [protocol] => tcp
    // [dst-port] => 2000,67,68,123,3784,4784,443,161,8081,2828,1900
    // [invalid] => false
    // [dynamic] => false
    // [comment] => btest (2000), dhcp (67)
    public function get_filer_rules(
            ?string $chain = null,
            ?string $action = null,
            ?string $protocol = null,
            ?string $dstport = null,
            ?bool   $invalid = null,
            ?bool   $dynamic = null,
            ?string $comment = null
    ): array {
        $this->ensureFilterRules();
        if  (!empty($chain) || !empty($action) || !empty($protocol) || !empty($dstport) || !is_null($invalid) || !is_null($dynamic) || !empty($comment))
        {
            $rules = [];
            foreach ($this->filter_rules as $rule) {
                $match =
                    (!empty($chain)    ? $rule['chain']    == $chain    : true) &&
                    (!empty($action)   ? $rule['action']   == $action   : true) &&
                    (!empty($protocol) ? $rule['protocol'] == $protocol : true) &&
                    (!empty($dstport)  ? $rule['dstport']  == $dstport  : true) &&
                    (!empty($invalid)  ? mikBool($rule['invalid']) == $invalid : true) &&
                    (!empty($dynamic)  ? mikBool($rule['dynamic']) == $dynamic : true) &&
                    // compare only the beginning of the comment        
                    (!empty($comment)  ? strpos($rule['comment'], $comment) === 0 : true);                    
                if ($match) {
                    $rules[] = $rule;
                }
            }
            return $rules;
        }
        else {
            return $this->filter_rules;
        }
    }

    
    
    public function get_filer_input(
            ?string $action = null,
            ?string $protocol = null,
            ?string $dstport = null,
            ?string $invalid = null,
            ?string $dynamic = null,
            ?string $comment = null
    ): array 
    {
        // [chain] => input
        // [action] => drop
        // [protocol] => tcp
        // [dst-port] => 2000,67,68,123
        // [invalid] => false
        // [dynamic] => false
        // [comment] => btest (2000), dhcp (67)
        return $this->get_filer_rules(chain: 'input', action: $action, protocol: $protocol, dstport: $dstport, invalid: $invalid, dynamic: $dynamic, comment: $comment);
    }


    
    /**
     * Возвращает .id первого найденного правила
     * @param string $comment
     * @return string|null
     */
    public function get_filter_id(string $comment): string|null {
        $this->ensureFilterRules();
        foreach ($this->filter_rules as $rule) {
            $ruleComment = (string)($rule['comment'] ?? '');
            if (str_starts_with($ruleComment, $comment)) {
                return $rule['.id'];
            }
        }
        return null;
    }
    
    
    
    public function add_filter(
            ?string $chain = null,
            ?string $protocol = null,
            ?string $in_interface_ist = null,
            ?string $dstports = null,
            ?string $invalid = null,
            ?string $dynamic = null,
            ?string $action = null,
            ?string $comment = null): bool
    {
        return $this->filter_add([
            'chain'             => $chain,
            'protocol'          => $protocol,
            'in-interface-list' => $in_interface_ist,
            'dst-port'          => $dstports,
            'action'            => $action,
            'comment'           => $comment,
        ]);
    }



    public function get_nat_uv(): array {
        
    }



    public function interface_list_add(string $name): bool
    {
        return $this->routerWriteOk('/interface/list/add', ['name' => $name]);
    }



    public function interface_list_member_add(string $interface, string $list): bool
    {
        return $this->routerWriteOk('/interface/list/member/add', [
            'interface' => $interface,
            'list' => $list,
        ]);
    }



    public function interface_list_member_remove(string $id): bool
    {
        return $this->routerWriteOk('/interface/list/member/remove', ['.id' => $id]);
    }



    public function get_neighbor_discovery_settings(): array
    {
        return $this->routerRead('/ip/neighbor/discovery-settings/print');
    }



    public function set_neighbor_discovery_interface_list(string $list): bool
    {
        return $this->routerWriteOk('/ip/neighbor/discovery-settings/set', [
            'discover-interface-list' => $list,
        ]);
    }



    public function ip_service_set(string $id, int $port, ?string $certificate = null): bool
    {
        $params = [
            '.id' => $id,
            'port' => $port,
        ];

        if ($certificate !== null && trim($certificate) !== '') {
            $params['certificate'] = trim($certificate);
        }

        return $this->routerWriteOk('/ip/service/set', $params);
    }



    public function ip_service_enable(string $id): bool
    {
        return $this->routerWriteOk('/ip/service/enable', ['.id' => $id]);
    }



    public function ip_service_disable(string $id): bool
    {
        return $this->routerWriteOk('/ip/service/disable', ['.id' => $id]);
    }



    public function filter_remove(string $id): bool
    {
        return $this->routerWriteOk('/ip/firewall/filter/remove', ['.id' => $id]);
    }



    public function filter_add(array $rule): bool
    {
        return $this->routerWriteOk('/ip/firewall/filter/add', $rule);
    }



    public function get_ip_services() {
        $this->ensureIpServices();
        return $this->ip_services;
    }



    public function is_bridge(): bool {
        throw new Exception();
    }

    public function is_gateway(string $ip): bool {
        throw new Exception();
    }

    public function is_tp(): bool {
        throw new Exception();
    }




    
    
    public function get_ip_services_ports(): array
    {
        $this->ensureIpServices();
        $ports = [];
        foreach ($this->ip_services as $service) {
            if (!self::is_ip_service_enabled($service)) { 
                continue; 
            }
            if (!empty($service['port'])) { 
                $ports[] = (int)$service['port']; 
            }
        }
        $ports = array_values(array_unique($ports));
        sort($ports);
        return $ports;
    }


    public function get_ip_services_allowed_networks(): array
    {
        $this->ensureIpServices();
        $nets = [];
        foreach ($this->ip_services as $service) {

            if (!self::is_ip_service_enabled($service)) {
                continue;
            }

            $addr = trim($service['address'] ?? '');

            // пусто = открыт всем
            if ($addr === '') {
                return ['0.0.0.0/0'];
            }

            foreach (explode(',', $addr) as $net) {
                $net = trim($net);
                if ($net !== '') {
                    $nets[] = $net;
                }
            }
        }

        $nets = array_values(array_unique($nets));
        sort($nets);

        return $nets;
    }


    private static function is_ip_service_enabled(array $service): bool
    {
        // [dynamic] => false
        if ($service['disabled'] == Mik::ON) {
            return false;
        }
        
        // [invalid] => false
        if ($service['invalid'] == Mik::ON) {
            return false;
        }
        
        // динамическое текущее подключение
        // [disabled] => false
        if (($service['dynamic'] == Mik::ON) && !empty($service['connection'])) { 
            return false;
        }
        return true;
    }


    
    
    
    
    public function get_services(): array
    {
        $services = $this->routerRead('/ip/service/print');
        
        return array_values(array_filter(
            $services,
            static fn(array $service): bool =>
                !mikBool($service['dynamic'] ?? false)
        ));
    }        
        
        

    
    
    
    
    
    public function get_certificates(): array {
        return $this->routerRead('/certificate/print');
    }

    public function get_certificate(string $name): array {
        return $this->routerRead('/certificate/print', ['name' => $name]);
    }

    public function del_certificate(string $id): bool {
        return $this->routerWriteOk('/certificate/remove', ['.id' => $id]);
    }

    public function add_certificate(
            string $name,
            int    $key_size = 2048,
            string $key_usage = 'tls-server',
            string $trusted = 'yes',
            int    $days_valid = 1825,
            string $country = 'UA',
            string $state = 'UA',
            string $locality = 'Kiev',
            string $organization = 'RI-Network',
            string $unit = 'Tech'): false|string
    {
        return $this->routerWriteReturnId('/certificate/add', [
            'name' => $name,
            'common-name' => $name,
            'key-size' => $key_size,
            'key-usage' => $key_usage,
            'trusted' => $trusted,
            'days-valid' => $days_valid,
            'country' => $country,
            'state' => $state,
            'locality' => $locality,
            'organization' => $organization,
            'unit' => $unit,
        ]);
    }

    function certificate_sign(string $name): bool {
        return $this->routerWriteOk('/certificate/sign', ['number' => $name]);
    }
    

    public static function is_certificate_signed(array $cert): bool
    {
        return
            !empty($cert['serial-number'])
            && !empty($cert['fingerprint'])
            && !empty($cert['invalid-before'])
            && !empty($cert['invalid-after']);
    }    
    
    
    
    
    
    


    public function validate_filter_dns(): bool {
        throw new Exception();
    }

    public function validate_filter_flood(): bool {
        throw new Exception();
    }

    public function validate_filter_forward(): bool {
        throw new Exception();
    }

    public function validate_filter_hackers(): bool {
        throw new Exception();
    }

    public function validate_filter_input(): bool {
        throw new Exception();
    }

    public function validate_filter_output(): bool {
        throw new Exception();
    }
    
    

    private static function parseSize(string $value): int
    {
        if (!preg_match('/([\d.]+)\s*(B|KiB|MiB|GiB)/i', $value, $m)) {
            return (int)$value;
        }

        $number = (float)$m[1];
        $unit   = strtoupper($m[2]);

        return match ($unit) {
            'B'   => (int)$number,
            'KIB' => (int)($number * 1024),
            'MIB' => (int)($number * 1024 ** 2),
            'GIB' => (int)($number * 1024 ** 3),
            default => (int)$number,
        };
    }    
    

    
    private static function parsePercent(string $value): int
    {
        return (int)str_replace('%', '', trim($value));
    }


    
    private static function parseFrequency(string $value): int
    {
        if (!preg_match('/(\d+)\s*MHz/i', $value, $m)) {
            return (int)$value;
        }

        return (int)$m[1];
    }
    
    
    
    private function ensureIpServices(): bool
    {
        if (empty($this->ip_services)) { 
            $ipServices = $this->routerRead('/ip/service/print');

            if (!$ipServices) {
                self::$messages[] = 'SERVICES пусты или не получены';
                $this->ip_services = [];
                return false;
            }
            $this->ip_services = $ipServices;
        }
        return true;
    }    


    
    private function ensureFilterRules(): bool
    {
        if (empty($this->filter_rules)) { 
            $rules = $this->routerRead('/ip/firewall/filter/print');

            if (!$rules) {
                self::$messages[] = 'Filter rules пусты или не получены';
                return false;
            }
            
            $this->filter_rules = $rules;
        }
        return true;
    }    
    
    
    
    public static function render_simple_status(
        array   $result, 
        string  $src_true    = Icons::SRC_OK, 
        string  $src_false   = Icons::SRC_ERROR, 
        ?int    $icon_height = Icons::ICON_SIZE,
        ?int    $icon_width  = Icons::ICON_SIZE,
        string  $class_true  = 'text-success',
        string  $class_false = 'text-danger',
        ?string $msg         = null,
    ): string
    {
        if ($result['status']) {
            $class = $class_true;
            $src = $src_true;
            $alt = '[OK]';
        } else {
            $class = $class_false;
            $src = $src_false;
            $alt = '[ERROR]';
        }

        return 
            '<span class="' . $class . '" '
            . (!empty($result['msg']) ? 'title="' . h($result['msg']) . '">' : '')
            . '<img src="' . $src . '" '
            . ($icon_width ? 'width="' . $icon_width . '"' : '')
            . ($icon_height ? 'height="' . $icon_height . '"' : '')
            . ' alt="' . $alt . '">'
            . (!empty($msg) ? " {$msg}" : "")
            . '</span>';
    }
    


    /**
     * Проверяет наличие IP-адреса в адрес-листе ABON на устройстве
     *
     * @param string $ip Проверяемый IP-адрес
     * @return array{status: bool, msg: string}
     *         status - true если IP найден в ABON
     *         msg - краткое сообщение для отображения
     */
    function check_abon_status(string $ip): array
    {
        if (empty($ip)) {
            $status = false;
            $msg = 'ERROR: ' . __('IP адрес не указан');
        } elseif (!validate_ip($ip)) {
            $status = false;
            $msg = 'ERROR: ' . __('IP адрес не верен');
        } else {
            $status = $this->in_address_list_abon(ip: $ip, ena: 1);
            $msg = ($status
                ? 'OK: ' . __('IP address exists and is active | IP адрес есть и активен | IP адреса є і активний')
                : 'ERROR: ' . __('IP address not found in ABON | IP адрес не найден в ABON | IP адреса не знайдено в ABON')
            );            
        }
        return [
            'status' => $status,
            'msg' => $msg,
        ];
    }    



    /**
     * Генерирует HTML-код для отображения статуса проверки ABON
     *
     * @param array{status: bool, msg: string} $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_abon_status(array $result): string
    {
        return self::render_simple_status($result,
                        src_true: Icons::SRC_ICON_MIK_ABON_IP_ON,
                        src_false: Icons::SRC_ICON_MIK_ABON_IP_OFF_RED,
                );
    }



    /**
     * Проверяет наличие IP-адреса в адрес-листе TRUSTED на устройстве
     *
     * @param string $ip Проверяемый IP-адрес
     * @param bool $ipTrusted Флаг PA::F_NET_IP_TRUSTED из прайсового фрагмента
     * @return array{status: bool, msg: string}
     *         status - состояние флага долно чётко соответствовать наличию адреса в таблице.
     *         msg - краткое сообщение, коментарий к статусу
     */
    function check_trusted_status(string $ip, bool $ipTrusted): array
    {
        if (empty($ip)) {
            $status = false;
            $msg = 'ERROR: ' . __('IP адрес не указан');
        } elseif (!validate_ip($ip)) {
            $status = false;
            $msg = 'ERROR: ' . __('IP адрес не верен');
        } else {
            $status = $ipTrusted === $this->in_address_list_trusted($ip, ena: 1);
            $msg =  ($status
                        ? 'OK: ' . __('Статус верен')
                        : 'ERROR: ' . __('Статус на устройстве не соответвует статусу в билинге')
                    );
        }
        return [
            'status' => $status,
            'msg' => $msg,
        ];
    }

    
    
    /**
     * Генерирует HTML-код для отображения статуса проверки TRUSTED
     *
     * @param array{status: bool, msg: string} $result
     * @return string HTML-код с иконкой и всплывающей подсказкой
     */
    public static function render_trusted_status(array $result): string
    {
        return self::render_simple_status($result);
    }    

    
    
    

    /**
     *  =======================================================================
     *  НАЧАЛО
     *  /interface print stats
     */
    
    

    /**
     * Получает статистику интерфейсов из RouterOS
     * 
     * Команда: /interface print stats
     * 
     * Возвращает массив со статистикой для каждого интерфейса:
     * [
     *   [
     *     'name' => 'ether1',
     *     'rx-byte' => 123456789,
     *     'tx-byte' => 987654321,
     *     'rx-packet' => 123456,
     *     'tx-packet' => 987654,
     *     'rx-drop' => 0,
     *     'tx-drop' => 0,
     *     'rx-error' => 0,
     *     'tx-error' => 0,
     *     'rx-queue-drop' => 0,
     *     'tx-queue-drop' => 0,
     *     // ... другие поля
     *   ],
     *   ...
     * ]
     * 
     * @return array Массив со статистикой интерфейсов
     */
    public function get_interfaces_stats(): array
    {
        try {
            $response = $this->routerRead('/interface/print', ['stats' => null]);

            // Если ответ пустой или не массив
            if (empty($response) || !is_array($response)) {
                self::$messages[] = __('No interface statistics received | Не получена статистика интерфейсов | Не отримано статистику інтерфейсів');
                return [];
            }

            // Нормализуем данные
            $stats = [];
            foreach ($response as $row) {
                $normalized = $this->normalizeInterfaceStats($row);
                if ($normalized !== null) {
                    $stats[] = $normalized;
                }
            }

            return $stats;

        } catch (\Throwable $e) {
            self::$messages[] = __('Error getting interface statistics | Ошибка получения статистики интерфейсов | Помилка отримання статистики інтерфейсів');
            self::$messages[] = $e->getMessage();
            return [];
        }
    }

    /**
     * Нормализует запись статистики интерфейса
     * 
     * @param array $row Сырая запись из RouterOS
     * @return array|null Нормализованная запись или null
     */
    private function normalizeInterfaceStats(array $row): ?array
    {
        // Проверяем наличие обязательных полей
        if (empty($row['name']) && empty($row['.id'])) {
            return null;
        }

        return [
            // Идентификаторы
            '.id' => $row['.id'] ?? null,
            'name' => $row['name'] ?? '',
            'type' => $row['type'] ?? '',
            'mtu' => isset($row['mtu']) ? (int)$row['mtu'] : null,
            'running' => mikBool($row['running'] ?? false),
            'disabled' => mikBool($row['disabled'] ?? false),
            'comment' => $row['comment'] ?? '',

            // Статистика RX (приём)
            'rx-byte' => isset($row['rx-byte']) ? (int)$row['rx-byte'] : 0,
            'rx-packet' => isset($row['rx-packet']) ? (int)$row['rx-packet'] : 0,
            'rx-drop' => isset($row['rx-drop']) ? (int)$row['rx-drop'] : 0,
            'rx-error' => isset($row['rx-error']) ? (int)$row['rx-error'] : 0,
            'rx-queue-drop' => isset($row['rx-queue-drop']) ? (int)$row['rx-queue-drop'] : 0,
            'rx-queue-drop-avg' => isset($row['rx-queue-drop-avg']) ? (int)$row['rx-queue-drop-avg'] : 0,

            // Статистика TX (передача)
            'tx-byte' => isset($row['tx-byte']) ? (int)$row['tx-byte'] : 0,
            'tx-packet' => isset($row['tx-packet']) ? (int)$row['tx-packet'] : 0,
            'tx-drop' => isset($row['tx-drop']) ? (int)$row['tx-drop'] : 0,
            'tx-error' => isset($row['tx-error']) ? (int)$row['tx-error'] : 0,
            'tx-queue-drop' => isset($row['tx-queue-drop']) ? (int)$row['tx-queue-drop'] : 0,
            'tx-queue-drop-avg' => isset($row['tx-queue-drop-avg']) ? (int)$row['tx-queue-drop-avg'] : 0,

            // Дополнительные параметры
            'fp-rx-byte' => isset($row['fp-rx-byte']) ? (int)$row['fp-rx-byte'] : 0,
            'fp-tx-byte' => isset($row['fp-tx-byte']) ? (int)$row['fp-tx-byte'] : 0,
            'fp-rx-packet' => isset($row['fp-rx-packet']) ? (int)$row['fp-rx-packet'] : 0,
            'fp-tx-packet' => isset($row['fp-tx-packet']) ? (int)$row['fp-tx-packet'] : 0,

            // Скорость и дуплекс
            'speed' => isset($row['speed']) ? (int)$row['speed'] : null,
            'duplex' => $row['duplex'] ?? '',
            'auto-negotiation' => mikBool($row['auto-negotiation'] ?? false),

            // Для bridge/VLAN
            'master-port' => $row['master-port'] ?? '',
            'default-name' => $row['default-name'] ?? '',

            // Вычисляемые поля
            'rx-byte-human' => format_bytes((int)($row['rx-byte'] ?? 0)),
            'tx-byte-human' => format_bytes((int)($row['tx-byte'] ?? 0)),
            'total-byte' => ((int)($row['rx-byte'] ?? 0)) + ((int)($row['tx-byte'] ?? 0)),
            'total-packet' => ((int)($row['rx-packet'] ?? 0)) + ((int)($row['tx-packet'] ?? 0)),
            'total-drop' => ((int)($row['rx-drop'] ?? 0)) + ((int)($row['tx-drop'] ?? 0)),
            'total-error' => ((int)($row['rx-error'] ?? 0)) + ((int)($row['tx-error'] ?? 0)),
            'is_active' => mikBool($row['running'] ?? false) && !mikBool($row['disabled'] ?? false),
        ];
    }

    /**
     * Получает агрегированную статистику по всем интерфейсам
     * 
     * @return array Суммарная статистика
     */
    public function get_interfaces_stats_summary(): array
    {
        $stats = $this->get_interfaces_stats();

        if (empty($stats)) {
            return [
                'total_interfaces' => 0,
                'active_interfaces' => 0,
                'total_rx_bytes' => 0,
                'total_tx_bytes' => 0,
                'total_rx_packets' => 0,
                'total_tx_packets' => 0,
                'total_drops' => 0,
                'total_errors' => 0,
            ];
        }

        $summary = [
            'total_interfaces' => count($stats),
            'active_interfaces' => 0,
            'total_rx_bytes' => 0,
            'total_tx_bytes' => 0,
            'total_rx_packets' => 0,
            'total_tx_packets' => 0,
            'total_drops' => 0,
            'total_errors' => 0,
        ];

        foreach ($stats as $iface) {
            if ($iface['is_active']) {
                $summary['active_interfaces']++;
            }

            $summary['total_rx_bytes'] += $iface['rx-byte'];
            $summary['total_tx_bytes'] += $iface['tx-byte'];
            $summary['total_rx_packets'] += $iface['rx-packet'];
            $summary['total_tx_packets'] += $iface['tx-packet'];
            $summary['total_drops'] += $iface['total-drop'];
            $summary['total_errors'] += $iface['total-error'];
        }

        // Добавляем человекочитаемые форматы
        $summary['total_rx_bytes_human'] = format_bytes($summary['total_rx_bytes']);
        $summary['total_tx_bytes_human'] = format_bytes($summary['total_tx_bytes']);
        $summary['total_bytes_human'] = format_bytes($summary['total_rx_bytes'] + $summary['total_tx_bytes']);

        return $summary;
    }
    
    

    /**
     * Получает статистику для конкретного интерфейса
     * 
     * @param string $name Имя интерфейса
     * @return array|null Статистика интерфейса или null
     */
    public function get_interface_stats(string $name): ?array
    {
        $stats = $this->get_interfaces_stats();

        foreach ($stats as $iface) {
            if ($iface['name'] === $name) {
                return $iface;
            }
        }

        return null;
    }
    
    

    /**
     * Получает топ интерфейсов по трафику
     * 
     * @param string $sort_by Поле для сортировки (rx-byte, tx-byte, total-byte)
     * @param int $limit Количество интерфейсов в топе
     * @return array Отсортированный список интерфейсов
     */
    public function get_interfaces_top(string $sort_by = 'total-byte', int $limit = 10): array
    {
        $stats = $this->get_interfaces_stats();

        if (empty($stats)) {
            return [];
        }

        // Сортировка по указанному полю
        usort($stats, function($a, $b) use ($sort_by) {
            return ($b[$sort_by] ?? 0) <=> ($a[$sort_by] ?? 0);
        });

        return array_slice($stats, 0, $limit);
    }
    
    

    /**
     * Генерирует HTML для отображения статистики интерфейсов
     * 
     * @param array $stats Массив статистики интерфейсов
     * @return string HTML-код таблицы
     */
    public static function render_interfaces_stats_html(array $stats): string
    {
        if (empty($stats)) {
            return '<p class="text-muted">' . __('Нет данных о интерфейсах | Нет данных о интерфейсах | Немає даних про інтерфейси') . '</p>';
        }

        $html = '<table class="table table-striped table-hover table-bordered table-sm">';
        $html .= '<thead>';
        $html .= '<tr>';
        $html .= '<th>' . __('Интерфейс | Интерфейс | Інтерфейс') . '</th>';
        $html .= '<th>' . __('Статус | Статус | Статус') . '</th>';
        $html .= '<th>' . __('RX байт | RX байт | RX байт') . '</th>';
        $html .= '<th>' . __('TX байт | TX байт | TX байт') . '</th>';
        $html .= '<th>' . __('RX пакеты | RX пакеты | RX пакети') . '</th>';
        $html .= '<th>' . __('TX пакеты | TX пакеты | TX пакети') . '</th>';
        $html .= '<th>' . __('Дропы | Дропы | Дропи') . '</th>';
        $html .= '<th>' . __('Ошибки | Ошибки | Помилки') . '</th>';
        $html .= '</tr>';
        $html .= '</thead>';
        $html .= '<tbody>';

        foreach ($stats as $iface) {
            $status = $iface['is_active'] 
                ? '<span class="text-success">' . __('Активен | Активен | Активний') . '</span>'
                : '<span class="text-danger">' . __('Отключен | Отключен | Вимкнено') . '</span>';

            $html .= '<tr>';
            $html .= '<td><span class="font-monospace">' . h($iface['name'] ?? '') . '</span></td>';
            $html .= '<td>' . $status . '</td>';
            $html .= '<td class="text-end">' . h($iface['rx-byte-human'] ?? '0') . '</td>';
            $html .= '<td class="text-end">' . h($iface['tx-byte-human'] ?? '0') . '</td>';
            $html .= '<td class="text-end">' . number_format($iface['rx-packet'] ?? 0, 0, '.', ' ') . '</td>';
            $html .= '<td class="text-end">' . number_format($iface['tx-packet'] ?? 0, 0, '.', ' ') . '</td>';
            $html .= '<td class="text-end">' . number_format($iface['total-drop'] ?? 0, 0, '.', ' ') . '</td>';
            $html .= '<td class="text-end">' . number_format($iface['total-error'] ?? 0, 0, '.', ' ') . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody>';
        $html .= '</table>';

        return $html;
    }
    

    
    /**
     *  КОНЕЦ
     *  /interface print stats
     *  =======================================================================
     */
    
    

    
}
