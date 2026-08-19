<?php
/*
 *  Project : my.ri.net.ua
 *  File    : TpModel.php
 *  Path    : app/models/TpModel.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 20 Sep 2025 20:22:31
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace app\models;

use billing\core\App;
use config\tables\DevAclList;
use config\tables\DevAclTable;
use config\tables\Employees;
use config\tables\Firm;
use config\tables\TP;
use config\tables\TSUserTp;
use config\tables\User;
use config\tables\Abon;

/**
 * Description of TpModel.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class TpModel extends AppBaseModel {


    
    public function getMyTpByIdForWizard(int $tpId, ?int $userId = null): ?array
    {
        $userId = $userId ?? App::get_user_id();
        if (
            !$this->validate_id(User::TABLE, $userId, User::F_ID)
            || !$this->validate_id_tp($tpId)
        ) {
            return null;
        }

        $sql = "SELECT tp.*
                FROM `" . TSUserTp::TABLE . "` tut
                INNER JOIN `" . TP::TABLE . "` tp
                    ON tp.`" . TP::F_ID . "` = tut.`" . TSUserTp::F_TP_ID . "`
                WHERE tut.`" . TSUserTp::F_USER_ID . "` = ?
                  AND tp.`" . TP::F_ID . "` = ?
                LIMIT 1";

        return $this->findBySql($sql, [$userId, $tpId])[0] ?? null;
    }

    
    
    public function addAclListRecord(
        int $aclTableId,
        string $address,
        int $tpId = null,
        string $comment = '',
        bool $isEnabled = true
    ): int|false 
    {
        if (!$this->validate_id(DevAclTable::TABLE, $aclTableId, DevAclTable::F_ID)) {
            self::msgError('Invalid ACL table ID');
            return false;
        }

        if (!is_null($tpId) && !$this->validate_id(TP::TABLE, $tpId, TP::F_ID)) {
            self::msgError('Invalid TP ID');
            return false;
        }

        $address = trim($address);
        if (!(validate_ip($address) || is_ip_net($address))) {
            self::msgError('Invalid ACL address');
            return false;
        }

        $row = [
            DevAclList::F_ACL_TABLE_ID => $aclTableId,
            DevAclList::F_TP_ID => $tpId,
            DevAclList::F_ADDRESS => $address,
            DevAclList::F_COMMENT => trim($comment),
            DevAclList::F_ENABLED => $isEnabled ? 1 : 0,
            DevAclList::F_CREATION_UID => App::get_user_id(),
            DevAclList::F_CREATION_DATE => time(),
            DevAclList::F_MODIFIED_UID => App::get_user_id(),
            DevAclList::F_MODIFIED_DATE => time(),
        ];

        return $this->insert_row(DevAclList::TABLE, $row);
    }

    public function getProviderFirmsByUserId(int $userId): array
    {
        $sql = "SELECT
                    f.`" . Firm::F_ID . "`,
                    f.`" . Firm::F_NAME_LONG . "`,
                    f.`" . Firm::F_HAS_ACTIVE . "`,
                    f.`" . Firm::F_HAS_AGENT . "`
                FROM `" . Employees::TABLE . "` e
                INNER JOIN `" . Firm::TABLE . "` f
                    ON f.`" . Firm::F_ID . "` = e.`" . Employees::F_FIRM_ID . "`
                WHERE e.`" . Employees::F_USER_ID . "` = ?
                ORDER BY f.`" . Firm::F_NAME_LONG . "` ASC";

        return $this->findBySql($sql, [$userId]);
    }



    /**
     * Возвращает запись технической площадки по её названию.
     *
     * @param string $title Название технической площадки.
     * @return array|null Массив с данными технической площадки, или null если не найдена.
     */
    public function getTpByTitle(string $title): array|null
    {
        $sql = "SELECT *
                FROM `" . TP::TABLE . "`
                WHERE `" . TP::F_TITLE . "` = ?
                LIMIT 1";

        return $this->findBySql($sql, [$title])[0] ?? null;
    }



    /**
     * Возвращает активную фирму-агента (предприятие-провайдер) по её идентификатору.
     *
     * Выбирается только активная (has_active = 1) фирма с признаком агента (has_agent = 1).
     *
     * @param int $firmId Идентификатор фирмы-агента.
     * @return array|null Массив с данными фирмы-агента, или null если не найдена или не активна.
     */
    public function getActiveAgentFirmById(int $firmId): array|null
    {
        $sql = "SELECT *
                FROM `" . Firm::TABLE . "`
                WHERE `" . Firm::F_ID . "` = ?
                  AND `" . Firm::F_HAS_ACTIVE . "` = 1
                  AND `" . Firm::F_HAS_AGENT . "` = 1
                LIMIT 1";

        return $this->findBySql($sql, [$firmId])[0] ?? null;
    }

    
    
    /**
     * Возвращает запись имени и описания таблицы ACL по её id.
     *
     * @param int $id Идентификатор записи ACL.
     * @return array|null Массив с данными записи, или null если запись не найдена.
     */
    public function getAclTableById(int $id): array|null
    {
        $sql = "SELECT *
                FROM `" . DevAclTable::TABLE . "`
                WHERE `" . DevAclTable::F_ID . "` = ?
                LIMIT 1";

        return $this->findBySql($sql, [$id])[0] ?? null;
    }


    
    /**
     * Возвращает список активных адресов ACL-записей для синхронизации по таблице ACL и технической площадке.
     *
     * Выбираются только включённые записи (enabled = 1), которые либо не привязаны
     * к технической площадке (TP_ID IS NULL или 0), либо привязаны к указанной.
     * Результат сортируется по технической площадке, затем по адресу.
     *
     * @param int $aclTableId Идентификатор таблицы ACL.
     * @param int $tpId       Идентификатор технической площадки.
     * @return array Массив активных ACL-записей для синхронизации.
     */
    public function getAclListForSync(int $aclTableId, int $tpId = 0): array
    {
        $sql = "SELECT *
                FROM `" . DevAclList::TABLE . "`
                WHERE `" . DevAclList::F_ACL_TABLE_ID . "` = ?
                  AND `" . DevAclList::F_ENABLED . "` = 1
                  AND (" . DevAclList::F_TP_ID . " IS NULL OR " . DevAclList::F_TP_ID . " = 0 OR " . DevAclList::F_TP_ID . " = ?)
                ORDER BY `" . DevAclList::F_TP_ID . "` ASC, `" . DevAclList::F_ADDRESS . "` ASC";
        return $this->findBySql($sql, [$aclTableId, $tpId]);
    }



    /**
     * Предлагает диапазон ID для выдачи новым абонентам для техплощадки.
     * Проверяет имеющиеся техплощадки и выбирает несколько диапазонов, не используемых на техплощадках.
     * @return array[0] - начало и array[1] - конец выбранного диапазона
     * @throws Exception
     */
    function get_tp_ranges_for_abon_id(): array {
        $range_min = App::get_config('tp_abon_id_range_min');         //  10_000 начальный id
        $range_max = App::get_config('tp_abon_id_range_max');         // 100_000 конечный  id
        $range_len = App::get_config('tp_abon_id_range_len');         //     500 количество id в диапазоне
        $count_propose = App::get_config('tp_abon_id_count_proposes'); //      20 Формируем список из такого количества свободных диапазонов
        
        $sql = "SELECT `".TP::F_ABON_ID_RANGE_START."` AS `r1`, `".TP::F_ABON_ID_RANGE_END."` AS `r2` FROM `".TP::TABLE."` "
                . "WHERE `".TP::F_ABON_ID_RANGE_START."` >= $range_min ORDER BY `".TP::TABLE."`.`".TP::F_ABON_ID_RANGE_START."` ASC";
        $tp_range = $this->get_rows_by_sql($sql);
        if (!$tp_range) {
            throw new Exception("Список пуст.");
        }

        $proposed = [];
        for ($range_start = $range_min; $range_start < $range_max; $range_start+=$range_len) {
            $r1 = $range_start+1;
            $r2 = $range_start+$range_len-1;
            $has_intersect = false;
            foreach ($tp_range as $range) {
                if (intersect_ranges($r1, $r2, $range['r1'], $range['r2'])) {
                    $has_intersect = true;
                    break;
                }
            }
            if (!$has_intersect) {
                // echo "Свободный диапазон: ".($r1)." - ".($r2)."<br>";
                $proposed[] = [$r1, $r2];
                if (count($proposed) >= $count_propose) {
                    break;
                }
            }
        }
        // $num = random_int(0, count($proposed)-1); * Из выбранного списка случайно выбирает один и возвращает это диапазон.
        // echo "<br>Выбранный диапазон: ".$proposed[$num][0]." - ".$proposed[$num][1]."<br>";
        return $proposed; // [$num]

    }
    

    function get_free_id_v0(array $tp): int {

        self::msgInfo("TP: [".$tp[TP::F_ID]."] ".$tp[TP::F_TITLE]);
        self::msgInfo("ABON_ID from: " . $tp[TP::F_ABON_ID_RANGE_START]);
        self::msgInfo("ABON_ID __to: " . $tp[TP::F_ABON_ID_RANGE_END]);

        $new_id = 0;
        if( $tp[TP::F_ABON_ID_RANGE_START] > 0 AND
            $tp[TP::F_ABON_ID_RANGE_END] > 0 AND
            $tp[TP::F_ABON_ID_RANGE_START] < $tp[TP::F_ABON_ID_RANGE_END] )
        {
            $count_probes = App::get_config('tp_abon_id_count_proposes');
            for ($i =1; $i < $count_probes; $i++) {
                $new_id = rand($tp[TP::F_ABON_ID_RANGE_START], $tp[TP::F_ABON_ID_RANGE_END]);
                self::msgInfo('new ID: '.$new_id);
                if($this->validate_id_user($new_id) || $this->validate_id_abon($new_id)) {
                    self::msgInfo('id занят');
                    $new_id = 0;
                } else {
                    self::msgInfo('id свободен');
                    break;
                }
            }
        }

        if($new_id == 0) {
            self::msgInfo("В указанном диапазоне найти свободный id не удалось" . (!empty($count_probes) ? " за '.$count_probes.' проб." : "."));
            self::msgInfo("Берём следующий свободный из базы.");
            $new_id = $this->get_next_autoincrement(User::TABLE);
        }
        self::msgInfo('Свободный ID: '.$new_id);
        return $new_id;
    }    
    

    
    /**
     * Находит случайный свободный ID для нового абонента в заданном диапазоне
     *
     * @param array $tp Массив данных технической площадки
     * @return int Случайный свободный ID
     * @throws \Exception
     */
    public function get_free_id(array $tp): int
    {
        $start = (int)($tp[TP::F_ABON_ID_RANGE_START] ?? 0);
        $end   = (int)($tp[TP::F_ABON_ID_RANGE_END] ?? 0);

        if ($start <= 0 || $end <= 0 || $start >= $end) {
            self::msgInfo('Диапазон ID не задан, используется автоинкремент');
            return (int)$this->get_next_autoincrement(Abon::TABLE);
        }

        // Получаем занятые ID
        $sql = "
            SELECT `id` FROM `" . User::TABLE . "` WHERE `".User::F_ID."` BETWEEN ? AND ?
            UNION
            SELECT `id` FROM `" . Abon::TABLE . "` WHERE `".Abon::F_ID."` BETWEEN ? AND ?
        ";
        $occupied = $this->query($sql, [$start, $end, $start, $end], fetchVector: 0);

        if ($occupied === false) {
            throw new \Exception('Ошибка получения списка занятых ID');
        }

        // Генерируем все ID диапазона и вычитаем занятые
        $allIds = range($start, $end);
        $freeIds = array_diff($allIds, $occupied);

        if (empty($freeIds)) {
            self::msgInfo("Свободных ID в диапазоне нет, используется автоинкремент");
            return (int)$this->get_next_autoincrement(User::TABLE);
        }

        // Возвращаем случайный свободный ID
        $freeId = $freeIds[array_rand($freeIds)];
        self::msgInfo("Найден случайный свободный ID: {$freeId}");
        return $freeId;
    }    
    
}
