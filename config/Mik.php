<?php
/*
 *  Project : my.ri.net.ua
 *  File    : Mik.php
 *  Path    : config/Mik.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 19 Sep 2025 16:01:30
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace config;

/**
 * Константы относящиеся к полям микротика
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class Mik {


    const ON  = 'true';
    const OFF = 'false';

    const YES = 'yes';
    const NO  = 'no';

    

    /**
     * Списки (таблицы) /ip/firewall/address-list/
     */
    const L_ABON                = 'ABON';
    const L_HACKERS             = 'HACKERS';
    const L_DNS                 = 'DNS';
    const L_SERVICES            = 'SERVICES';
    const L_TRUSTED             = 'TRUSTED';
    const L_FLOOD               = '_FLOOD';
    const L_NO_ABON_WAN         = '_NO_ABON_WAN';
    const L_NO_ABON_LAN         = '_NO_ABON_LAN';
    
    const T_ARP                 = 'ARP';
    const T_LEASES              = 'LEASES';
    const T_NAT11               = 'NAT11';
    const T_POOL                = 'DHCP POOL';



    /**
     * поля структуры "address_list"
     */

    const F_LIST_ID             = '.id';            // [.id] => *1
    const F_LIST_LIST           = 'list';           // [list] => ABON
    const F_LIST_IP             = 'address';        // [address] => 0.0.0.0/0
    const F_LIST_CREATION_TIME  = 'creation-time';  // [creation-time] => jan/23/2024 01:57:02
    const F_LIST_TIMEOUT        = 'timeout';        // [timeout] =>
    const F_LIST_DYNAMIC        = 'dynamic';        // [dynamic] => false
    const F_LIST_DISABLED       = 'disabled';       // [disabled] => true
    const F_LIST_COMMENT        = 'comment';        // [comment] =>
    
    /**
     * Вычисляемыве поля
     */
    
    const F_LIST_ENA            = 'ena';            // [ena] -- вычисляемое поле



    /**
     * /system/resource/print
     * 
     *                    uptime: 3d15h41m34s        
     *                   version: 7.24.1 (stable)    
     *                build-time: 2026-08-21 13:06:38
     *        | factory-software: 6.36.1 | (v6) — это самая первая версия RouterOS, которая была установлена на вашем устройстве с завода.
     *        |  minimum-version: 6.45.9 | (v7) — это минимальная версия RouterOS, до которой можно откатить устройство в данный момент.
     *                                   | В более новых версиях RouterOS поле factory-software было переименовано в minimum-version
     *               free-memory: 589.7MiB           
     *              total-memory: 1024.0MiB          
     *                       cpu: tilegx             
     *                 cpu-count: 9                  
     *             cpu-frequency: 1000MHz            
     *                  cpu-load: 0%                 
     *            free-hdd-space: 80.7MiB            
     *           total-hdd-space: 128.0MiB           
     *   write-sect-since-reboot: 19166              
     *          write-sect-total: 1840237            
     *                bad-blocks: 0%                 
     *         architecture-name: tile               
     *                board-name: CCR1009-7G-1C      
     *                  platform: MikroTik               
     * 
     */
    
    const F_RES_UPTIME                   =  'uptime';                    // [uptime] => 3h42m33s
    const F_RES_VERSION                  =  'version';                   // [version] => 6.49.18 (long-term)
    const F_RES_BUILD_TIME               =  'build-time';                // [build-time] => Feb/27/2025 15:58:10
    const F_RES_FACTORY_SOFTWARE         =  'factory-software';          // (v6) [factory-software] => 6.40
    const F_RES_MINIMUM_VERSION          =  'minimum-version';           // (v7) [minimum-version] => 6.40
    const F_RES_TOTAL_MEM                =  'total-memory';              // [total-memory] => 67108864
    const F_RES_FREE_MEM                 =  'free-memory';               // (v6) [free-memory] => 42102784
    const F_RES_CPU_NAME                 =  'cpu';                       // [cpu] => MIPS 74Kc V4.12
    const F_RES_CPU_COUNT                =  'cpu-count';                 // [cpu-count] => 1
    const F_RES_CPU_FREQUENCY            =  'cpu-frequency';             // [cpu-frequency] => 600
    const F_RES_CPU_LOAD                 =  'cpu-load';                  // [cpu-load] => 18
    const F_RES_TOTAL_HDD_SPACE          =  'total-hdd-space';           // [total-hdd-space] => 16777216
    const F_RES_FREE_HDD_SPACE           =  'free-hdd-space';            // [free-hdd-space] => 2756608
    const F_RES_WRITE_SECT_SINCE_REBOOT  =  'write-sect-since-reboot';   // [write-sect-since-reboot] => 1909
    const F_RES_WRITE_SECT_TOTAL         =  'write-sect-total';          // [write-sect-total] => 6003566
    const F_RES_BAD_BLOCKS               =  'bad-blocks';                // [bad-blocks] => 0
    const F_RES_ARCHITECTURE_NAME        =  'architecture-name';         // [architecture-name] => mipsbe
    const F_RES_BOARD_NAME               =  'board-name';                // [board-name] => LHG 5
    const F_RES_PLATFORM                 =  'platform';                  // [platform] => MikroTik
    
    /**
     * Вычисляемые поля
     */
    const F_RES_FREE_MEM_PERCENT         =  'free-memory_p';             // = (int) (100 * F_RES_FREE_MEMORY / F_RES_TOTAL_MEMORY)
    const F_RES_FREE_HDD_SPACE_PERCENT   =  'free-hdd-space_p';          // = (int) (100 * F_RES_FREE_HDD_SPACE / F_RES_TOTAL_HDD_SPACE)


    const FIELDS_DESCRIPTIONS = [
        'ru' => [
            self::F_RES_UPTIME => 'Время работы устройства с момента последней перезагрузки',
            self::F_RES_VERSION => 'Версия установленной RouterOS',
            self::F_RES_BUILD_TIME => 'Дата и время сборки текущей версии RouterOS',
            self::F_RES_FACTORY_SOFTWARE => 'Заводская версия RouterOS (абсолютный нижний предел для установки)',
            self::F_RES_MINIMUM_VERSION => 'Минимальная версия для отката (текущий нижний предел)',
            self::F_RES_FREE_MEM => 'Доступный объем свободной оперативной памяти',
            self::F_RES_TOTAL_MEM => 'Общий объем оперативной памяти',
            self::F_RES_CPU_NAME => 'Модель и архитектура процессора',
            self::F_RES_CPU_COUNT => 'Количество ядер/потоков процессора',
            self::F_RES_CPU_FREQUENCY => 'Тактовая частота процессора',
            self::F_RES_CPU_LOAD => 'Текущая загрузка процессора (в процентах)',
            self::F_RES_FREE_HDD_SPACE => 'Доступный объем свободного места на накопителе',
            self::F_RES_TOTAL_HDD_SPACE => 'Общий объем накопителя',
            self::F_RES_WRITE_SECT_SINCE_REBOOT => 'Количество записанных секторов с момента перезагрузки',
            self::F_RES_WRITE_SECT_TOTAL => 'Общее количество записанных секторов за всё время',
            self::F_RES_BAD_BLOCKS => 'Количество поврежденных блоков на накопителе (в процентах)',
            self::F_RES_ARCHITECTURE_NAME => 'Архитектура процессора (mipsbe, arm, tile, x86 и т.д.)',
            self::F_RES_BOARD_NAME => 'Модель платы устройства (RouterBOARD)',
            self::F_RES_PLATFORM => 'Платформа устройства (обычно MikroTik)',
        ],
        'uk' => [
            self::F_RES_UPTIME => 'Час роботи пристрою з моменту останнього перезавантаження',
            self::F_RES_VERSION => 'Версія встановленої RouterOS',
            self::F_RES_BUILD_TIME => 'Дата та час збірки поточної версії RouterOS',
            self::F_RES_FACTORY_SOFTWARE => 'Заводська версія RouterOS (абсолютна нижня межа для встановлення)',
            self::F_RES_MINIMUM_VERSION => 'Мінімальна версія для відкоту (поточна нижня межа)',
            self::F_RES_FREE_MEM => 'Доступний об\'єм вільної оперативної пам\'яті',
            self::F_RES_TOTAL_MEM => 'Загальний об\'єм оперативної пам\'яті',
            self::F_RES_CPU_NAME => 'Модель та архітектура процесора',
            self::F_RES_CPU_COUNT => 'Кількість ядер/потоків процесора',
            self::F_RES_CPU_FREQUENCY => 'Тактова частота процесора',
            self::F_RES_CPU_LOAD => 'Поточне завантаження процесора (у відсотках)',
            self::F_RES_FREE_HDD_SPACE => 'Доступний об\'єм вільного місця на накопичувачі',
            self::F_RES_TOTAL_HDD_SPACE => 'Загальний об\'єм накопичувача',
            self::F_RES_WRITE_SECT_SINCE_REBOOT => 'Кількість записаних секторів з моменту перезавантаження',
            self::F_RES_WRITE_SECT_TOTAL => 'Загальна кількість записаних секторів за весь час',
            self::F_RES_BAD_BLOCKS => 'Кількість пошкоджених блоків на накопичувачі (у відсотках)',
            self::F_RES_ARCHITECTURE_NAME => 'Архітектура процесора (mipsbe, arm, tile, x86 тощо)',
            self::F_RES_BOARD_NAME => 'Модель плати пристрою (RouterBOARD)',
            self::F_RES_PLATFORM => 'Платформа пристрою (зазвичай MikroTik)',
        ],
        'en' => [
            self::F_RES_UPTIME => 'Device uptime since last reboot',
            self::F_RES_VERSION => 'Installed RouterOS version',
            self::F_RES_BUILD_TIME => 'Build date and time of current RouterOS version',
            self::F_RES_FACTORY_SOFTWARE => 'Factory RouterOS version (absolute lower limit for installation)',
            self::F_RES_MINIMUM_VERSION => 'Minimum version for downgrade (current lower limit)',
            self::F_RES_FREE_MEM => 'Available free RAM memory',
            self::F_RES_TOTAL_MEM => 'Total RAM memory',
            self::F_RES_CPU_NAME => 'CPU model and architecture',
            self::F_RES_CPU_COUNT => 'Number of CPU cores/threads',
            self::F_RES_CPU_FREQUENCY => 'CPU clock frequency',
            self::F_RES_CPU_LOAD => 'Current CPU load (in percent)',
            self::F_RES_FREE_HDD_SPACE => 'Available free storage space',
            self::F_RES_TOTAL_HDD_SPACE => 'Total storage space',
            self::F_RES_WRITE_SECT_SINCE_REBOOT => 'Number of sectors written since reboot',
            self::F_RES_WRITE_SECT_TOTAL => 'Total number of sectors written over lifetime',
            self::F_RES_BAD_BLOCKS => 'Number of bad blocks on storage (in percent)',
            self::F_RES_ARCHITECTURE_NAME => 'CPU architecture (mipsbe, arm, tile, x86, etc.)',
            self::F_RES_BOARD_NAME => 'Device board model (RouterBOARD)',
            self::F_RES_PLATFORM => 'Device platform (usually MikroTik)',
        ],
    ];

    /**
     * Поля массива /ip/arp
     * 
     *  [.id] => *1
     *  [address] => 10.21.98.106
     *  [mac-address] => BC:62:CE:D7:C7:89
     *  [interface] => bridge
     *  [published] => false
     *  [status] => reachable
     *  [vrf] => main
     *  [invalid] => false
     *  [dhcp] => false
     *  [dynamic] => true
     *  [complete] => true
     *  [disabled] => false
     * 
     */
    
    const F_ARP_ID        = '.id';          //
    const F_ARP_IP        = 'address';      // 192.168.77.252
    const F_ARP_MAC       = 'mac-address';  // CC:D3:C1:E6:7A:29
    const F_ARP_COMMENT   = 'comment';      // Текст
    const F_ARP_INTERFACE = 'interface';    // bridge
    const F_ARP_DYNAMIC   = 'dynamic';      // =no  D - DYNAMIC
    const F_ARP_DISABLED  = 'disabled';     // =no  X - DISABLED
    const F_ARP_PUBLISHED = 'published';    // =no  P - PUBLISHED
    const F_ARP_COMPLETE  = 'complete';     // =yes C - COMPLETE
    const F_ARP_DHCP      = 'dhcp';         // =yes H - DHCP
    const F_ARP_INVALID   = 'invalid';      // =no  I - INVALID
    const F_ARP_STATUS    = 'status';       // ="failed", "permanent", "reachable", "stale"
    const F_ARP_VRF       = 'vrf';          // =main
    
    const F_ARP_ENA       = 'ena';          // поле для нормализованной записи (скорее всего не поадобится)
    
    const F_ARP_ENABLED   = 'enabled';      // поле для статистики
    const F_ARP_TOTAL     = 'total';        // поле для статистики
    const F_ARP_INTERFACES = 'interfaces';  // поле для статистики


    /**
     * Константы для полей поиска и обновления
     */
    
    const F_TP_ID        = 'TP_ID';
    const F_SEARCH_REC   = 'SEARCH';
    const F_UPDATE_REC   = 'UPDATE';
        
    const F_SEARCH_ID    = '.id';
    const F_SEARCH_LIST  = 'list';
    const F_SEARCH_IP    = 'ip';
    const F_SEARCH_ENA   = 'ena';
    const F_SEARCH_DESCR = 'descr';
    
    const F_UPDATE_ID    = '.id';
    const F_UPDATE_LIST  = 'list';
    const F_UPDATE_IP    = 'ip';
    const F_UPDATE_ENA   = 'ena';
    const F_UPDATE_DESCR = 'descr';


    /**
     * Константы для полей таблицы статистики адресных листов
     */
    const F_STAT_TOTAL      = 'total';
    const F_STAT_ENABLED    = 'enabled';
    const F_STAT_DISABLED   = 'disabled';
    const F_STAT_DYNAMIC    = 'dynamic';
    const F_STAT_STATIC     = 'static';
    const F_STAT_INVALID    = 'invalid';
    const F_STAT_INTERFACES = 'by_interfaces';
    
    // для F_DHCP_LEASE_STATUS  
    const F_STAT_STATUS     = 'status';     // массив для статистики статусов
    const F_STAT_BLOCKED    = 'blocked';    // статистика записей блокировки
    // [status] => bound, waiting, offered, busy, testing, conflict, declined
    const F_STAT_BOUND      = 'bound';      // связанный
    const F_STAT_WAITING    = 'waiting';    // ожидающий
    const F_STAT_OFFERED    = 'offered';    // предложенный
    const F_STAT_BUSY       = 'busy';       // занятый
    const F_STAT_TESTING    = 'testing';    // тестирующий
    const F_STAT_CONFLICT   = 'conflict';   // конфликт
    const F_STAT_DECLINED   = 'declined';   // отклоненный

    
    
    /**
     * Константы для /ip/address
     */
    
    const F_ADDR_ID         = '.id';
    const F_ADDR_ADDRESS    = 'address';
    const F_ADDR_NETWORK    = 'network';
    // const F_ADDR_IP         = 'ip';
    const F_ADDR_PREFIX     = 'mask';
    const F_ADDR_INTERFACE  = 'interface';
    const F_ADDR_COMMENT    = 'comment';
    const F_ADDR_DISABLED   = 'disabled';
    const F_ADDR_DYNAMIC    = 'dynamic';
    const F_ADDR_INVALID    = 'invalid';

    const F_ADDR_ENA        = 'ena';

    /**
     * Константы для NAT
     */

    // .id	chain	action	to-addresses    out-interface-list src-address in-interface-list out-interface	dst-address     to-ports protocol src-address-list in-interface	dst-port log   log-prefix bytes     packets invalid dynamic disabled comment
    // *2	dstnat	netmap	10.1.1.57	*                  *           *                 *              159.224.135.200 *        *        *                *            *        false *          431129145 6362226 false   false   false    NAT 509 FARNSUA
    // *3	srcnat	netmap	159.224.135.200 *                  10.1.1.57   *                 *              *               *        *        *                *            *        false *          21092371  86029   false   false   false    NAT 509 FARNSUA
    
    const F_NAT_ID                  = '.id';
    const F_NAT_CHAIN               = 'chain';
    const F_NAT_ACTION              = 'action';	
    const F_NAT_TO_ADDRESSES        = 'to-addresses';    
    const F_NAT_OUT_INTERFACE_LIST  = 'out-interface-list'; 
    const F_NAT_SRC_ADDRESS         = 'src-address'; 
    const F_NAT_IN_INTERFACE_LIST   = 'in-interface-list'; 
    const F_NAT_OUT_INTERFACE       = 'out-interface';	
    const F_NAT_DST_ADDRESS         = 'dst-address';     
    const F_NAT_TO_PORTS            = 'to-ports'; 
    const F_NAT_PROTOCOL            = 'protocol'; 
    const F_NAT_SRC_ADDRESS_LIST    = 'src-address-list'; 
    const F_NAT_IN_INTERFACE        = 'in-interface';	
    const F_NAT_DST_PORT            = 'dst-port'; 
    const F_NAT_LOG                 = 'log';   
    const F_NAT_LOG_PREFIX          = 'log-prefix';
    const F_NAT_BYTES               = 'bytes';
    const F_NAT_PACKETS             = 'packets'; 
    const F_NAT_INVALID             = 'invalid'; 
    const F_NAT_DYNAMIC             = 'dynamic'; 
    const F_NAT_DISABLED            = 'disabled'; 
    const F_NAT_COMMENT             = 'comment';
    
    const F_NAT_ENA     = 'ena';
    const F_NAT_DST     = 'dst';    // поле для использования в паре для записей NAT 1:1
    const F_NAT_SRC     = 'src';    // поле для использования в паре для записей NAT 1:1
    
    
    
    /**
     * Константы для DHCP LEASE
     */
    
    /*
     * [.id] => *5 [address] => 10.1.17.197 [mac-address] => 84:16:F9:91:77:93 [client-id] => 1:84:16:f9:91:77:93
     * [address-lists] => [server] => default [always-broadcast] => true [dhcp-option] => [status] => bound
     * [expires-after] => 8m40s [last-seen] => 1m20s [active-address] => 10.1.17.197 [active-mac-address] => 84:16:F9:91:77:93
     * [active-client-id] => 1:84:16:f9:91:77:93 [active-server] => default [host-name] => TL-WR840N [radius] => false
     * [dynamic] => false [blocked] => false [disabled] => false [comment] => 17101 PivnayaLavka
     */
    
    const F_DHCP_LEASE_ID                   = '.id';                // [.id] => *5
    const F_DHCP_LEASE_ADDRESS              = 'address';            // [address] => 10.1.17.197
    const F_DHCP_LEASE_MAC                  = 'mac-address';        // [mac-address] => 84:16:F9:91:77:93
    const F_DHCP_LEASE_CLIENT_ID            = 'client-id';          // [client-id] => 1:84:16:f9:91:77:93
    const F_DHCP_LEASE_SERVER               = 'server';             // [server] => default
    const F_DHCP_LEASE_STATUS               = 'status';             // [status] => bound, waiting, offered, busy, testing, conflict, declined
    const F_DHCP_LEASE_DYNAMIC              = 'dynamic';            // [dynamic] => false
    const F_DHCP_LEASE_BLOCKED              = 'blocked';            // [blocked] => false
    const F_DHCP_LEASE_DISABLED             = 'disabled';           // [disabled] => false
    const F_DHCP_LEASE_ENA                  = 'ena';                // Вычисляемое поле !disabled
    const F_DHCP_LEASE_COMMENT              = 'comment';            // [comment] => 17101 PivnayaLavka
    
    const F_DHCP_LEASE_HOSTNAME             = 'host-name';          // [host-name] => TL-WR840N
    const F_DHCP_LEASE_ALWAYS_BROADCAST     = 'always-broadcast';   // [always-broadcast] => true
    const F_DHCP_LEASE_ADDRESS_LISTS        = 'address-lists';      // [address-lists] => 
    const F_DHCP_LEASE_DHCP_OPTION          = 'dhcp-option';        // [dhcp-option] => 
    const F_DHCP_LEASE_EXPIRES_AFTER        = 'expires-after';      // [expires-after] => 8m40s
    const F_DHCP_LEASE_LAST_SEEN            = 'last-seen';          // [last-seen] => 1m20s
    const F_DHCP_LEASE_ACTIVE_ADDRESS       = 'active-address';     // [active-address] => 10.1.17.197
    const F_DHCP_LEASE_ACTIVE_MAC_ADDRESS   = 'active-mac-address'; // [active-mac-address] => 84:16:F9:91:77:93
    const F_DHCP_LEASE_ACTIVE_CLIENT_ID     = 'active-client-id';   // [active-client-id] => 1:84:16:f9:91:77:93
    const F_DHCP_LEASE_ACTIVE_SERVER        = 'active-server';      // [active-server] => default
    const F_DHCP_LEASE_RADIUS               = 'radius';             // [radius] => false
    
    
    //    /ip pool/print        
    //    Columns: NAME, RANGES, TOTAL, USED, AVAILABLE
    //    #  NAME  RANGES                 TOTAL  USED  AVAILABLE
    //    0  dhcp  10.1.4.101-10.1.4.199     99    80         19
    
    const F_DHCP_POOL_NAME                  = 'NAME';
    const F_DHCP_POOL_RANGES                = 'RANGES';
    const F_DHCP_POOL_TOTAL                 = 'TOTAL';
    const F_DHCP_POOL_USED                  = 'USED';
    const F_DHCP_POOL_AVAILABLE             = 'AVAILABLE';
 
    
    
}