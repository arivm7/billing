<?php
/*
 *  Project : my.ri.net.ua
 *  File    : ConciliationController.php
 *  Path    : app/controllers/ConciliationController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace app\controllers;


use app\models\AbonModel;
use billing\core\App;
use billing\core\base\View;
use billing\core\MsgQueue;
use billing\core\MsgType;
use config\Conciliation;
use config\tables\Abon;
use config\tables\Module;
use config\tables\Pay;
use config\tables\User;

/**
 * Description of ConciliationController.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class ConciliationController extends AbonController {


    
    function indexAction() {

        if (!App::isAuth()) { self::log_unauthorize(); redirect(); }

        $model = new AbonModel();

        if (isset($this->route[F_ALIAS])) {
            if ($model->validate_id(Abon::TABLE, intval($this->route[F_ALIAS]), Abon::F_ID)) {
                /**
                 * Это верный abon_id
                 */
                $user_id = $model->get_user_id_by_abon_id(intval($this->route[F_ALIAS]));
            } elseif ($model->validate_id(User::TABLE, intval($this->route[F_ALIAS]), User::F_ID)) {
                /**
                 * Это верный user_id
                 */
                $user_id = intval($this->route[F_ALIAS]);
            }
        } else {
            $user_id = App::get_user_id();
        }

        /**
         * Мой ли это user_id ?
         */
        if ($user_id == App::get_user_id()) {
            /**
             * Это мой user_id
             */
            if (!can_view(Module::MOD_MY_CONCILIATION)) {
                MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights | Нет прав | Немає прав'));
                self::log_no_rights();
                redirect();
            }
        } else {
            /**
             * Это чужой user_id
             */
            if (!can_view(Module::MOD_CONCILIATION)) {
                MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights | Нет прав | Немає прав'));
                self::log_no_rights();
                redirect();
            }
        }

        $user = $model->get_user($user_id);
        $user[Abon::TABLE] = $model->get_rows_by_field(table: Abon::TABLE, field_name: Abon::F_USER_ID, field_value: $user[User::F_ID]);

        $this->setVariables([
            'user' => $user,
        ]);

        View::setMeta(title: __('Request for Payment Reconciliation Report | Запрос на Акт сверки платежей | Запит на Акт звірки платежів'));

    }



    function intervalAction(){

        if (!App::isAuth()) { self::log_unauthorize(); redirect(); }

        $model = new AbonModel();

        if (isset($this->route[F_ALIAS])) {
            if ($model->validate_id(Abon::TABLE, intval($this->route[F_ALIAS]), Abon::F_ID)) {
                /**
                 * Верный abon_id
                 */
                $abon_id = intval($this->route[F_ALIAS]);
            } else {
                /**
                 * Ошибочный abon_id
                 */
                MsgQueue::msg(MsgType::ERROR_AUTO, __('ID is not correct | ID не верный | ID не вірний'));
                redirect();
            }
        } else {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('ID not specified | ID не указан | ID не вказано'));
            redirect();
        }

        /**
         * Мой ли это user_id ?
         */
        $user_id = $model->get_user_id_by_abon_id($abon_id);
        if ($user_id == App::get_user_id()) {
            /**
             * Это мой user_id
             */
            if (!can_view(Module::MOD_MY_CONCILIATION)) {
                MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights | Нет прав | Немає прав'));
                self::log_no_rights();
                redirect();
            }
        } else {
            /**
             * Это чужой user_id
             */
            if (!can_view(Module::MOD_CONCILIATION)) {
                MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights | Нет прав | Немає прав'));
                self::log_no_rights();
                redirect();
            }
        }

        $user = $model->get_user($user_id);
        $abon = $model->get_abon($abon_id);

        $this->setVariables([
            'user' => $user,
            'abon' => $abon,
        ]);

        View::setMeta(title: __('Selecting the payment reconciliation report interval | Выбор интервала Акта сверки платежей | Вибір інтервалу Акту звіряння платежів'));

    }



    function printAction() {

        $model = new AbonModel();
        
        
        
        // ============================================================
        // 1. Определяем способ доступа: по ID (нужна авторизация)
        //    или по хэшу (без авторизации)
        // ============================================================
        $alias = $this->route[F_ALIAS] ?? '';
        $is_hash_access = false;
        
        
        if (is_numeric($alias) && $model->validate_id_abon((int)$alias)) {
            // Доступ по ID — требуется авторизация
            $abon = $model->get_abon((int)$alias);
        } else {
            // Доступ по хэшу — без авторизации
            if (!$model->validate_hash_abon($alias)) {
                MsgQueue::msg(MsgType::ERROR, __('Subscriber details not specified | Не указаны данные абонента | Не вказано дані абонента'));
                redirect();
            }
            $abon = $model->get_abon_by_hash($alias);
            if ($abon === null) {
                MsgQueue::msg(MsgType::ERROR, __('Subscriber details not specified | Не указаны данные абонента | Не вказано дані абонента'));
                redirect();
            }            
            
            $is_hash_access = true;
        }

        $user = $model->get_user($abon[Abon::F_USER_ID]);

        
        
        // ============================================================
        // 2. Проверка прав: если доступ по ID — требуем авторизацию
        //    Если по хэшу — пропускаем без авторизации
        // ============================================================
        if (!$is_hash_access) {
            if (!App::$auth->isAuth) {
                MsgQueue::msg(MsgType::ERROR, __('This action requires authorization | Для данного действия требуется авторизация | Для цієї дії потрібна авторизація'));
                self::log_unauthorize();
                redirect(Auth::URI_LOGIN);
            }

            if (!can_view(Module::MOD_ABON)) {
                if ($_SESSION[User::SESSION_USER_REC][User::F_ID] != $user[User::F_ID]) {
                    MsgQueue::msg(MsgType::ERROR, __('You are requesting someone else\'s document | Вы запрашиваете чужой документ | Ви запитуєте чужий документ'));
                    redirect('/');
                }
            }
        }        

        
        
        // ============================================================
        // 3. Даты
        // ============================================================
        $A = $abon;
        $U = $user;

        $date1 = isset($_GET[Conciliation::F_DATE1_STR]) ? strtotime($_GET[Conciliation::F_DATE1_STR]) : 0;
        $today = isset($_GET[Conciliation::F_DATE2_STR]) ? strtotime($_GET[Conciliation::F_DATE2_STR]) : last_day_month();

        
        
        // ... дальше — вся существующая логика без изменений ...

        

        $events = array();
        $pa_list = $model->get_pa_by_abon($A[Abon::F_ID]);
        foreach ($pa_list as $pa) {
            $struct = AbonModel::get_pa_cost_per_montch($pa, $today);
            foreach ($struct as $rec) {
                $events[] = $rec;
            }
            unset($rec);
        }

        $pays = $model->get_payments($A[Abon::F_ID]);

        foreach ($pays as $p) {
            if(get_date($p[Pay::F_DATE]) <= $today) {
                $rec['date']     = get_date($p[Pay::F_DATE]);
                $rec['pay_fakt'] = $p[Pay::F_PAY_FAKT];
                if($p[Pay::F_TYPE_ID] == Pay::TYPE_MONEY) {
                    $rec['pay']      = $p[Pay::F_PAY_ACNT];
                    $rec['cost']     = 0;
                } else {
                    $rec['pay']      = 0;
                    $rec['cost']     = -$p[Pay::F_PAY_ACNT];
                }
                $events[]        = $rec;
            } else {
                break;
            }
        }


        //
        // сортировка событий по дате
        //
        usort($events, fn($a, $b) => $a['date'] <=> $b['date']);        

        //
        // добавление строкового поля даты
        // для отладки
        //
        foreach ($events as &$e) {
            $e['date_str'] = date("Y-m-d", $e['date']);
        }
        unset($e);


        //
        // Упаковка таблицы по месяцам
        //
        if (!$events) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('No events | Событий нет | Події немає'));
            redirect();
        }

        $months = [];
        $current_month = month($events[0]['date']);
        //echo "Первый месяц: ".$current_month."<br>";
        $record = [
            'date'     => mktime(0, 0, 0, month($events[0]['date']), 1, year($events[0]['date'])),
            'date_str' => '',
            'cost'     => 0,
            'pay'      => 0,
        ];
        $record['date_str'] = date("Y-m-d", $record['date']);

        foreach ($events as $event) {
            if ($current_month == month($event['date'])) {
                $record['cost'] += $event['cost'] ?? 0;
                $record['pay']  += $event['pay']  ?? 0;
            } else {
                $months[] = $record;
                unset($record);
                $current_month = month($event['date']);
                $record = [
                    'date'     => mktime(0, 0, 0, month($event['date']), 1, year($event['date'])),
                    'date_str' => '',
                    'cost'     => $event['cost'] ?? 0,
                    'pay'      => $event['pay']  ?? 0,
                ];
                $record['date_str'] = date("Y-m-d", $record['date']);
            }
        }
        $months[] = $record;
        unset($record);        



        //
        //  Предприятия клиента
        //
        $contragents = $model->get_firms_by_uid_cli($U[User::F_ID]);
        if (empty($contragents)) {
            $contragents[0]['name_long']  = $U[User::F_NAME_FULL];
            $contragents[0]['name_short'] = $U[User::F_NAME_SHORT];
        }        

        //
        // Препдирятия агента
        //
        $agents = $model->get_agents_by_abon_id($abon[Abon::F_ID]);
        if (count($agents) == 0) {
            $agents = $model->get_agents_by_abon_id_all($abon[Abon::F_ID]);
        }

        if ($date1 == 0) {
            $date1 = $months[0]['date'];
        }        
        
        

        $this->setVariables([
            'date1'       => $date1,
            'today'       => $today,
            'events'      => $events,
            'months'      => $months,
            'user'        => $user,
            'abon'        => $abon,
            'contragents' => $contragents,
            'agents'      => $agents,
        ]);

        View::setMeta(
            title: __('Reconciliation report of payments and services under the contract %s | Акт сверки платежей и услуг по договору %s | Акт звіряння платежів та послуг за договором %s', $A[Abon::F_ID])
                    . ' ' . __('for the period | за период | за період') . ' '
                    . date("d.m.Y", $date1) . ' - ' . date("d.m.Y", $today)
        );

        $this->layout  = 'print';
    }

}