<?php
/*
 *  Project : my.ri.net.ua
 *  File    : Price.php
 *  Path    : config/tables/Price.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace config\tables;

/**
 * Description of Price.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class Price {

    /**
     * Константы для роутинга
     */
    public const URI_INDEX = '/price';
    public const URI_LIST  = '/price/list';
    public const URI_EDIT  = '/price/edit';

    /**
     * Имя поля с ID, передаваемого в _GET запросе
     */
    public const F_GET_ID = 'price_id';

    /**
     * Имя массива, в котором в POST-запросе хранятся данные формы
     */
    public const POST_REC = 'priceRec';

    /**
     * Имя таблицы в базе данных
     */
    public const TABLE = 'prices';

    // Поля таблицы
    public const F_ID             = 'id';              // ID прайса
    public const F_ACTIVE         = 'active';          // Прайс активен, т.е. доступен к назначению.
    public const F_TP_ID          = 'tp_id';           // Тариф для указанной ТП
    public const F_TITLE          = 'title';           // Название прайса
    public const F_PAY_PER_DAY    = 'pay_per_day';     // Оплата за день
    public const F_PAY_PER_MONTH  = 'pay_per_month';   // Оплата за месяц
    public const F_DESCRIPTION    = 'description';     // Описание тарифного пакета
    public const F_CREATION_DATE  = 'creation_date';   // Дата создания записи
    public const F_CREATION_UID   = 'creation_uid';    // ID того, кто добавил прайс
    public const F_MODIFIED_DATE  = 'modified_date';   // Дата-время изменения записи
    public const F_MODIFIED_UID   = 'modified_uid';    // Кто изменил запись
    

    /**
     * Сортировки
     */
    const ORDER_BY_AUTO      = "((".self::F_PAY_PER_DAY." * 30) + ".self::F_PAY_PER_MONTH.")";
    const ORDER_BY_AUTO_ASC  = self::ORDER_BY_AUTO . " ASC";
    const ORDER_BY_AUTO_DESC = self::ORDER_BY_AUTO . " DESC";
    const ORDER_BY_F_ID                    = self::F_ID;
    const ORDER_BY_F_ID_ASC                = self::F_ID . ' ASC';
    const ORDER_BY_F_ID_DESC               = self::F_ID . ' DESC';
    const ORDER_BY_F_TITLE                 = self::F_TITLE;
    const ORDER_BY_F_TITLE_ASC             = self::F_TITLE . ' ASC';
    const ORDER_BY_F_TITLE_DESC            = self::F_TITLE . ' DESC';
    const ORDER_BY_F_PAY_PER_DAY           = self::F_PAY_PER_DAY;
    const ORDER_BY_F_PAY_PER_DAY_ASC       = self::F_PAY_PER_DAY . ' ASC';
    const ORDER_BY_F_PAY_PER_DAY_DESC      = self::F_PAY_PER_DAY . ' DESC';
    const ORDER_BY_F_PAY_PER_MONTH         = self::F_PAY_PER_MONTH;
    const ORDER_BY_F_PAY_PER_MONTH_ASC     = self::F_PAY_PER_MONTH . ' ASC';
    const ORDER_BY_F_PAY_PER_MONTH_DESC    = self::F_PAY_PER_MONTH . ' DESC';
    


    
    /**
     * Разрешённые сортировки
     */
    const ALLOWED_ORDER_BY = [
        self::ORDER_BY_AUTO,
        self::ORDER_BY_AUTO_ASC,
        self::ORDER_BY_AUTO_DESC,
        self::ORDER_BY_F_ID,
        self::ORDER_BY_F_ID_ASC,
        self::ORDER_BY_F_ID_DESC,
        self::ORDER_BY_F_TITLE,
        self::ORDER_BY_F_TITLE_ASC,
        self::ORDER_BY_F_TITLE_DESC,
        self::ORDER_BY_F_PAY_PER_DAY,
        self::ORDER_BY_F_PAY_PER_DAY_ASC,
        self::ORDER_BY_F_PAY_PER_DAY_DESC,
        self::ORDER_BY_F_PAY_PER_MONTH,
        self::ORDER_BY_F_PAY_PER_MONTH_ASC,
        self::ORDER_BY_F_PAY_PER_MONTH_DESC,
    ];    
    

}