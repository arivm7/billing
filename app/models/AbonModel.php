<?php 
/*
 *  Project : my.ri.net.ua
 *  File    : AbonModel.php
 *  Path    : app/models/AbonModel.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 20 Sep 2025 20:22:31
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace app\models;

use BillAbonStatus;
use BillAbonStatusTitle;
use app\controllers\PaController;
use billing\core\Api;
use billing\core\App;
use billing\core\MsgQueue;
use billing\core\MsgType;
use billing\core\MikrotikDevice;
use billing\core\base\Model;
use billing\core\base\Controller;
use config\Icons;
use config\Mik;
use config\tables\Abon;
use config\tables\User;
use config\tables\Notify;
use config\tables\Pay;
use config\tables\Ppp;
use config\tables\Price;
use config\tables\TSUserTp;
use config\tables\Module;
use MikAbonStatus;
use PAStatus;
use config\SessionFields;
use config\tables\TP;
use config\tables\AbonRest;
use config\tables\PA;
use ServiceType;
use billing\core\base\Lang;
use config\Bank;
use config\P24acc;
use config\tables\Firm;
use config\tables\Invoice;
use config\tables\TSAbonTmpl;
use config\tables\TSUserFirm;

require_once DIR_LIBS . '/billing_functions.php';


/**
 * Description of AbonModel.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class AbonModel extends UserModel {


    /**
     * Обновляет таблицу остатков для всех или указанного абонента
     * 
     * Эта функция вычисляет и обновляет данные об остатках в таблице AbonRest, 
     * включая общую сумму платежей, общую сумму расходов, сумму предоплаты в месяц и сумму предоплаты в день
     * путем объединения данных из таблицы платежей (Pay) и таблицы применения цен (PA).
     * 
     * @param int $abon_id ID абонента для обновления. Если 0, обновляются все абоненты
     * @return bool Возвращает true в случае успеха, false в случае ошибки
     */
    function update_abon_rest_all(int $abon_id = 0): bool {
        $sql = "
            INSERT INTO ".AbonRest::TABLE." (
                ".AbonRest::F_ABON_ID.",
                ".AbonRest::F_SUM_PAY.",
                ".AbonRest::F_SUM_COST.",
                ".AbonRest::F_SUM_PPMA.",
                ".AbonRest::F_SUM_PPDA."
            )
            SELECT
                a.".AbonRest::F_ABON_ID.",
                IFNULL( p.".AbonRest::F_SUM_PAY .", 0) AS ".AbonRest::F_SUM_PAY .",
                IFNULL(pa.".AbonRest::F_SUM_COST.", 0) AS ".AbonRest::F_SUM_COST.",
                IFNULL(pa.".AbonRest::F_SUM_PPMA.", 0) AS ".AbonRest::F_SUM_PPMA.",
                IFNULL(pa.".AbonRest::F_SUM_PPDA.", 0) AS ".AbonRest::F_SUM_PPDA."
            FROM
            ( "
                . (
                    ($abon_id == 0)
                    ?   "SELECT ".Pay::F_ABON_ID." AS ".AbonRest::F_ABON_ID." FROM ".Pay::TABLE." "
                        . "UNION "
                        . "SELECT ".PA::F_ABON_ID."  AS ".AbonRest::F_ABON_ID." FROM ".PA::TABLE.""

                    :   "SELECT {$abon_id} AS ".AbonRest::F_ABON_ID.""
                )
            ." ) AS a
            LEFT JOIN (
                SELECT ".Pay::F_ABON_ID.", SUM(".Pay::F_PAY_ACNT.") AS ".AbonRest::F_SUM_PAY."
                FROM ".Pay::TABLE." 
                ".(($abon_id == 0) ? "" : "WHERE ".Pay::F_ABON_ID." = {$abon_id}")."
                GROUP BY ".Pay::F_ABON_ID."
            ) AS p ON p.".Pay::F_ABON_ID." = a.".AbonRest::F_ABON_ID."
            LEFT JOIN (
                SELECT
                    ".PA::F_ABON_ID.",
                    SUM(".PA::F_COST_VALUE.") AS ".AbonRest::F_SUM_COST.",
                    SUM(".PA::F_PPMA_VALUE.") AS ".AbonRest::F_SUM_PPMA.",
                    SUM(".PA::F_PPDA_VALUE.") AS ".AbonRest::F_SUM_PPDA."
                FROM ".PA::TABLE." 
                ".(($abon_id == 0) ? "" : "WHERE ".PA::F_ABON_ID." = {$abon_id}")."
                GROUP BY ".PA::F_ABON_ID."
            ) AS pa ON pa.".PA::F_ABON_ID." = a.".AbonRest::F_ABON_ID."

            ON DUPLICATE KEY UPDATE
                ".AbonRest::TABLE.".".AbonRest::F_SUM_PAY."  = VALUES(".AbonRest::F_SUM_PAY."),
                ".AbonRest::TABLE.".".AbonRest::F_SUM_COST." = VALUES(".AbonRest::F_SUM_COST."),
                ".AbonRest::TABLE.".".AbonRest::F_SUM_PPMA." = VALUES(".AbonRest::F_SUM_PPMA."),
                ".AbonRest::TABLE.".".AbonRest::F_SUM_PPDA." = VALUES(".AbonRest::F_SUM_PPDA.");
        ";
        return $this->execute($sql);
    }



    /**
     * версия 2021 года
     * @param int $recalc_abon_id -- ID абонента, если нужно обновить только его прайсы (по умолчанию — 0, значит все)
     * @return bool
     */
    function update_prices_cost_all(int $recalc_abon_id = 0, bool $msg_info = true): bool // версия 2021 года
    {
        $cost_value = 0.0; //* echo 'инициализируем поле "начислено"<br>';
        $cost_date = time(); //* echo 'инициализируем поле "дата начисления"<br>';
        $ret = true;

        $sql = "SELECT
            `prices_apply`.`id`,
            `prices_apply`.`abon_id`,
            `prices_apply`.`date_start`,
            `prices_apply`.`date_end`,
            `prices_apply`.`".PA::F_CLOSED."`,
            `prices_apply`.`cost_value`,
            `prices_apply`.`cost_date`,
            `prices`.`pay_per_day` AS ".PA::F_PRICE_PPD.",
            `prices`.`pay_per_month` AS ".PA::F_PRICE_PPM."
            FROM prices_apply
            LEFT JOIN `billing`.`prices` ON `prices_apply`.`prices_id` = `prices`.`id`
            LEFT JOIN `billing`.`abons` ON `prices_apply`.`abon_id` = `abons`.`id`
            ".(($recalc_abon_id>0) ? "WHERE `prices_apply`.`abon_id` = ".$recalc_abon_id : "WHERE `abons`.`is_payer`=1")." ";

        $model = new AbonModel();
        // запрашиваем список прайсовых фрагментов
        $rows =  $model->get_rows_by_sql($sql); 
        if ($rows) {
            foreach ($rows as $row) {
                // дата обновления стоимости ПФ
                $cost_date = time();
                // считаем стоимость ПФ
                $cost_value = self::get_pa_cost($row);
                // if ($recalc_abon_id > 0) {
                //     if ($msg_info) { MsgQueue::msg(MsgType::INFO_AUTO, "price_apply_id: {$row[PA::F_ID]}: {$cost_value}"); }
                // }
                // обновить данные в таблицах;
                $sql = "UPDATE `".PA::TABLE."` "
                        . "SET `".PA::F_COST_VALUE."`='{$cost_value}',`".PA::F_COST_DATE."`={$cost_date} "
                        . "WHERE `".PA::F_ID."`={$row[PA::F_ID]}";
                if (!$model->execute($sql)) {
                    Model::msgError(__('Error updating price list price | Ошибка обновления стоимости прайсового начисления | Помилка поновлення вартості прайсового нарахування') . " [{$sql}]");
                    $ret = false;
                }
            }
        } else {
            Model::msgError(__('Error in selecting price fragments, or price fragments are not attached to abon_id | Ошибка выборки прайсовых фрагментов, или прайсовые фрагменты не прикреплены для abon_id | Помилка вибірки прайсових фрагментів, або прайсові фрагменти, не прикріплені для abon_id') . " [{$recalc_abon_id}]");
            $ret = false;
        }
        return $ret;
    }



    /**
     * Версия 2021 года
     * 1️⃣ — обновляет поля активных прайсов,
     * 2️⃣ — обнуляет поля у неактивных (закрытых) прайсов.
     * Функция ставит или сбрасывает текущие значения активной абонплаты (PPDA_value, PPMA_value) 
     * только для тех строк, у которых прайсовый фрагмнт активен на текущий момент.
     * @param int $recalc_abon_id -- ID абонента, если нужно обновить только его прайсы (по умолчанию — 0, значит "все")
     * @return bool
     */
    function update_prices_active_all(int $recalc_abon_id = 0): bool // Версия 2021 года
    {
        $ret = true;

        /**
         * Устанавливаем поле активного прайса в открытых прайсах
         */
        $sql = "UPDATE  prices_apply
                LEFT JOIN billing.prices ON prices_apply.prices_id = prices.id
                SET
                prices_apply.PPDA_value=prices.pay_per_day,
                prices_apply.PPMA_value=prices.pay_per_month
                WHERE
                ".(($recalc_abon_id > 0) ? "prices_apply.abon_id=".$recalc_abon_id." AND" : "")."
                (
                    (
                        !isnull(`prices_apply`.`date_end`)
                        AND (`prices_apply`.`date_end` > UNIX_TIMESTAMP())
                    ) OR (
                        isnull(`prices_apply`.`date_end`)
                        AND (`prices_apply`.`date_start` < UNIX_TIMESTAMP())
                    )
                ) = 1
                ";

        if (!$this->execute($sql)) {
            Model::msgError(__('Error setting fields for active price fragments | Ошибка установки полей для активных прайсовых фрагментов | Помилка встановлення полів для активних прайсових фрагментів') . ' (`PPDA_value` и `PPMA_value`)');
            $ret = false;
        }

        /**
         * Обнуляем поле активного прайса в закрытых прайсах
         */
        $sql = "UPDATE `prices_apply`
                LEFT JOIN `billing`.`prices` ON `prices_apply`.`prices_id` = `prices`.`id`
                SET
                `prices_apply`.`PPDA_value`=0,
                `prices_apply`.`PPMA_value`=0
                WHERE
                    ".(($recalc_abon_id > 0) ? "(`prices_apply`.`abon_id`=" . $recalc_abon_id . ") AND" : "")."
                    (
                        (
                            !isnull(`prices_apply`.`date_end`)
                            AND (`prices_apply`.`date_end` > UNIX_TIMESTAMP())
                        ) OR (
                            isnull(`prices_apply`.`date_end`)
                            AND (`prices_apply`.`date_start` < UNIX_TIMESTAMP())
                        )
                    ) = 0
                ";

        if (!$this->execute($sql)) {
            Model::msgError(__('Error resetting fields for closed price fragments | Ошибка обнуления полей для закрытых прайсовых фрагментов | Помилка обнулення полів для закритих прайсових фрагментів') . ' (`PPDA_value`, `PPMA_value`)');
            $ret = false;
        }
        return $ret;
    }



    /**
     * Обновляет стоимости начислений ПФ 
     * и активные абонплаты для всех ПФ указанного абонента
     * (PA::F_COST_VALUE, PA::F_PPMA_VALUE, PA::F_PPDA_VALUE).
     * Остатки для указанного абонента 
     * (AbonRest::F_SUM_COST, AbonRest::F_SUM_PPMA, AbonRest::F_SUM_PPDA)
     * @param int|string $abon_id
     * @param bool $msg_info -- Если true, то выводит сообщения в очередь сообщений.
     * @return bool
     */
    function recalc_abon(int|string $abon_id, bool $msg_info = true): bool {
        $result = true;
        if  (
                ($abon_id === 0 ) /* AbonRest::ALIAS_FOR_ALL => 0 для int совместимости */
                ||
                $this->validate_id_abon($abon_id)
            ) 
        {

            /**
             * Обновление стоимосьти ПФ
             */
            if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("COST | COST | COST") . ': ' . __("We update the accrual cost in price fragments | Обновляем стоимость начисления в прайсовых фрагментах | Оновлюємо вартість нарахування у прайсових фрагментах") . " [".$abon_id."]..."); }
            if ($this->update_prices_cost_all($abon_id, $msg_info)) {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("COST | COST | COST") . ': ' . __("Successfully | Успешно | Успішно")); }
            } else {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("COST | COST | COST") . ': ' . __("Error | Ошибка | Помилка")); }
                if ($msg_info ) { MsgQueue::msg(MsgType::ERROR, $this->errorInfo()); }
                $result = false;
            }

            /**
             * Обновление активных абонплат
             */
            if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("PA | PA | PA") . ': ' . __('We update active subscription fees for price fragments | Обновляем активные абонплаты прайсовых фрагментов | Оновлюємо активні абонплати прайсових фрагментів') . " [".$abon_id."]..."); }
            if ($this->update_prices_active_all($abon_id)) {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("PA | PA | PA") . ': ' . __("Successfully | Успешно | Успішно")); }
            } else {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("PA | PA | PA") . ': ' . __("Error | Ошибка | Помилка")); }
                if ($msg_info ) { MsgQueue::msg(MsgType::ERROR, $this->errorInfo()); }
                $result = false;
            }

            /**
             * Обновление остатков
             */
            if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("REST | REST | REST") . ': ' . __('Updating active balances | Обновляем активные остатки | Оновлюємо активні залишки') . " [".$abon_id."]..."); }
            if ($this->update_abon_rest_all($abon_id)) {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("REST | REST | REST") . ': ' . __("Successfully | Успешно | Успішно")); }
            } else {
                if ($msg_info ) { MsgQueue::msg(MsgType::INFO_AUTO, __("REST | REST | REST") . ': ' . __("Error | Ошибка | Помилка")); }
                if ($msg_info ) { MsgQueue::msg(MsgType::ERROR, $this->errorInfo()); }
                $result = false;
            }
            
        } else {
            if ($msg_info ) { MsgQueue::msg(MsgType::ERROR, __("RECALC | RECALC | RECALC") . ': ' . __("No such subscriber | Нет такого абонента | Немає такого абонента") . " [".$abon_id."]"); }
            $result = false;
        }
        return $result;
    }



    function set_abon_pause_(int $abon_id): string {
        $pa_list = $this->get_pa_by_abon_id($abon_id, active: 1);
        $ok      = true;
        $first   = true;
        $log_str = "Постановка на паузу прайсовых фрагментов для абонента [".$abon_id."]...\n";
        foreach ($pa_list as $pa) {
            $pa[PA::F_DATE_START_STR] = date('Y-m-d', $pa[PA::F_DATE_START]);
            $pa[PA::F_DATE_END_STR] = date('Y-m-d', $pa[PA::F_DATE_END]);
            $tp = $this->get_tp($pa[PA::F_TP_ID]);
            if  (
                    (get_price_apply_age($pa) === PAStatus::CURRENT) &&
                    ($tp[TP::F_ACTIVE]     == 1) &&
                    ($tp[TP::F_DELETED]    == 0) &&
                    ($tp[TP::F_IS_MANAGED] == 1)
                )
            {
                if($first) {
                    $ok = true; $first = false;
                } else {
                    $log_str .= "\n";
                }
                $log_str .= ""
                    . "[tp_id]=>".$pa['net_router_id'].", "
                    . "[pa_id]=>".$pa[PA::F_ID].", "
                    . "[net_ip]=>".$pa[PA::F_NET_IP].", "
                    . "[start]=>".$pa[PA::F_DATE_START_STR].", "
                    . "[end]=>".$pa[PA::F_DATE_END_STR]."; ==> ";

                $log_enable = '';
                if ($ok) {
                    if (PaController::enable(pa: $pa, ena: 0, log: $log_enable) === false) {
                        $ok = false;
                    }
                }
                $log_str .= ($ok ? "Oк" : "ОШИБКА") . "\n" . $log_enable . "\n";
            }
            if (!$ok) {
                break;
            }
        }
        if ($first) {
            $log_str .= "Нет активных прайсов на управляемых ТП. Действий нет.\n";
        }
        return $log_str;
    }



    function set_abon_pause(int $abon_id, string &$log = ''): bool {
        $pa_list = $this->get_pa_by_abon_id($abon_id, active: 1);
        $ok      = true;
        $first   = true;
        $log = "Постановка на паузу прайсовых фрагментов для абонента [".$abon_id."]...\n";
        foreach ($pa_list as $pa) {
            $pa[PA::F_DATE_START_STR] = date('Y-m-d', $pa[PA::F_DATE_START]);
            $pa[PA::F_DATE_END_STR] = date('Y-m-d', $pa[PA::F_DATE_END]);
            $tp = $this->get_tp($pa[PA::F_TP_ID]);
            if  (
                    (get_price_apply_age($pa) === PAStatus::CURRENT) &&
                    ($tp[TP::F_ACTIVE]     == 1) &&
                    ($tp[TP::F_DELETED]    == 0) &&
                    ($tp[TP::F_IS_MANAGED] == 1)
                )
            {
                if($first) {
                    $first = false;
                } else {
                    $log .= "\n";
                }
                $log .= ""
                    . "[tp_id]=>".$pa['net_router_id'].", "
                    . "[pa_id]=>".$pa[PA::F_ID].", "
                    . "[net_ip]=>".$pa[PA::F_NET_IP].", "
                    . "[start]=>".$pa[PA::F_DATE_START_STR].", "
                    . "[end]=>".$pa[PA::F_DATE_END_STR]."; ==> ";

                $log_from_controller = '';
                if (PaController::enable(pa: $pa, ena: 0, log: $log_from_controller) === false) {
                    $ok = false;
                    $log .= "ОШИБКА" . "\n";
                } else {
                    $log .= "Oк" . "\n";
                }
                $log .= rtrim($log_from_controller, "\n");
            }
        }
        if ($first) {
            $log .= "Нет активных прайсов на управляемых ТП. Действий нет.\n";
        }
        return $ok;
    }



    /**
     * Возвращает одномерный массив id абонентов, подключенных к указанным ТП
     * @param array $tp_list -- Ассоциативный массив. Из него берётся поле, указанное в $field_id
     * @param string $field_id -- имя поля в котором находится id ТП
     * @param bool $skip_closed_pa -- игнорировать закрытые прайсовые фрагменты
     * @return array
     */
    function get_abons_id_by_tp(array &$tp_list, string $field_id = TP::F_ID,  bool $skip_closed_pa = true) {
        if (empty($tp_list)) { return []; }
        $tp_list_str = implode(',', array_column($tp_list, $field_id));
        return array_column(
                $this->get_rows_by_sql("SELECT `".PA::F_ABON_ID."` FROM `".PA::TABLE."` WHERE (`".PA::F_TP_ID."` IN ({$tp_list_str})) ". ($skip_closed_pa ? "AND (`price_closed`=0)" : "") . " GROUP BY `abon_id`"),
                PA::F_ABON_ID);
    }



    /**
     * Считает стоимость прайсового фрагмента с помощью механизма пормесячной разбивки и точного рассчёта
     * @param array $price_apply
     * @param int $today
     * @return float
     */
    public static function get_pa_cost_2023(array $price_apply, int $today=NA): float { //2023
        if($today == NA) { $today = TODAY(); } else { $today = get_date($today); }
        $pa_monthly_parts = self::get_pa_cost_per_montch($price_apply, $today);
        $cost = 0;
        foreach ($pa_monthly_parts as $part) {
            $cost += $part['cost'];
        }
        unset($part);
        unset($pa_monthly_parts);
        return $cost;
    }



    /**
     * Возвращает ПЕРЕСЧИТАННУЮ суммарную стоимость прайсовых фрагментов.
     * Процедура ресурсоёмкая.
     * @param array $prices_apply_all -- список всех прайсовых фрагментов абонента.
     * @return float -- сумма стоимости прайсовых фрагментов.
     */
    public static function get_pa_cost_sum(array $prices_apply_all, int $today=NA): float {
        if($today == NA) { $today = TODAY(); } else { $today = get_date($today); }
        $cost = 0;
        foreach ($prices_apply_all as $pa_one) {
            $cost += self::get_pa_cost_2023($pa_one, $today);
        }
        return $cost;
    }



    /**
     * вычисляет стоимость услуги по записи из таблицы prices_apply 
     * — сумму, которую должен заплатить абонент за период действия прайса.
     * Версия 2022 года
     * Она учитывает:
     * ежедневную оплату (pay_per_day, PPD);
     * ежемесячную оплату (pay_per_month, PPM);
     * даты начала и конца действия (date_start, date_end);
     * текущее состояние прайса (CURRENT, PAUSE, CLOSED, FUTURE, и др.);
     * и дату расчёта ($today).
     * 
     * @param mixed $price_apply -- запись прайсового фрагмента
     * @param mixed $today -- дата, до которой делается рассчёт
     * @return float|int
     */
    public static function get_pa_cost(array $price_apply, int $today=NA): float { //2022
        if ($today == NA) { $today = TODAY(); }
        $today = get_date($today);
        $cost = 0.0;
        // echo "<pre>prices_apply:<br>".print_r($price_apply, true)."</pre>" ;
        switch (get_price_apply_age($price_apply, $today)) {

            /**
             * Если прайс активный (CURRENT или PAUSE_TODAY)
             * конец периода временно принимается за сегодня, чтобы рассчитать накопленную стоимость «по текущее число».
             */
            case PAStatus::CURRENT:
            case PAStatus::PAUSE_TODAY:
                $price_apply[PA::F_DATE_END] = $today;                             

            /**
             * Если прайс приостановлен или закрыт (PAUSE, CLOSED)
             * Происходит реальный расчёт стоимости по датам начала и конца.
             */
            case PAStatus::PAUSE:
            case PAStatus::CLOSED:

                /**
                 * Расчёт подневной оплаты
                 */
                if(abs($price_apply[PA::F_PRICE_PPD]) > 0) {
                    /**
                     * — вычисляется количество оплачиваемых дней (+1, чтобы включить последний) 
                     */
                    $d1 = $price_apply[PA::F_DATE_START];
                    $d2 = $price_apply[PA::F_DATE_END];
                    $interval = get_between_days($d1, $d2);
                    $cost += (($interval + 1) * (double)$price_apply[PA::F_PRICE_PPD]);
                }

                /**
                 * Расчёт ежемесячной оплаты
                 */
                if(abs($price_apply[PA::F_PRICE_PPM]) > 0) {
                    // дни начисления в одном месяце
                    if(date("Ym", $price_apply[PA::F_DATE_START]) == date("Ym", $price_apply[PA::F_DATE_END])) {
                        $days_of_month = days_of_month($price_apply[PA::F_DATE_START]);
                        $days_costed = day($price_apply[PA::F_DATE_END]) - day($price_apply[PA::F_DATE_START]) + 1;
                        $cost += ((double)$price_apply[PA::F_PRICE_PPM] / $days_of_month * $days_costed);
                    } else {
                        // дни начисления в разных месяцах
                        // дней в первом месяце
                        $day_start = day($price_apply[PA::F_DATE_START]);
                        $days_of_month = days_of_month($price_apply[PA::F_DATE_START]);
                        $days_costed = $days_of_month - $day_start + 1;                  //echo "Оплачиваемых дней в певом месяце = ".$days_costed."<br>";
                        $cost += ((double)$price_apply[PA::F_PRICE_PPM] / $days_of_month * $days_costed);

                        // дней в последнем месяце
                        $day_end = day($price_apply[PA::F_DATE_END]);
                        $days_of_month = days_of_month($price_apply[PA::F_DATE_END]);
                        $days_costed = $day_end;                                    //echo "Оплачиваемых дней в поледнем месяце = ".$days_costed."<br>";
                        $cost += ((double)$price_apply[PA::F_PRICE_PPM] / $days_of_month * $days_costed);

                        // полных месяцев
                        $d1_str = year($price_apply[PA::F_DATE_START])."-".month($price_apply[PA::F_DATE_START])."-".(days_of_month($price_apply[PA::F_DATE_START])-1); //echo "Рассчёт месяцев 1 = ".$d1_str."<br>";
                        $d2_str = year($price_apply[PA::F_DATE_END])."-".month($price_apply[PA::F_DATE_END])."-02";                                              //echo "Рассчёт месяцев 2 = ".$d2_str."<br>";
                        $d1 = date_create($d1_str);
                        $d2 = date_create($d2_str);
                        $interval = date_diff($d1, $d2);                                //echo "Оплачиваемых месяцев = ".($interval->m + $interval->y * 12)."<br>";
                        $cost += ((double)$price_apply[PA::F_PRICE_PPM] * ($interval->m + $interval->y * 12));
                        // echo "<pre>prices_apply:<br>".print_r($interval, true)."</pre>";
                    }
                }
                return $cost;
                // break;

            case PAStatus::FUTURE:
                return 0.0;
                // break;

            default:
                throw new \Exception("<hr>Этого не должно быть:<br>get_price_apply_cost:<br><pre>".print_r($price_apply, true)."</pre><hr>", 1);
        }
    }



    /**
     * Считает правильно!
     * Расщепляет прайсовый фрагмент на месяцы и рассчитывает помесячную стоимость (частичные + полные месяцы), 
     * возвращая структуру начислений.
     * 
     * Рассчитывает детализированную помесячную стоимость одного фрагмента прайса (prices_apply), 
     * начиная с даты старта до даты окончания (или до $today, если активный).
     * Возвращает массив $struct, где каждая запись описывает один расчётный месяц (или его часть) и сумму начисления за этот период.
     * 
     * @param array $price_apply -- один прайсовый фрагмент
     * @param int $today -- дата, считающаяся в расчётах "текущей"
     * @return array -- помесячная структура стоимости
     */
    public static function get_pa_cost_per_montch(array $price_apply, int $today): array {
        $struct = array();

        $pa_age = get_price_apply_age($price_apply, $today);
        switch ($pa_age) {
            case PAStatus::FUTURE:
                return $struct;
                // break;

            case PAStatus::CURRENT:
            case PAStatus::PAUSE_TODAY:
                $price_apply[PA::F_DATE_END] = $today;
                $price_apply[PA::F_DATE_END_STR] = date("Y-m-d", $price_apply[PA::F_DATE_END]);
                // никуда не выходим, продожаем обработку

            case PAStatus::PAUSE:
            case PAStatus::CLOSED:
                // считаем
                break;

            default:
                throw new \Exception("<hr>Этого не должно быть:<br>get_price_apply_cost_per_montch():<br><pre>". print_r($price_apply, 1)."</pre><hr>");
        }

        $index = 0;
        $struct[$index]['pa_id']    = $price_apply[PA::F_ID];
        // начальная дата расчётов
        $struct[$index]['date']     = get_date($price_apply[PA::F_DATE_START]);
        $struct[$index]['date_str'] = date("Y-m-d", $struct[$index]['date']);
        // Название прикреплённого прайса
        $struct[$index]['text']     = (isset($price_apply[PA::F_PRICE_TITLE])?$price_apply[PA::F_PRICE_TITLE]:"");
        // название прайсвого фрагмнта
        $struct[$index]['name']     = (isset($price_apply[PA::F_NET_NAME])?$price_apply[PA::F_NET_NAME]:"");
        // Начальная стоимость ПФ
        $struct[$index]['cost']     = 0.0;

        if(     // если прайсовый фрагмент что-то начисляет, то
                (abs($price_apply[PA::F_PRICE_PPD])   > 0) ||
                (abs($price_apply[PA::F_PRICE_PPM]) > 0)
          ) {

            if(date("Ym", $price_apply[PA::F_DATE_START]) == date("Ym", $price_apply[PA::F_DATE_END])) {
                /**
                 * дни начисления в одном месяце
                 */
                $days_of_month = date("t", $price_apply[PA::F_DATE_START]);
                $days_costed = date("j", $price_apply[PA::F_DATE_END]) - date("j", $price_apply[PA::F_DATE_START]) + 1;
                $cost = self::get_pa_cost($price_apply, $today);
                $index++;
                $struct[$index]['pa_id']    = $price_apply[PA::F_ID];
                $struct[$index]['date']     = get_date($price_apply[PA::F_DATE_END]);
                $struct[$index]['date_str'] = date("Y-m-d", $struct[$index]['date']);
                $struct[$index]['text']     = $price_apply[PA::F_PRICE_TITLE] ?? "";
                $struct[$index]['name']     = $price_apply[PA::F_NET_NAME] ?? "";
                $struct[$index]['cost']     = $cost;
            } else {
                /**
                 * дни начисления в разных месяцах
                 */

                /**
                 * дней в первом месяце
                 */
                $day_start = day($price_apply[PA::F_DATE_START]);
                $days_of_month = \days_of_month($price_apply[PA::F_DATE_START]);
                $days_costed = $days_of_month - $day_start + 1;                  //echo "Оплачиваемых дней в певом месяце = ".$days_costed."<br>";
                $cost = ((double)$price_apply[PA::F_PRICE_PPM] / $days_of_month * $days_costed)
                      + ((double)$price_apply[PA::F_PRICE_PPD] * $days_costed);
                $index++;
                $struct[$index]['pa_id']    = $price_apply[PA::F_ID];
                $struct[$index]['date']     = mktime(0, 0, 0, month($price_apply[PA::F_DATE_START]), days_of_month($price_apply[PA::F_DATE_START]), year($price_apply[PA::F_DATE_START]));
                $struct[$index]['date_str'] = date("Y-m-d", $struct[$index]['date']);
                $struct[$index]['text']     = $price_apply[PA::F_PRICE_TITLE] ?? "";
                $struct[$index]['name']     = $price_apply[PA::F_NET_NAME] ?? "";
                $struct[$index]['cost']     = $cost;

                /**
                 * дней в последнем месяце
                 */
                $day_end = day($price_apply[PA::F_DATE_END]);
                $days_of_month = days_of_month($price_apply[PA::F_DATE_END]);
                $days_costed = $day_end;                                         //echo "Оплачиваемых дней в поледнем месяце = ".$days_costed."<br>";
                $cost = ((double)$price_apply[PA::F_PRICE_PPM] / $days_of_month * $days_costed)
                      + ((double)$price_apply[PA::F_PRICE_PPD] * $days_costed);
                $index++;
                $struct[$index]['pa_id']    = $price_apply[PA::F_ID];
                $struct[$index]['date']     = get_date($price_apply[PA::F_DATE_END]);
                $struct[$index]['date_str'] = date("Y-m-d", $struct[$index]['date']);
                $struct[$index]['text']     = $price_apply[PA::F_PRICE_TITLE] ?? "";
                $struct[$index]['name']     = $price_apply[PA::F_NET_NAME] ?? "";
                $struct[$index]['cost']     = $cost;

                /**
                 * полных месяцев
                 */
                $y1 = year (mktime(0, 0, 0, month($price_apply[PA::F_DATE_START]) +1, 1, year($price_apply[PA::F_DATE_START])));
                $m1 = month(mktime(0, 0, 0, month($price_apply[PA::F_DATE_START]) +1, 1, year($price_apply[PA::F_DATE_START])));
                $y2 = year (mktime(0, 0, 0, month($price_apply[PA::F_DATE_END]  ) -1, 1, year($price_apply[PA::F_DATE_END]  )));
                $m2 = month(mktime(0, 0, 0, month($price_apply[PA::F_DATE_END]  ) -1, 1, year($price_apply[PA::F_DATE_END]  )));

                /*
                 * тестирование конкретного прайсового фрагмента
                 *
                    if($prices_apply['id'] == 1337) {
                        echo "<hr>1337:<br>$y1-$m1<br>$y2-$m2<br>";
                        echo (date("m", $prices_apply['date_end'])-1)."<br>";
                        echo (date("Y-m-d", mktime(0, 0, 0, date("m", $prices_apply['date_end'])-1, 1, date("Y", $prices_apply['date_end']))))."<br>";
                        echo mktime(0, 0, 0, $m2, 1, $y2)."<br>";
                        echo mktime(0, 0, 0, $m1, 1, $y1)."<hr>";
                    }
                 */

                $m = $m1;
                $y = $y1;
                if(mktime(0, 0, 0, $m2, 1, $y2) >= mktime(0, 0, 0, $m1, 1, $y1)) {
                    do {
                        $index++;
                        $struct[$index]['pa_id']    = $price_apply[PA::F_ID];
                        $struct[$index]['date']     = mktime(0, 0, 0, $m, 1, $y);
                        $struct[$index]['date_str'] = date("Y-m-d", $struct[$index]['date']);
                        $struct[$index]['text']     = (isset($price_apply[PA::F_PRICE_TITLE])?$price_apply[PA::F_PRICE_TITLE]:"");
                        $struct[$index]['name']     = (isset($price_apply[PA::F_NET_NAME])?$price_apply[PA::F_NET_NAME]:"");
                        $days_of_month = date("t", mktime(0, 0, 0, $m, 1, $y));
                        $cost = ((double)$price_apply[PA::F_PRICE_PPM])
                              + ((double)$price_apply[PA::F_PRICE_PPD] * $days_of_month);
                        $struct[$index]['cost'] = $cost;
                        $m++;
                        if($m > 12) {
                            $m = 1;
                            $y++;
                        }
                        if(($y == $y2) && $m > $m2) {
                            break;
                        }
                    } while ($y <= $y2);
                }
            }
        }
        /*
         * тестирование конкретного прайсового фрагмента
            if($prices_apply['id'] == 1741) {
                echo "<hr>1741:<pre>".print_r($struct, true)."</pre><hr>";
            }
         */
        return $struct;
    }



    function get_last_actions_abon_id_list(array $abon_id_list = []): array {
        $sql = 
            "WITH ordered AS ( "
                ."SELECT "
                    ."".PA::F_ID.", "
                    ."".PA::F_ABON_ID.", "
                    ."".PA::F_DATE_START.", "
                    ."".PA::F_DATE_END.", "
                    ."ROW_NUMBER() OVER ( "
                        ."PARTITION BY ".PA::F_ABON_ID." "
                        ."ORDER BY "
                            ."(".PA::F_DATE_END." IS NULL) DESC, "
                            ."CASE "
                                ."WHEN ".PA::F_DATE_END." IS NULL THEN ".PA::F_DATE_START." "
                            ."ELSE ".PA::F_DATE_END." "
                        ."END DESC "
                    .") AS rn "
                ."FROM ".PA::TABLE." "
                ."WHERE ".PA::F_CLOSED." = 0 "
                    . ($abon_id_list ? "AND ".PA::F_ABON_ID." IN (".implode(',', array_map('intval', $abon_id_list)).")" : "")
            .") "
            ."SELECT ".PA::F_ABON_ID." "
            ."FROM ordered "
            ."WHERE rn = 1 "
            ."ORDER BY "
                ."(".PA::F_DATE_END." IS NULL) DESC, "
                ."CASE "
                    ."WHEN ".PA::F_DATE_END." IS NULL THEN ".PA::F_DATE_START." "
                    ."ELSE ".PA::F_DATE_END." "
                ."END DESC; "
            ."";

        return $this->query(sql: $sql, fetchVector: 0);
    }


    /**
    * Возвращает сумарную месячную абонплату из переданных прайсовых фрагментов.
    * Считает ppma, ppda и количество дней в указанном или текущем месяце.
    * @param array $pricess_apply_list -- все прикрепленные прайсы абонента
    * @param int $today -- день, который считается "сегодняшним" для определения активности прайса
    * @return float -- сумма прайсов за месяц
    */
    public static function get_ppma(array $pricess_apply_list, int $today = NA): float {

       if ($today == NA) { $today = TODAY(); } else { $today = get_date($today); }

       $PPDA = 0.0;
       $PPMA = 0.0;
       foreach ($pricess_apply_list as $PA) {
           if (get_price_apply_age($PA, $today)->value & (PAStatus::CURRENT->value | PAStatus::PAUSE_TODAY->value)) {
               $PPDA += $PA[PA::F_PPDA_VALUE];
               $PPMA += $PA[PA::F_PPMA_VALUE];
           }
       }
       return $PPDA * days_of_month($today) + $PPMA;
    }



    function get_sql_notify_by_abon_id(int $abon_id, int|string|null $limit = null): string
    {
        return "SELECT "
                . "* "
                . "FROM ".Notify::TABLE." "
                . "WHERE ".Notify::F_ABON_ID."=".$this->quote($abon_id)." "
                . "ORDER BY ".Notify::F_DATE." DESC"
                . (empty($limit) ? "" : " LIMIT {$limit}");
    }



    /**
     * Список уведомлений (СМС)
     * @param int $abon_id
     * @param int|string|null $limit
     * @return array
     */
    function get_notify_by_abon_id(int $abon_id, int|string|null $limit = null): array
    {
        $sql = $this->get_sql_notify_by_abon_id($abon_id, $limit);
        return $this->get_rows_by_sql($sql);
    }



    /**
     * Возвращает активные или последние закрытые прайсовые фрагменты абонента.
     *
     * @param int $abon_id
     * @return array
     */
    function get_pa_active_or_last(int $abon_id): array
    {
        // 1. Попытка найти активные прайсовые фрагменты
        $sql_active = "
            SELECT *
            FROM `" . PA::TABLE . "`
            WHERE 
                `" . PA::F_ABON_ID . "` = {$abon_id}
                AND (
                        `" . PA::F_DATE_END . "` IS NULL 
                        OR `" . PA::F_DATE_END . "` = 0 
                        OR `" . PA::F_DATE_END . "` >= UNIX_TIMESTAMP(CURDATE())
                    )
            ORDER BY `" . PA::F_ID . "` ASC
        ";

        // debug($sql_active, '$sql_active');

        $rows = $this->get_rows_by_sql($sql_active);

        // 2. Если активных нет — ищем последние на паузе (по максимальному дню паузы). Закрытые прайсы не рассматриваем.
        if (empty($rows)) {
            $sql_closed = "
                SELECT *
                FROM `" . PA::TABLE . "`
                WHERE 
                    `" . PA::F_ABON_ID . "` = {$abon_id} 
                    AND `" . PA::F_CLOSED . "` = 0
                    AND DATE(FROM_UNIXTIME(`" . PA::F_DATE_END . "`)) = (
                        SELECT DATE(FROM_UNIXTIME(MAX(`" . PA::F_DATE_END . "`)))
                        FROM `" . PA::TABLE . "`
                        WHERE 
                            `" . PA::F_ABON_ID . "` = {$abon_id}
                            AND `" . PA::F_DATE_END . "` IS NOT NULL
                            AND `" . PA::F_DATE_END . "` > 0
                    )
                ORDER BY `" . PA::F_DATE_END . "` DESC
            ";

            // debug($sql_closed, '$sql_closed');

            $rows = $this->get_rows_by_sql($sql_closed);
        }
        

        // foreach ($rows as &$row) {
        //     $row[PA::FF_DATE_START_STR] = date('Y-m-d H:i:s', (int)$row[PA::F_DATE_START]);
        //     $row[PA::FF_DATE_END_STR]   = ($row[PA::F_DATE_START] ? date('Y-m-d H:i:s', (int)$row[PA::F_DATE_END]) : "-");
        // }

        return $rows ?: [];
    }



    /**
     * Список прикрепленных прайсвых фрагментов, включая название прикрепленного прайса
     * @param int $abon_id
     * @param bool|null $active -- делает выборку активных или закрытых прайсов. Если NULL, то выбирает всех.
     * @return array
     */
    function get_pa_by_abon_id(int $abon_id, int|bool|null $active = null): array
    {
        $sql = "SELECT "
                . "`".Price::TABLE."`.`".Price::F_TITLE."` AS ".PA::F_PRICE_TITLE.", "
                . "`".Price::TABLE."`.`".Price::F_DESCRIPTION."` AS ".PA::F_PRICE_DESCR.", "
                . "`".PA::TABLE."`.* "
                . "FROM `".PA::TABLE."` "
                . "LEFT JOIN ".Price::TABLE." ON ".Price::TABLE.".".Price::F_ID." = ".PA::TABLE.".".PA::F_PRICE_ID." "
                . "WHERE "
                .    "`".PA::TABLE."`.`".PA::F_ABON_ID."`={$abon_id} "
                . (is_null($active) 
                    ?   ""
                    :   ($active 
                            ?   "AND "
                                . "("
                                    . "`".PA::TABLE."`.`".PA::F_DATE_END."` IS NULL "
                                    . "OR "
                                    . "`".PA::TABLE."`.`".PA::F_DATE_END."` >= UNIX_TIMESTAMP(CURDATE()) "
                                . ") "
                            :   "AND "
                                . "("
                                    . "`".PA::TABLE."`.`".PA::F_DATE_END."` IS NOT NULL "
                                    . "AND "
                                    . "`".PA::TABLE."`.`".PA::F_DATE_END."` < UNIX_TIMESTAMP(CURDATE()) "
                                . ") "
                        )
                  )
                . "ORDER BY "
                    . "(`".PA::TABLE."`.`".PA::F_DATE_END."` IS NOT NULL)," //  -- сначала идут строки с NULL
                    . "`".PA::TABLE."`.`".PA::F_DATE_END."` DESC,"          //  -- затем сортировка по убыванию date_end
                    . "`".PA::TABLE."`.`".PA::F_DATE_START."` DESC";        //  -- потом по убыванию date_start

        // debug($sql, '$sql', die:1);
        return $this->get_rows_by_sql($sql);

        // вариант:
        // (
        //   SELECT *
        //   FROM prices_apply
        //   WHERE abon_id = 458 AND date_end IS NULL
        //   ORDER BY date_start DESC
        // )
        // UNION ALL
        // (
        //   SELECT *
        //   FROM prices_apply
        //   WHERE abon_id = 458 AND date_end IS NOT NULL
        //   ORDER BY date_end DESC
        // );

    }




    function get_sql_payments(
            int      $abon_id,
            int|null $pay_type = null,
            int|null $ppp_id = null
        ): string
    {
        return "SELECT "
                . "*  "
                . "FROM "
                . "`".Pay::TABLE."` "
                . "WHERE "
                . "`".Pay::F_ABON_ID."`={$abon_id} "
                . ($pay_type ? "AND `".Pay::F_TYPE_ID."`=1 " : "")
                . ($ppp_id ? "AND `".Pay::F_PPP_ID."` = {$ppp_id} " : "")
                . "ORDER BY "
                . "`".Pay::TABLE."`.`".Pay::F_DATE."` DESC";
    }



    function get_payments(
            int      $abon_id,
            int|null $pay_type = null,
            int|null $ppp_id = null
        ): array
    {
        return $this->get_rows_by_sql($this->get_sql_payments(abon_id: $abon_id, pay_type: $pay_type, ppp_id: $ppp_id));
    }



    /**
     * Возвращает список предприятий-клиентов привязанных к указанному пользователю
     * @param int $uid -- ID пользователя
     * @return array -- список предприятий
     */
    function get_firms_by_uid_cli(int $uid): array
    {
        $sql = "SELECT
                ts_firms_users.firm_id,
                ts_firms_users.user_id,
                firm_list.*

                FROM ts_firms_users
                    LEFT JOIN firm_list ON firm_list.id = ts_firms_users.firm_id

                WHERE
                    ts_firms_users.user_id=$uid
                    AND firm_list.has_active
                    AND firm_list.has_client";

        return $this->get_rows_by_sql($sql);
    }



    /**
     * Возвращает все записи из таблицы firm_list, которые связаны с абонентом (abon_id) через таблицы prices_apply и tp_list.
     * Связь осуществляется через net_router_id и firm_id, и учитываются только те записи, которые актуальны на текущий момент
     * (то есть, период действия еще не закончился или не ограничен).
     *
     * @param int $abon_id
     * @return array
     */
    function get_agents_by_abon_id(int $abon_id): array {
        $sql = "SELECT
                *,
                id AS firm_id
                FROM
                firm_list
                WHERE
                id IN
                (
                    SELECT
                    firm_id
                    FROM
                    tp_list
                    WHERE
                    id IN
                    (
                        SELECT
                        net_router_id
                        FROM
                        prices_apply
                        WHERE
                        (abon_id = $abon_id)
                        AND
                        (
                            (
                                (date_start < UNIX_TIMESTAMP()) AND
                                (isnull(date_end))
                            )
                            OR
                            (
                                date_end > UNIX_TIMESTAMP()
                            )
                        )
                        GROUP BY net_router_id
                    )
                    GROUP BY firm_id
                )";

        return $this->get_rows_by_sql($sql);
    }



    /**
     * Возвращает все записи из таблицы firm_list, которые связаны с абонентом (abon_id) через таблицы prices_apply и tp_list.
     * Запрос не учитывает временные ограничения (date_start и date_end). Он просто ищет все записи,
     * связанные с абонентом, без учета актуальности периода действия.
     * @param int $abon_id
     * @return array
     */
    function get_agents_by_abon_id_all(int $abon_id): array {
        $sql = "SELECT
                *,
                id AS firm_id
                FROM
                firm_list
                WHERE
                id IN
                (
                    SELECT
                    firm_id
                    FROM
                    tp_list
                    WHERE
                    id IN
                    (
                        SELECT
                        net_router_id
                        FROM
                        prices_apply
                        WHERE (abon_id = $abon_id)
                        GROUP BY net_router_id
                    )
                    GROUP BY firm_id
                )";

        return $this->get_rows_by_sql($sql);
    }



    function is_payer(int $abon_id): bool {
        return $this->get_abon($abon_id)[Abon::F_IS_PAYER];
    }



    /**
     * Кэширование статусов абонентов
     */
    private static $CASHE_ABON_STATE_LIST = array();



    function get_abon_state(int $abon_id): int {
        if (!array_key_exists($abon_id, self::$CASHE_ABON_STATE_LIST)) {

            /**
             * Проверить валидность AID
             */
            if ($abon_id == MikAbonStatus::ABON_0) {

                self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::ABON_0;

            } elseif ($abon_id == MikAbonStatus::ABON_XZ) {

                self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::NA;

            } elseif ($abon_id == MikAbonStatus::ABON_SW) {

                self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::SW;

            } elseif (!$this->validate_id(Abon::TABLE, $abon_id)) {

                self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::NA;

            } else {
                /**
                 * Проверка: НЕ плательщик
                 */
                if (!$this->is_payer($abon_id)) {

                    self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::OFF;

                } else {
                    /**
                     * Если ППМА == 0, то посчитать количество дней и определить
                     * просто пауза или длинаая пауза
                     */
                    $prices_apply_all = $this->get_pa_by_abon($abon_id);
                    $ppma = self::get_ppma($prices_apply_all);
                    if ($ppma == 0) {
                        $last = self::get_last_PA($abon_id, $prices_apply_all);
                        $pause_days = (TODAY() - $last['off_time']) / (60 * 60 * 24);
                        if ($pause_days > App::get_config('LONG_PAUSED_DAYS')) {

                            self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::LONG_PAUSED;

                        } else {

                            self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::PAUSED;
                        }
                    } else {
                        /**
                         * если есть прайс, то считаем сколько оплачено дней
                         * если оплаченных дней меньше точки уведомлений, то статус уведомления
                         * Если оплачсенных дней больше точки уведомления, то статус ОК
                         */
                        $ppda =  $ppma / days_of_month();
                        $cost = self::get_pa_cost_sum($prices_apply_all); // всего начислено за услуги
                        $pays = self::get_payments_pay_sum($abon_id); // всего внесено (оплачено) на ЛС
                        $ball = $pays - $cost; // остаток на ЛС
                        $prepayed_days = $ball / $ppda; // предоплачено дней

                        $a = $this->get_abon($abon_id);

                        // duty_max_warn Индекс int Количество оплаченных дней, при пересечении которых отправлять предупреждение абоненту об оплате
                        if ($prepayed_days < $a['duty_max_off']) {

                            self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::WARN_OFF;

                        } elseif ($prepayed_days < $a['duty_max_warn']) {

                            self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::WARN_PAY;

                        } else {

                            self::$CASHE_ABON_STATE_LIST[$abon_id] = BillAbonStatus::OK;

                        }
                    }
                }
            }
        }
        return self::$CASHE_ABON_STATE_LIST[$abon_id];
    }



    function get_abon_state_img(int $abon_id, string $title_prefix='', int $icon_width = Icons::ICON_WIDTH_DEF, int $icon_height = Icons::ICON_HEIGHT_DEF, $style = ""): string {
        switch ($this->get_abon_state($abon_id)) {
            case BillAbonStatus::NA:
                return paint(s: "<img src='". Icons::SRC_ABON_NA."' alt=[NA] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GRAY, title: $title_prefix."[{$abon_id}] ". BillAbonStatusTitle::NA."") ;
                //break;
            case BillAbonStatus::ABON_0:
                return paint(s: "<img src='".Icons::SRC_ABON_0."' alt=[NA] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GRAY, title: $title_prefix."".BillAbonStatusTitle::ABON_0."");
                //break;
            case BillAbonStatus::SW:
                return paint(s: "<img src='".Icons::SRC_SW."' alt=[SW] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GRAY, title: $title_prefix."".BillAbonStatusTitle::SW."") ;
                //break;
            case BillAbonStatus::OFF:
                return paint(s: "<img src='".Icons::SRC_ABON_OFF."' alt=[OFF] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GRAY, title: $title_prefix."".BillAbonStatusTitle::OFF."") ;
                //break;
            case BillAbonStatus::LONG_PAUSED:
                return paint(s: "<img src='".Icons::SRC_ABON_LONG."' alt=[LONG] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GRAY, title: $title_prefix."".BillAbonStatusTitle::LONG."") ;
                //break;
            case BillAbonStatus::PAUSED:
                return paint(s: "<img src='".Icons::SRC_ABON_PAUSED."' alt=[PAUSE] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: ORANGE, title: $title_prefix."".BillAbonStatusTitle::PAUSED."") ;
                //break;
            case BillAbonStatus::WARN_OFF:
                return paint(s: "<img src='".Icons::SRC_ABON_WARN2."' alt=[WARN2] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: ORANGE, title: $title_prefix."".BillAbonStatusTitle::WARN2."") ;
                //break;
            case BillAbonStatus::WARN_PAY:
                return paint(s: "<img src='".Icons::SRC_ABON_WARN."' alt=[WARN] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GREEN, title: $title_prefix."".BillAbonStatusTitle::WARN."") ;
                //break;
            case BillAbonStatus::OK:
                return paint(s: "<img src='".Icons::SRC_ABON_OK."' alt=[OK] width={$icon_width} height={$icon_height} style=\"{$style}\" >", color: GREEN, title: $title_prefix."".BillAbonStatusTitle::OK."") ;
                //break;

            default:
                throw new \Exception('Этого не должно быть');
                //break;
        }
    }




    /**
     * Для указанного абонента возвращает последние закрытый, все текущие и все будущие прайсы.
     * @param int $abon_id -- ИД абонента для которого ищутся правйсовые фрагменты
     * @param array $pa_list -- массив прайсовых фрагментов из которого делается выборка
     * @return array -- возвращает массив:
     *                  $last['off'] = array(prices_apply) -- последние закрытые
     *                  $last['cur'] = array(prices_apply) -- все текущие
     *                  $last['fut'] = array(prices_apply) -- все будущие
     */
    public static function get_last_PA(int $abon_id, array &$pa_list): array {
        $last['off'] = array();
        $last['cur'] = array();
        $last['fut'] = array();
        $last['off_time'] = -1;
        $last['cur_time'] = -1;
        $last['fut_time'] = -1;
        /**
         * Ищем даты последних включенных и отключенных прайсов
         */
        foreach ($pa_list as $pa_id => $pa_item) {
            if ($pa_item['abon_id'] == $abon_id) {
                switch (get_price_apply_age($pa_item)) {
                    case PAStatus::CLOSED:
                    case PAStatus::PAUSE:
                        if ($pa_item['date_end'] > $last['off_time']) {
                            $last['off_time'] = $pa_item['date_end'];
                        }
                        break;
                    case PAStatus::CURRENT:
                    case PAStatus::PAUSE_TODAY:
                        if ($pa_item['date_start'] > $last['cur_time']) {
                            $last['cur_time'] = $pa_item['date_start'];
                        }
                        break;
                    case PAStatus::FUTURE:
                        if ($pa_item['date_start'] > $last['fut_time']) {
                            $last['fut_time'] = $pa_item['date_start'];
                        }
                        break;
                }
            }
        }
        /**
         * Считываем все прайсовые фрагенты по найденным датам
         */
        foreach ($pa_list as $pa_id => $pa_item) {
            if ($pa_item['abon_id'] == $abon_id) {
                switch (get_price_apply_age($pa_item)) {
                    case PAStatus::CLOSED:
                    case PAStatus::PAUSE:
                        if ($pa_item['date_end'] == $last['off_time']) { $last['off'][] = $pa_item; }
                        break;
                    case PAStatus::CURRENT:
                    case PAStatus::PAUSE_TODAY:
                        $last['cur'][] = $pa_item;
                        break;
                    case PAStatus::FUTURE:
                        $last['fut'][] = $pa_item;
                        break;
                }
            }
        }
        return $last;
    }



//    function get_abons_by_user_id($user_id) {
//        $SQL = "SELECT "
//                . "* "
//                . "FROM abons "
//                . "WHERE user_id=".$user_id." "
//                . "ORDER BY date_join ASC" ;
//        $abons = get_rows_by_sql($SQL);
//        foreach ($abons as &$A) {
//            $A['abon_id']           = $A['id'];
//            $A['date_join_str']     = date("Y-m-d", $A['date_join']);
//            $A['created_date_str']  = date("Y-m-d", $A['created_date']);
//            $A['modified_date_str'] = date("Y-m-d", $A['modified_date']);
//        }
//        return $abons;
//    }


//    /**
//     * Возвращает ABON_ID первого встретившегося активоного (is_payer=1) абонента,
//     * подключенного к данному пользователю
//     * @param int $user_id
//     * @return int -- $abon_id или -1 если список пуст
//     */
//    function get_abon_id_first_by_user_id(int $user_id): int {
//        $SQL = "SELECT `id` FROM `abons` WHERE (`user_id`=$user_id) AND (`is_payer`=1) LIMIT 1";
//        $rez = $this->get_rows_by_sql($SQL);
//        if (mysqli_num_rows($rez) > 0) {
//            return mysqli_fetch_assoc($rez)['id'];
//        } else {
//            return -1;
//        }
//
//    }


    function get_pa_sum(int $abon_id): float {
        $sql = "SELECT "
                . "SUM(cost_value) AS cost_sum "
                . "FROM prices_apply "
                . "WHERE abon_id=".$abon_id;
        return floatval($this->get_rows_by_sql($sql)[0]['cost_sum']);
    }


    /**
     * Возвращает сумму зачисленных платежей
     * SELECT SUM(pay) AS pay_sum FROM payments WHERE abon_id=$abon_id;
     * @param int $abon_id
     * @return float -- сумма зачисленных платежей
     */
    function get_payments_pay_sum(int $abon_id): float {
        $sql = "SELECT "
                . "SUM(pay) AS pay_sum "
                . "FROM payments "
                . "WHERE abon_id=".$abon_id;
        return floatval($this->get_rows_by_sql($sql)[0]['pay_sum']);
    }


    function get_abon_rest(int $abon_id, ?int $today = null, bool $on_error_null = true): array|null {
        $today ??= time();
        $rest = $this->get_row_by_id(AbonRest::TABLE, $abon_id, AbonRest::F_ABON_ID);

        if (empty($rest) && (!$on_error_null)) { 
            $rest = [
                AbonRest::F_ABON_ID => $abon_id,
                AbonRest::F_SUM_PAY => 0,
                AbonRest::F_SUM_COST => 0,
                AbonRest::F_SUM_PPMA => 0,
                AbonRest::F_SUM_PPDA => 0,
                AbonRest::F_MODIFIED => time(),
           ];
        }

        if ($rest) { 
            update_rest_fields($rest, $today);
            if ($rest[AbonRest::F_SUM_PP30A] == 0) {
                $rest[AbonRest::F_DATE_PAUSED] = $this->get_date_pa_pause_last($abon_id);
            }
            return $rest;
        } else {
            return null;
        }
    }

    
    
     /**
      * Через TS_USER_TP
      */
     function is_ppp_my_owner(int $ppp_id, int|null $user_id = null): bool {
         $ppp_list = $this->get_ppp_my_by_owner(user_id: $user_id);
         $ppp = find_row_by_field_value($ppp_list, Ppp::F_ID, $ppp_id);
         return !is_null($ppp);
     }

    /**
     * Через Сотрудники - Предприятия - ППП
     */
    function is_ppp_my_employee(int $ppp_id, ?int $user_id = null): bool { 
        $user_id ??= App::get_user_id();
        return 
            1 === $this->get_count_by_sql(
                    sql: "SELECT * FROM `".Ppp::TABLE."` WHERE "
                            . "(`".Ppp::F_ID."` = {$ppp_id}) AND "
                            . "(`".Ppp::F_FIRM_ID."` IN (SELECT `".TSUserFirm::F_FIRM_ID."` FROM `".TSUserFirm::TABLE."` WHERE `".TSUserFirm::F_USER_ID."` = {$user_id}))",
                    field_count: Ppp::F_ID);
    }



    /**
     * Возвращает пункты приёма платежей (ППП) предприятий, которые обслуживают
     * техплощадки (ТП), связанные с пользователем.
     *
     * Цепочка: пользователь → его ТП (TSUserTp) → активные ТП → предприятия (Firm)
     * → ППП этих предприятий. Все фильтры необязательны и объединяются через AND.
     *
     * @param int|null $active        Фильтр по Ppp::F_ACTIVE (0|1). null — без фильтра.
     * @param int|null $type_id       Фильтр по Ppp::F_TYPE_ID. null — без фильтра.
     * @param int|null $abon_payments Фильтр по Ppp::F_ABON_PAYMENTS (0|1). null — без фильтра.
     * @param int|null $owner_id      Фильтр по Ppp::F_OWNER_ID. null — без фильтра.
     * @param int|null $user_id       ID пользователя. null — текущий пользователь (App::get_user_id()).
     *
     * @return array<int, array<string, mixed>> Строки таблицы Ppp, отсортированные по F_TITLE.
     *         Пустой массив, если пользователь не определён или у него нет активных ТП.
     */
    function get_ppp_my_by_owner(
        ?int $active = null,
        ?int $type_id = null,
        ?int $abon_payments = null,
        ?int $owner_id = null,
        ?int $user_id = null
    ): array {
        $user_id = (int)($user_id ?? App::get_user_id());
        if ($user_id <= 0) {
            return [];
        }

        // Предприятия, обслуживающие активные ТП пользователя
        $sql = "SELECT *
                FROM `" . Ppp::TABLE . "`
                WHERE `" . Ppp::F_FIRM_ID . "` IN (
                    SELECT `" . TP::F_FIRM_ID . "`
                    FROM `" . TP::TABLE . "`
                    WHERE `" . TP::F_ID . "` IN (
                        SELECT `" . TSUserTp::F_TP_ID . "`
                        FROM `" . TSUserTp::TABLE . "`
                        WHERE `" . TSUserTp::F_USER_ID . "` = {$user_id}
                    )
                    AND `" . TP::F_ACTIVE . "` = 1
                )";

        // Необязательные фильтры по ППП (значения int — интерполяция безопасна)
        if ($active !== null)        { $sql .= " AND `" . Ppp::F_ACTIVE . "` = {$active}"; }
        if ($type_id !== null)       { $sql .= " AND `" . Ppp::F_TYPE_ID . "` = {$type_id}"; }
        if ($abon_payments !== null) { $sql .= " AND `" . Ppp::F_ABON_PAYMENTS . "` = {$abon_payments}"; }
        if ($owner_id !== null)      { $sql .= " AND `" . Ppp::F_OWNER_ID . "` = {$owner_id}"; }

        $sql .= " ORDER BY `" . Ppp::F_TITLE . "` ASC";

        return $this->get_rows_by_sql($sql);
    }
    


    /**
     * Возвращает пункты приёма платежей (ППП) активных предприятий, связанных с пользователем.
     *
     * Цепочка: пользователь → предприятия (TSUserFirm) → активные предприятия (Firm::F_HAS_ACTIVE = 1)
     * → ППП этих предприятий. Все фильтры необязательны и объединяются через AND.
     *
     * @param int|null   $active        Фильтр по Ppp::F_ACTIVE (0|1). null — без фильтра.
     * @param array|null $type_id       Фильтр по Ppp::F_TYPE_ID, список ID типов.
     *                                  null или пустой массив — без фильтра.
     * @param int|null   $abon_payments Фильтр по Ppp::F_ABON_PAYMENTS (0|1). null — без фильтра.
     * @param int|null   $owner_id      Фильтр по Ppp::F_OWNER_ID. null — без фильтра.
     * @param int|null   $user_id       ID пользователя. null — текущий пользователь (App::get_user_id()).
     *
     * @return array<int, array<string, mixed>> Строки таблицы Ppp, отсортированные по F_ORDER_NUM, F_ACTIVE.
     *         Пустой массив, если пользователь не определён или не связан ни с одним активным предприятием.
     */
    function get_ppp_my_by_firms(
        ?int $active = null,
        ?array $type_id = null,
        ?int $abon_payments = null,
        ?int $owner_id = null,
        ?int $user_id = null
    ): array {
        $user_id = (int)($user_id ?? App::get_user_id());
        if ($user_id <= 0) {
            return [];
        }

        // null или [] — без фильтра по типу
        if (!empty($type_id)) {
            $type_id = array_unique(array_map('intval', $type_id), SORT_NUMERIC);
        } else {
            $type_id = null;
        }

        // Основной запрос: ППП. Предприятия пользователя берутся подзапросом,
        // чтобы фильтры и сортировка относились только к таблице ППП.
        $sql = "SELECT *
                FROM `" . Ppp::TABLE . "`
                WHERE `" . Ppp::F_FIRM_ID . "` IN (
                    SELECT uf.`" . TSUserFirm::F_FIRM_ID . "`
                    FROM `" . TSUserFirm::TABLE . "` uf
                    JOIN `" . Firm::TABLE . "` f
                        ON f.`" . Firm::F_ID . "` = uf.`" . TSUserFirm::F_FIRM_ID . "`
                    WHERE uf.`" . TSUserFirm::F_USER_ID . "` = {$user_id}
                       AND f.`" . Firm::F_HAS_ACTIVE . "` = 1
                )";

        // Необязательные фильтры по ППП (значения int — интерполяция безопасна)
        if ($active !== null)        { $sql .= " AND `" . Ppp::F_ACTIVE . "` = {$active}"; }
        if ($type_id !== null)       { $sql .= " AND `" . Ppp::F_TYPE_ID . "` IN (" . implode(',', $type_id) . ")"; }
        if ($abon_payments !== null) { $sql .= " AND `" . Ppp::F_ABON_PAYMENTS . "` = {$abon_payments}"; }
        if ($owner_id !== null)      { $sql .= " AND `" . Ppp::F_OWNER_ID . "` = {$owner_id}"; }

        $sql .= " ORDER BY `" . Ppp::F_ORDER_NUM . "` ASC, `" . Ppp::F_ACTIVE . "` DESC";

        return $this->get_rows_by_sql($sql);
    }

    
    
    /**
     * Возвращает пункты приёма платежей (ППП), доступные абоненту для оплаты.
     *
     * Цепочка: прайсовые фрагменты (PA) → активные техплощадки (TP)
     * → обслуживаемые предприятия (Firm) → ППП этих предприятий.
     *
     * Источник прайсовых фрагментов:
     *  - $from_pa_list, если передан (имеет приоритет);
     *  - иначе активные (или последние) ПФ абонента $abon_id.
     *
     * @param int|null   $abon_id      ID абонента. Используется, если $from_pa_list === null.
     * @param array|null $from_pa_list Готовый список прайсовых фрагментов (строки таблицы PA).
     *                                 Пустой массив допустим и даёт пустой результат.
     *
     * @return array<int, array<string, mixed>> Строки таблицы Ppp с Ppp::F_ABON_PAYMENTS = 1,
     *         отсортированные по F_ORDER_NUM, F_TITLE. Пустой массив, если нет ПФ,
     *         активных ТП или обслуживающих предприятий.
     *
     * @throws \InvalidArgumentException Если не передан ни $abon_id, ни $from_pa_list.
     */
    function get_ppp_for_pay(?int $abon_id = null, ?array $from_pa_list = null): array {
        if ($abon_id === null && $from_pa_list === null) {
            throw new \InvalidArgumentException("Один из параметров должен быть установлен", 1);
        }

        // 1. Прайсовые фрагменты -> ID техплощадок (уникальные, без пустых)
        $pa_list = $from_pa_list ?? $this->get_pa_active_or_last($abon_id);
        $tp_id_list = array_unique(
            array_filter(array_map('intval', array_column($pa_list, PA::F_TP_ID))),
            SORT_NUMERIC
        );
        
        if (!$tp_id_list) {
            return [];
        }

        // 2. Только активные ТП -> ID обслуживающих предприятий
        $tp_list = $this->get_tp_list(id_list: $tp_id_list, status: 1 /* active */);
        $firm_id_list = array_unique(
            array_filter(array_map('intval', array_column($tp_list, TP::F_FIRM_ID))),
            SORT_NUMERIC
        );
        if (!$firm_id_list) {
            return [];
        }

        // 3. ППП (пункты приёма платежей) этих предприятий, принимающие платежи от абонентов
        $ppp_list = $this->get_rows_by_where(
            table: Ppp::TABLE,
            where: Ppp::F_FIRM_ID . ' IN (' . implode(',', $firm_id_list) . ') AND ' . Ppp::F_ABON_PAYMENTS . '=1',
            order_by: Ppp::F_ORDER_NUM . ' ASC, ' . Ppp::F_TITLE . ' ASC'
        );
        return $ppp_list;
    }    
    
    

    /**
     * Возвращает запись абонента по его хэшу
     *
     * Обрабатывает исключения из get_row_by_id():
     * - при исключении пишет сообщение в очередь и возвращает null
     * - иначе возвращает результат как есть (массив или null)
     *
     * @param string $hash Хэш абонента
     * @return array|null Запись абонента или null
     */
    public function get_abon_by_hash(string $hash): array|null
    {
        try {
            return $this->get_row_by_id(
                table_name: Abon::TABLE,
                field_id:   Abon::F_ID_HASH,
                id_value:   $hash
            );
        } catch (\Exception $exc) {
            MsgQueue::msg(
                MsgType::ERROR,
                __('Error retrieving subscriber by hash | Ошибка получения абонента по хэшу | Помилка отримання абонента за хешем')
                    . ': ' . $exc->getMessage()
            );
            return null;
        }
    }

    

    function get_abon_address(int $aid): string|null
    {
        if (!$this->validate_id(Abon::TABLE, $aid, Abon::F_ID)) { return null; }
        $a = $this->get_abon($aid);
        return (isset($a[Abon::F_ADDRESS]) ? $a[Abon::F_ADDRESS] : '');
    }



    /**
     * Возвращает ассоциативный массив с полями пользователя.
     * На вход получает ID абонента.
     * @param int $abon_id -- ID абонента
     * @return array
     */
    function get_user_by_abon_id(int $abon_id): array {
        return $this->get_user($this->get_abon($abon_id)[Abon::F_USER_ID]);
    }



    function get_user_id_by_abon_id(int $abon_id): int {
        return $this->get_user($this->get_abon($abon_id)[Abon::F_USER_ID])[User::F_ID];
    }


    /**
     * Возвращает html строку '[$]' флажка, показывающую является ли абонент или пользователь плательщиком
     * @param int|null $aid
     * @param int|null $uid
     */
    function get_html_chek_payer(int|null $aid = null, int|null $uid = null, ?int $width = null, ?int $height = 16): string {
        $payer = false;
        if (!is_null($aid)) {
            $abon = $this->get_abon($aid);
            $payer = $abon[Abon::F_IS_PAYER];
        } elseif (!is_null($uid)) {
            $A = $this->get_rows_by_field(Abon::TABLE, field_name: Abon::F_USER_ID, field_value: $uid);
            foreach ($A as $abon) {
                if ($abon[Abon::F_IS_PAYER]) {
                    $payer = true;
                    break;
                }
            }
        }
        $check0 = "<font color=gray>"  . "<img src='" . Icons::SRC_ABON_OFF . "' alt='[-]' ".($height ? "height={$height}" : "")." ".($width ? "width={$width}" : "")." >" . "</font>";
        $check1 = "<font color=green>" . "<img src='" . Icons::SRC_ABON_OK  . "' alt='[+]' ".($height ? "height={$height}" : "")." ".($width ? "width={$width}" : "")." >" . "</font>";

        return get_html_CHECK(has_check: $payer, title_on: 'Есть подключения в статусе "Плательщик"', title_off: 'Не "Плательщик" ', check0: $check0, check1: $check1);
    }



    /**
     * Возвращает текстовую строку-ссылку на страницу пользователя
     * @param int $user_id
     * @return string -- Строка с html-кодом
     */
    function url_user_form(int $user_id): string {
        $payer = $this->get_html_chek_payer(uid: $user_id);
        return "<nobr><a href='".Abon::URI_VIEW."/{$user_id}' target=_blank title='". $this->get_user_name($user_id)."' >$user_id</a>&nbsp;{$payer}</nobr>";
    }



    /**
     * Возвращает текстовую строку-ссылку на страницу абонента (пользователя
     * @param int $abon_id
     * @return string -- Строка с html-кодом
     */
    function url_abon_form(int $abon_id, bool $show_icon = true): string {
        if (is_null($abon_id) || $abon_id == 0 || !$this->validate_id_abon($abon_id)) { return $abon_id; }
        $state = ($show_icon ? "&nbsp;" . $this->get_abon_state_img($abon_id) : "");
        return "<nobr>" . a(href: URL_HOST . Abon::URI_VIEW . "/{$abon_id}", text: "{$abon_id}", title: $this->get_abon_address($abon_id), target: "_blank") . "{$state}</nobr>";
    }



    function get_invoice(int $id): array {
        return $this->get_row_by_id(Invoice::TABLE, $id, Invoice::F_ID);
    }



    /**
     * Выполняет поиск счетов по указанным полям фильтра.
     *
     * Метод динамически формирует SQL-запрос на основе переданного массива
     * фильтрации. В поиск включаются только поля, присутствующие в массиве
     * `$filter` и имеющие непустые значения.
     *
     * Тип сравнения зависит от типа поля:
     * - поля из Invoice::STR_TYPES ищутся через LIKE '%значение%';
     * - поля из Invoice::INT_TYPES сравниваются как целые числа;
     * - поля из Invoice::FLOAT_TYPES сравниваются с точностью до копеек
     *   (значение умножается на 100 и округляется);
     * - поля из Invoice::FLAGS сравниваются как булевы флаги (0/1).
     *
     * Для защиты от ошибочных запросов каждое поле фильтра проверяется на
     * наличие в списке Invoice::SEARSH_FIELDS. Если обнаружено неизвестное
     * поле или поле отсутствует в массивах типов, метод завершает работу,
     * записывает сообщение об ошибке в self::$errors и возвращает null.
     *
     * Результат сортируется по:
     *   1. ID абонента (по возрастанию);
     *   2. Номеру счёта (по убыванию).
     *
     * Пример:
     *
     * <code>
     * $list = $model->find_invoices([
     *     Invoice::F_ABON_ID        => 12345,
     *     Invoice::F_FIRM_PAYER_STR => 'Ромашка',
     *     Invoice::F_IS_PAID        => 1,
     * ]);
     * </code>
     *
     * @param array $filter Ассоциативный массив условий поиска
     *                      [поле => значение].
     *
     * @return array|null Массив найденных счетов либо null при ошибке.
     */
    public function find_invoices(array $filter): array|null
    {
        $sql = "SELECT * FROM `" . Invoice::TABLE . "` WHERE 1 ";
        $params = [];
        foreach ($filter as $field => $value) {

            if (!in_array($field, Invoice::SEARCH_FIELDS, true)) {
                self::$errors[] = __('Invalid filter field | Не допустимое поле фильтра | Не допустиме поле фільтра') . ": {$field}";
                return null;
            }
            
            if ($value === '' || $value === null) {
                continue;
            }
            
            if (in_array($field, Invoice::FLAGS, true)) {
                $sql .= " AND `{$field}` = :{$field}";
                $params[$field] = (int)(bool)$value;
            } elseif (in_array($field, Invoice::INT_TYPES, true)) {
                $sql .= " AND `{$field}` = :{$field}";
                $params[$field] = (int)$value;
            } elseif (in_array($field, Invoice::FLOAT_TYPES, true)) {
                $sql .= " AND CAST(ROUND(`{$field}` * 100, 0) AS SIGNED) = :{$field}";
                $params[$field] = (int)round($value * 100);
            } elseif (in_array($field, Invoice::STR_TYPES, true)) {
                $sql .= " AND `{$field}` LIKE :{$field}";
                $params[$field] = "%{$value}%";
            } else {
                throw new \Exception('find_invoices: ' . __('Field missing from field type arrays | Поле отсутствует в массивах типов полей | Поле відсутнє у масивах типів полів') . ": {$field}");
            }

        }
        $sql .= " ORDER BY `" . Invoice::F_ABON_ID . "` ASC, `" . Invoice::F_INV_NO . "` DESC";
        return $this->query($sql, $params);
    }



    /**
     * Поиск платежей по набору полей.
     *
     * В массиве $filter указываются поля таблицы payments и их значения.
     * Поля со значением null или пустой строкой не участвуют в поиске.
     *
     * Типы сравнения:
     * - FLAG_FIELDS  → точное сравнение после приведения к bool/int
     * - INT_FIELDS   → точное числовое сравнение
     * - FLOAT_FIELDS → сравнение с точностью до копеек
     * - TEXT_FIELDS  → поиск через LIKE
     *
     * Разрешены только поля из Pay::SEARCH_FIELDS.
     *
     * @param array $filter Массив фильтров вида [поле => значение]
     *
     * @return array|null
     */
    public function find_payments(array $filter): array|null
    {
        $sql = "SELECT * FROM `" . Pay::TABLE . "` WHERE 1 ";
        $params = [];
        foreach ($filter as $field => $value) {

            if (!in_array($field, Pay::SEARCH_FIELDS, true)) {
                self::$errors[] = __('Invalid filter field | Не допустимое поле фильтра | Не допустиме поле фільтра') . ": {$field}";
                return null;
            }

            if ($value === '' || $value === null) {
                continue;
            }

            if (in_array($field, Pay::FLAG_FIELDS, true)) {
                $sql .= " AND `{$field}` = :{$field}";
                $params[$field] = (int)(bool)$value;
            } elseif (in_array($field, Pay::INT_FIELDS, true)) {
                $sql .= " AND `{$field}` = :{$field}";
                $params[$field] = (int)$value;
            } elseif (in_array($field, Pay::FLOAT_FIELDS, true)) {
                $sql .= " AND CAST(ROUND(`{$field}` * 100, 0) AS SIGNED) = :{$field}";
                $params[$field] = (int)round((float)$value * 100);
            } elseif (in_array($field, Pay::TEXT_FIELDS, true)) {
                $sql .= " AND `{$field}` LIKE :{$field}";
                $params[$field] = "%{$value}%";
            } else {
                throw new \Exception('find_payments: ' . __('Field missing from field type arrays | Поле отсутствует в массивах типов полей | Поле відсутнє у масивах типів полів') . ": {$field}");
            }
        }
        $sql .= " ORDER BY `" . Pay::F_DATE . "` DESC, `" . Pay::F_ID . "` DESC";
        return $this->query($sql, $params);
    }    



    function get_invoices_sql(int $abon_id): string {
        return "SELECT * FROM `".Invoice::TABLE."` WHERE `".Invoice::F_ABON_ID."`={$abon_id} ORDER BY `".Invoice::TABLE."`.`".Invoice::F_ID."` DESC";
    }



    /**
     * Возвращает списко Счетов-Фактур (СФ) по указанной дате.
     * Выборка идет оператором LIKE.
     * При указании точной даты вида '01.08.2023' найдет полную дату.
     * При указании частичной даты вида '%.08.2023' найдет все счета за указанный месяц.
     * @param int $abon_id -- ИД абонента, которому выписаны СФ
     * @param string $invoice_date -- дата СФ вида '01.08.2023' или '%.08.2023'
     * @return array -- список найденных Счетов
     */
    function get_invoice_list_by_sf_date(int $abon_id, string $invoice_date): array {
        $sql = "SELECT
            sf_list.id,
            sf_list.firm_contragent_id,
            contragent.name_short       AS firm_contragent_name,
            sf_list.firm_agent_id,
            agent.name_short            AS firm_agent_name,
            sf_list.user_id,
            sf_list.abon_id,
            sf_list.sf_no,
            sf_list.sf_date,
            sf_list.sf_firm,
            sf_list.sf_count,
            sf_list.sf_cost_1,
            sf_list.sf_cost_all,
            sf_list.sf_text,
            sf_list.sf_is_paid,
            sf_list.akt_date,
            sf_list.modified_date,
            sf_list.modified_uid
            FROM sf_list
                LEFT JOIN firm_list AS contragent ON contragent.id = sf_list.firm_contragent_id
                LEFT JOIN firm_list AS agent      ON agent.id      = sf_list.firm_agent_id
            WHERE (abon_id = '$abon_id') AND (sf_date LIKE '$invoice_date')";

        return $this->get_rows_by_sql($sql);
    }



    /**
     * Возвращает список предприятий, обслуживающих абонента.
     * Выбирается терез ПФ --> ТП --> Обслуживаемое Предприятие
     * @param int $abon_id
     * @return array
     */
    function get_agent_id_list(int $abon_id): array {
        $pa_list = $this->get_pa_by_abon_id($abon_id, active: 1);
        $tp_id_list = array_unique(array_column($pa_list, PA::F_TP_ID));
        if ($tp_id_list) {
            $tp_list = $this->get_tp_list(id_list: $tp_id_list, status: 1);
            $agent_id_list = array_unique(array_column($tp_list, TP::F_FIRM_ID));
            return $agent_id_list;
        }
        return [];
    }


    function get_agent_list(int $abon_id): array {
        $agent_id_list = $this->get_agent_id_list($abon_id);
        if ($agent_id_list) {
            return $this->get_firms(firm_id_list: $agent_id_list, has_active: 1);
        }
        return [];
    }

    

    /**
     * Получает список активных ППП, поддерживающих указанный тип API.
     *
     * Логика выборки:
     *  - выбираются только записи с `Ppp::F_ACTIVE = 1`;
     *  - если задан `$auto_pay_reg`, дополнительно фильтруется по
     *    `Ppp::F_API_AUTO_PAY_REG` (0 или 1);
     *  - если текущий пользователь НЕ является billing-пользователем
     *    (id из конфига `billing_user_id`), выборка дополнительно ограничивается
     *    его `Ppp::F_OWNER_ID`;
     *  - для billing-пользователя фильтр по владельцу игнорируется
     *    (возвращаются ППП всех владельцев);
     *  - фильтрация по `$api_type` выполняется в PHP через `is_supported_api()`,
     *    т.к. поле `Ppp::F_API_TYPE` содержит CSV-список типов API
     *    (например, `"bank_card, mono_pay"`), а SQL `LIKE '%...%'` давал бы
     *    ложные срабатывания на подстроках (`"card"` ⊂ `"bank_card"`).
     *
     * @param string    $api_type     Тип API для фильтрации (например, `"bank_card"`,
     *                                `"mono_pay"`). Сравнивается с элементами
     *                                CSV-списка `Ppp::F_API_TYPE` после `trim()`
     *                                (точное совпадение).
     * @param bool|int|null $auto_pay_reg Если задано, фильтрует по флагу
     *                                `Ppp::F_API_AUTO_PAY_REG` (`true` → 1,
     *                                `false` → 0). `null` — без фильтра.
     *
     * @return array<int, array<string, mixed>> Список строк таблицы `Ppp::TABLE`
     *         (`ppp_list`), удовлетворяющих условиям. Пустой массив, если ничего
     *         не найдено или пользователь не авторизован.
     *
     * @throws \Throwable При ошибке выполнения запроса к БД.
     */
    function get_ppp_list_by_api(string $api_type, null|bool|int $auto_pay_reg = null): array
    {
        $owner_id = App::get_user_id();
        if ($owner_id === null) {
            return [];
        }

        $billing_id_raw = App::get_config('billing_user_id');
        $billing_id = $billing_id_raw !== null ? (int) $billing_id_raw : null;
        $is_billing = ($billing_id !== null && $owner_id === $billing_id);

        $where = "`" . Ppp::F_ACTIVE . "`=1";
        if ($auto_pay_reg !== null) {
            $where .= " AND `" . Ppp::F_API_AUTO_PAY_REG . "`=" . (int) $auto_pay_reg;
        }
        if (!$is_billing) {
            $where .= " AND `" . Ppp::F_OWNER_ID . "`=" . $owner_id;
        }

        $raw_list = $this->get_rows_by_where(Ppp::TABLE, $where);

        $ppp_list = [];
        foreach ($raw_list as $ppp) {
            if (is_supported_api($ppp, $api_type)) {
                $ppp_list[] = $ppp;
            }
        }

        return $ppp_list;
    }



    /**
     * Считывает шаблоны из базы в локальный массив
     * для дальнейшего исапользования этого массива,
     * вместо обращения к базе
     * @param int $ppp_id
     * @return array -- массив с шаблонами для указанного ППП: []{abon_id, template}
     */
    function get_abons_templates(int $ppp_id): array {
        $templates = $this->get_rows_by_where(table: TSAbonTmpl::TABLE, where: "(".TSAbonTmpl::F_PPP_ID."=".$ppp_id.")", order_by: TSAbonTmpl::TABLE.".".TSAbonTmpl::F_TEMPLATE." ASC");
        return $templates;
    }



    function get_last_pay_on_ppp(int $ppp_id) {
        $sql = "SELECT
                * ,
                DATE_FORMAT(from_unixtime((`".Pay::F_DATE."`)),'%Y-%m-%d %H:%i:%s') AS ".Pay::F_DATE_STR."
                FROM `".Pay::TABLE."`
                WHERE
                (`".Pay::F_PPP_ID."` = ".$ppp_id.")
                ORDER BY `".Pay::TABLE."`.`".Pay::F_DATE."` DESC
                LIMIT 1";
        return $this->query($sql)[0] ?? [];
    }





    function get_billing_payments_by_no(string $pay_bank_no, int $ppp_id): array {
        if(empty($pay_bank_no)) { return []; }
        $sql = "SELECT "
                . "* "
                . "FROM `".Pay::TABLE."` "
                . "WHERE "
                . Pay::F_BANK_NO . "='".$pay_bank_no."' "
                . "AND "
                . Pay::F_PPP_ID . "=".$ppp_id;
        return $this->get_rows_by_sql($sql);
    }



    function get_abon_id_list_by_payer_name(string $payer): array {
        $aid_list = [];
        if(!empty($payer)) {
            $sql = 'SELECT
                        abon_id
                    FROM payments
                    WHERE description LIKE "%'.$payer.'%"
                    GROUP BY abon_id
                    ORDER BY MAX(pay_date) DESC';
            return array_column($this->get_rows_by_sql($sql), 'abon_id');
        }
        return $aid_list;
    }



    /**
     * Ищет похожий платёж по pay_bank_no, timestamp, pay_fakt, ppp_id,
     * $timestamp_strong -- указывает икать по дате_времени или только по дате
     * @param string $pay_bank_no
     * @param int $pay_date
     * @param float $pay_fakt
     * @param int $ppp_id
     * @param bool $timestamp_strong = true
     * @return array
     */
    function get_billing_payments_id_date_pay(string $pay_bank_no, int $pay_date, float $pay_fakt, int $ppp_id, bool $timestamp_strong = true) {
        $sql = "SELECT
                    id, agent_id, abon_id,
                    pay_fakt, pay, pay_date,
                    FROM_UNIXTIME(pay_date,'%Y-%m-%d  %H:%i:%s') AS pay_datetime_str,
                    FROM_UNIXTIME(pay_date,'%Y-%m-%d')           AS pay_date_str,
                    pay_bank_no, pay_type_id,
                    pay_ppp_id, description
                FROM
                    payments
                WHERE
                    (
                            (payments.pay_date = ".$pay_date.")
                        ".(!$timestamp_strong?"OR  (UNIX_TIMESTAMP(FROM_UNIXTIME(payments.pay_date,'%Y-%m-%d')) = ". date_only($pay_date).")":"")."
                    )
                    AND (`pay_bank_no` = '".$pay_bank_no."')
                    AND (`pay_fakt` = ".$pay_fakt.")
                    AND (`pay_ppp_id` = ".$ppp_id.")";

        return $this->get_rows_by_sql($sql);
    }



    function get_abon_id_from_text(string $text): int|null {
        $subject  = $text;
        $pattern1 = '/.*?([\s\.\-№#^]([1-9][0-9]{'.(LEN_DOG_NUM_MIN-1).','.(LEN_DOG_NUM_MAX-1).'}).*?)+/';
        $matches  = array();
        $p = preg_match_all($pattern1, $subject, $matches);
        if($p === false) {
            throw new \Exception("Этого не должно быть: get_abon_id_from_text(string $text)", 1);
        } else {
            //return $matches;
            if((count($matches)>0)) {
                foreach ($matches as $v1) {
                    if(is_array($v1)) {
                        foreach ($v1 as $v2) {
                            $v2 = intval(trim($v2));
                            if ($v2 == 0) { continue; }
                            if($this->validate_id(Abon::TABLE, $v2, Abon::F_ID)) {
                                return $v2;
                            }
                        }
                    } else {
                        $v1 = intval(trim($v1));
                        if ($v1 == 0) { continue; }
                        if($this->validate_id(Abon::TABLE, $v1, Abon::F_ID)) {
                            return $v1;
                        }
                    }
                }
            }
            return null;
        }
    }



    /**
     * Извлекает список идентификаторов абонентов из текста
     * 
     * Функция анализирует переданный текст и извлекает из него возможные идентификаторы 
     * абонентов, используя регулярное выражение для поиска числовых последовательностей 
     * определенной длины, отделенных специальными символами. Затем проверяет каждый 
     * найденный номер на валидность, сравнивая с существующими записями в таблице абонентов.
     * 
     * @param string $text Входной текст, содержащий потенциальные идентификаторы абонентов
     * @return array Массив действительных идентификаторов абонентов, найденных в тексте; 
     *               возвращает пустой массив, если текст пустой или действительных 
     *               идентификаторов не найдено
     */
    function get_abon_id_list_from_text(string $text): array {
        $subject  = trim($text);
        if (empty($subject)) { return []; }
        $pattern1 = '/.*?([\s\.\-№#^]([1-9][0-9]{'.(LEN_DOG_NUM_MIN-1).','.(LEN_DOG_NUM_MAX-1).'}).*?)+/';
        $matches  = array();
        $aid_list = array();
        $p = preg_match_all($pattern1, $subject, $matches);
        if($p === false) {
            throw new \Exception("Этого не должно быть: get_abon_id_list_from_text($text)", 1);
        } else {
            //return $matches;
            if((count($matches)>0)) {
                foreach ($matches as $v1) {
                    if(is_array($v1)) {
                        foreach ($v1 as $v2) {
                            $v2 = intval(trim($v2));
                            if ($v2 == 0) { continue; }
                            if($this->validate_id(Abon::TABLE, $v2, Abon::F_ID)) {
                                $aid_list[] = intval($v2);
                            }
                        }
                    } else {
                        $v1 = intval(trim($v1));
                        if ($v1 == 0) { continue; }
                        if($this->validate_id(Abon::TABLE, $v1, Abon::F_ID)) {
                            $aid_list[] = intval($v1);
                        }
                    }
                }
            }
            return array_unique($aid_list);
        }
    }



    function get_abon_id_one_by_payer_name(string $payer): int {
        $sql = 'SELECT
                abon_id
                FROM payments
                WHERE description LIKE "%'.$payer.'%"
                ORDER BY pay_date DESC
                LIMIT 1';
        $abon_id = $this->query(sql: $sql, fetchCell: 0);
        return ($abon_id !== false ? $abon_id : 0);
    }



    protected static $CASHE_PAY_TYPES = array();



    function get_pay_type_x_(int $id): array {
        if (empty(self::$CASHE_PAY_TYPES)) {
            $sql = "SELECT * FROM `payments_types`";
            self::$CASHE_PAY_TYPES = $this->get_rows_by_sql($sql, row_id_by: 'id');
        }
        // !!! как-то нужно обработать
        // if(!array_key_exists($id, self::$CASHE_PAY_TYPES)) {
        // }
        return self::$CASHE_PAY_TYPES[$id];
    }



    function get_pay_types() {
        if (empty(self::$CASHE_PAY_TYPES)) {
            $sql = "SELECT * FROM `payments_types`";
            self::$CASHE_PAY_TYPES = $this->get_rows_by_sql($sql, row_id_by: 'id');
        }
        return self::$CASHE_PAY_TYPES;
    }



    function get_unknown_payments(?int $ppp_id = null): array {
        $sql = "SELECT "
                ."* "
                ."FROM ".Pay::TABLE." "
                ."WHERE "
                ."(".Pay::F_ABON_ID."=0)"
                . ($ppp_id ? " AND (".Pay::F_PPP_ID."={$ppp_id})" : "");
        return $this->get_rows_by_sql($sql);
    }



    function get_pa_off_last_by_abon_id(int $aid): array {
        $sql = "SELECT
                    id,
                    abon_id,
                    prices_id,
                    date_start,
                    date_end,
                    net_ip,
                    net_router_id
                FROM
                    prices_apply
                WHERE
                (
                    (abon_id = $aid)
                    AND
                    !(
                        (
                            (date_start < UNIX_TIMESTAMP()) AND
                            (isnull(date_end))
                        )
                        OR
                        (
                            date_end > UNIX_TIMESTAMP()
                        )
                    )
                    AND
                    (!isnull(date_end))
                )";
        // формирование списка отключённых прайсов
        $pa_list = $this->get_rows_by_sql($sql);
        foreach ($pa_list as &$pa) {
            $pa['date_end'] = date_only(intval($pa['date_end']));
        }

        // сортировать по дате
        for ($x = 0; $x < count($pa_list); $x++) {
            for ($y = $x+1; $y < count($pa_list); $y++) {
                if($pa_list[$x]['date_end'] < $pa_list[$y]['date_end']) {
                    $pa_swop     = $pa_list[$x];
                    $pa_list[$x] = $pa_list[$y];
                    $pa_list[$y] = $pa_swop;
                }
            }
        }
        return $pa_list;
    }



    /**
     * Автоматическое включение price_apply для абонента
     * @param int $aid
     */
    function price_apply_auto_ON(int $aid) {

        MsgQueue::msg(MsgType::INFO, "price_apply_auto_ON($aid):");

        if(!$this->validate_id_abon($aid)) {
            MsgQueue::msg(MsgType::INFO, "[$aid] - " . '<span class="text-danger">' . __('Not a subscriber | Не абонент | Не абонент') . '</span>' . '. ' 
                    . __('No action | Действий нет | Дій немає'));
            MsgQueue::msg(MsgType::INFO, __('Verification required | Требуется проверка | Потрібна перевірка'));
            return;
        }
            
        if($this->price_apply_has_active($aid)) {
            // есть активные прайсы
            MsgQueue::msg(MsgType::INFO, __('There are active prices. No action | Есть активные прайсы. Действий нет | Є активні прайси. Дій немає'));
            return;
        }
            
        MsgQueue::msg(MsgType::INFO, __('No active prices | Нет активных прайсов | Немає активних прайсів'));
        
        if (!$this->is_payer($aid)) {
            MsgQueue::msg(MsgType::INFO, "[$aid] - " . '<span class="text-danger">' . __('NOT the payer | НЕ плательщик | НЕ платник') . '</span>' . '. ' 
                    . __('No action | Действий нет | Дій немає'));
            MsgQueue::msg(MsgType::INFO, __('Verification required | Требуется проверка | Потрібна перевірка'));
            return;
        }
                
        MsgQueue::msg(MsgType::INFO, __('An attempt to include the latest prices | Попытка включения последних прайсов | Спроба включення останніх прайсів') . ':');

        $pa_list = $this->get_pa_off_last_by_abon_id($aid);

        if(count($pa_list) == 0) {
            MsgQueue::msg(MsgType::INFO, __('There are no disabled price fragments | Отключённых прайсовых фрагментов нет | Відключених прайсових фрагментів немає') . '. ' 
                    . __('No action | Действий нет | Дій немає'));
            return;
        }
        
        $rest = $this->get_abon_rest($aid);
        $unpaused_days = App::get_config('pa_unpaused_days'); // количество дней интервала автоактивации
        $base_date_end = $pa_list[0][PA::F_DATE_END]; // дата отключения самого последнего прайса
        $between_days = get_between_days(date_only($pa_list[0][PA::F_DATE_END]), date_only(time()));

        /**
         * Проверка: не слишком ли давно отключен прайс.
         * Если слишком давно, то автоактивация не производится
         */
        if($between_days > App::get_config('pa_no_reactivate_days')) {
            MsgQueue::msg(MsgType::INFO, __('The price fragment has been disabled for a very long time. Activation is not performed | Прайсовый фрагмент отключен очень давно. Активация не производится | Прайсовий фрагмент вимкнено дуже давно. Активація не провадиться'));
            MsgQueue::msg(MsgType::INFO, __('Verification required | Требуется проверка | Потрібна перевірка'));
            return;
        }

        MsgQueue::msg(MsgType::INFO, "Дата отключения: ".date("Y-m-d", $base_date_end) . "; дней с отключения: ".$between_days."; интервал автоактивации: ".$unpaused_days." дней.");

        foreach ($pa_list as $pa_item) {

            if ($base_date_end != $pa_item[PA::F_DATE_END]) {
                MsgQueue::msg(MsgType::INFO, __('We will not activate price fragments further, since the date is different | Дальше прайсовые фрагменты не активируем, поскольку дата другая | Далі прайсові фрагменти не активуємо, оскільки інша дата'));
                break;
            }

            MsgQueue::msg(MsgType::INFO, __('Activate the price fragment | Активируем прайсовый фрагмент | Активуємо прайсовий фрагмент'));

            if ($rest[AbonRest::F_REST] < 0) {
                MsgQueue::msg(MsgType::INFO, __('The balance is negative. We do not include the price fragment | Баланс отрицательный. Прайсовый фрагмент не включаем | Баланс негативний. Прайсовий фрагмент не включаємо'));
                continue;
            }

            MsgQueue::msg(MsgType::INFO, __('The balance is positive. Include price fragment | Баланс положительный. Включаем прайсовый фрагмент | Баланс позитивний. Включаємо прайсовий фрагмент'));

            $log = '';

            $result = PaController::enable(
                pa: $pa_item,
                ena: true,
                force: false,
                log: $log
            );

            if ($result === false) {
                MsgQueue::msg(MsgType::ERROR, __('Failed to include price fragment | Не удалось включить прайсовый фрагмент | Не вдалося увімкнути прайсовий фрагмент'));
                MsgQueue::msg(MsgType::INFO, $log);
                continue;
            }

            MsgQueue::msg(MsgType::INFO, __('Price fragment successfully included | Прайсовый фрагмент успешно включён | Прайсовий фрагмент успішно включений') . ". PA_ID: {$result}");
            MsgQueue::msg(MsgType::INFO, $log);
        }
    }



    function price_apply_has_active($aid) 
    {
        $sql = 
            "SELECT
                id
            FROM
                prices_apply
            WHERE
                (abon_id = $aid)
            AND
            (
                (
                    (date_start < UNIX_TIMESTAMP()) AND
                    (isnull(date_end))
                )
                OR
                (
                    date_end > UNIX_TIMESTAMP()
                )
            )";

        $count = $this->get_count_by_sql($sql);
        if ($count !== false) {
            return $count > 0;
        } else {
            throw new \Exception("Ошибка запроса количества открытых прайсов для [".$aid."]: " . $this->errorInfo() . "", 1);
        }
    }

    

    /**
     * Возвращает последнее уведомление для указанного абонента
     * @param int $abon_id -- ID абонента
     * @return array -- запись уведомления (СМС) или пустой массив если нет уведомлений
     */
    function get_notify_last(int $abon_id, ?int $notify_type = null): array {
        $sql= "SELECT * 
                FROM ".Notify::TABLE." 
                WHERE 
                    `".Notify::F_ABON_ID."` = $abon_id 
                    ".(!is_null($notify_type) ? "AND `".Notify::F_TYPE_ID."` = 1" : "")."
                ORDER BY ".Notify::F_DATE." DESC 
                LIMIT 1";
        $rows = $this->get_rows_by_sql($sql);
        return $rows[array_key_first($rows)] ?? [];
    }    



    /**
     * Возвращает последний платёж для указанного абонента
     * @param int $abon_id -- ID абонента
     * @return array -- запись платежа или пустой массив если нет платежей
     */
    function get_payment_last(int $abon_id): array {
        $sql= "SELECT * FROM ".Pay::TABLE." WHERE ".Pay::F_ABON_ID." = $abon_id AND `".Pay::F_PAY_FAKT."` > 0 ORDER BY ".Pay::F_DATE." DESC LIMIT 1";
        $rows = $this->get_rows_by_sql($sql);
        return $rows[array_key_first($rows)] ?? [];
    }    



    /**
     * Для указанного абонента возвращает дату окончания последнего ПФ поставленного на паузу 
     * @param int $abon_id
     * @return int
     */
    function get_date_pa_pause_last(int $abon_id): int {
        $sql = "SELECT MAX(" . PA::F_DATE_END . ") AS last_date_end FROM " . PA::TABLE . " WHERE " . PA::F_ABON_ID . " = $abon_id;";
        $rows = $this->get_rows_by_sql($sql);
        return $rows[array_key_first($rows)]['last_date_end'] ?? 0;
    }



    /**
     * Возвращает ассоциативный массив, содержащий записи 
     *      [Абонента]
     *      [Пользователя]
     *      [Агентов]
     *      [Контрагентов]
     *      [Список счетов]
     * для рассылки по электронной почте.
     * @param int $abon_id
     * @param int $today
     * @throws \Exception
     * @return array<array|null>
     */
    function get_rec_for_email_send(int $abon_id, int $today = NA): array {
        if ($today == NA) { $today = TODAY(); }

        $rec = [];
        $rec[Abon::TABLE] = $this->get_abon($abon_id);
        $rec[User::TABLE] = $this->get_user($rec[Abon::TABLE][Abon::F_USER_ID]);
        $rec[AbonRest::TABLE] = $this->get_abon_rest($abon_id, $today);

        /**
         * Препдирятия агента
         */
        $rec['agents'] = $this->get_agents_by_abon_id($abon_id);
        if(empty($rec['agents'])) {
            throw new \Exception("Для абонента [$abon_id] нет предприятий провайдеров. \nЭто не допустимо, поскольку предприятия прикрепляютс к ТП", 1);
        }

        /**
         * Предприятия клиента
         */
        $rec['contragents'] = $this->get_firms_by_uid_cli($rec[User::TABLE][User::F_ID]);
        if(empty($rec['contragents'])) {
            $payer = App::get_config('inv_payer_unknown');
            $rec['contragents'][0][Firm::F_ID] = 0;
            $rec['contragents'][0][Firm::F_NAME_LONG]  = $payer;
            $rec['contragents'][0][Firm::F_NAME_SHORT] = $payer;
            $rec['contragents'][0][Firm::F_NAME_TITLE] = $payer;
        }

        $rec[Invoice::TABLE] = $this->get_invoice_list_by_sf_date(
                $abon_id, 
                date("%.m.Y", $today)
            );

        return $rec;
    }


    
    /**
     * Возвращает список записей, содержащих записи 
     *      [Абонента]
     *      [Пользователя]
     *      [Агентов]
     *      [Контрагентов]
     *      [Список счетов]
     * для рассылки по электронной почте.
     * Условие выборки: do_send_mail=1 и is_payer=1.
     * @param int $today -- дата внитри месяца для которого делать выборку
     * @throws \Exception -- бросается если нет предприятий провайдера. Это не допустимо, поскольку предприятия прикрепляютс к ТП.
     * @return array
     */
    function get_full_list_for_email_send(int $today = NA): array {
        if ($today == NA) { $today = TODAY(); }

        $user_id = App::get_user_id();

        $sql = "SELECT "
                ."`".Abon::TABLE."`.`".Abon::F_ID."` "
                ."FROM "
                        ."`".Abon::TABLE."` "
                        ."LEFT JOIN `".User::TABLE."` ON `".Abon::TABLE."`.`".Abon::F_USER_ID."` = `".User::TABLE."`.`".User::F_ID."` "
                ."WHERE "
                        ."(`".User::TABLE."`.`".User::F_EMAIL_DO_SEND."` = 1) AND "
                        ."(`".Abon::TABLE."`.`".Abon::F_IS_PAYER."` = 1) AND "
                        ."(`".Abon::TABLE."`.`".Abon::F_ID."` IN "
                            ."( "
                                ."SELECT "
                                    ."`".PA::F_ABON_ID."` "
                                ."FROM "
                                    ."`".PA::TABLE."` "
                                ."WHERE "
                                    /**
                                     * Если это не вызов от пользователя Биллинг, то выбирать список только для этого пользователя
                                     */
                                    .($user_id != User::UID_BILLING
                                        ?   "(`".PA::F_TP_ID."` IN (SELECT `".TSUserTp::F_TP_ID."` FROM `".TSUserTp::TABLE."` WHERE `".TSUserTp::F_USER_ID."`=".$user_id.")) AND "
                                        :   "") 
                                    /** ---- */    
                                    ."( "
                                        ."( "
                                            ."(`".PA::TABLE."`.`".PA::F_DATE_START."` < ".$today.") AND " // UNIX_TIMESTAMP()
                                            ."(isnull(`".PA::TABLE."`.`".PA::F_DATE_END."`)) "
                                        .") "
                                        ."OR "
                                        ."( "
                                            ."`".PA::TABLE."`.`".PA::F_DATE_END."` > ".$today." " // UNIX_TIMESTAMP()
                                        .") "
                                    .") "
                                ."GROUP BY `".PA::TABLE."`.`".PA::F_TP_ID."` "
                            .") "
                        .")";
        // debug($sql, 'sql', die:1);

        $list = $this->query($sql, fetchVector: 0);

        $full_list = [];
        foreach ($list as $abon_id) {
            $full_list[] = $this->get_rec_for_email_send($abon_id, $today);
        }
        return $full_list;
    }



    function pay_update_fields(array &$pay): void {
        $pay[Pay::F_ABON_ADDRESS]   = $this->get_abon_address($pay[Pay::F_ABON_ID]);
        $pay[Pay::F_AGENT_TITLE]    = $this->get_user_name_short($pay[Pay::F_AGENT_ID]);
        $pay[Pay::F_PPP_TITLE]      = $this->get_ppp_title($pay[Pay::F_PPP_ID]);
        $pay[Pay::F_TYPE_TITLE]     = Pay::TYPES_TITLE[$pay[Pay::F_TYPE_ID]][Lang::code()];
    }



    /**
     * Возвращает количество прайсовых фрагментов, привязанных к прайсу
     *
     * @param int $price_id ID прайса
     * @return int Количество привязанных PA
     */
    public function get_pa_count_by_price(int $price_id): int
    {
        return $this->get_count(
            table: PA::TABLE,
            where: "`" . PA::F_PRICE_ID . "`={$price_id}",
            field_count: PA::F_ID
        );
    }



    /**
     * Проверяет, можно ли удалить прайс (нет привязанных PA)
     *
     * @param int $price_id ID прайса
     * @return bool true если можно удалить
     */
    public function can_delete_price(int $price_id): bool
    {
        return $this->get_pa_count_by_price($price_id) === 0;
    }



    /**
     * Удаляет прайс (только если нет привязанных PA)
     *
     * @param int $price_id ID прайса
     * @return bool true в случае успеха
     */
    public function delete_price(int $price_id): bool
    {
        if (!can_del(Module::MOD_PRICE)) {
            \app\controllers\AppBaseController::log_no_rights();
            self::msgError(__('No permission to delete | Нет прав на удаление | Немає прав на видалення'));
            return false;
        }

        if (!$this->validate_id(Price::TABLE, $price_id, Price::F_ID)) {
            self::msgError(__('Price not found | Прайс не найден | Прайс не знайдено'));
            return false;
        }

        if (!$this->can_delete_price($price_id)) {
            self::msgError(__('The price is used | Прайс используется | Прайс використовується'));
            return false;
        }

        $price = $this->get_price($price_id);

        // Логирование удаления
        if (method_exists($this, 'log')) {
            $this->log(
                msg: 'DELETE PRICE: ' . print_r($price, true),
                log_filename: App::get_config('log_prices'),
                log_ip: true
            );
        }

        return $this->delete_rows_by_field(Price::TABLE, Price::F_ID, $price_id);
    }


}
