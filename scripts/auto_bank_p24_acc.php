<?php
/**
 *  Project : my.ri.net.ua
 *  File    : auto_bank_p24_acc.php
 *  Path    : scripts/auto_bank_p24_acc.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *
 *  Автоматическое внесение платежей по расчётным счетам ПриватБанка (Bank::API_TYPE_P24_ACC).
 *  Запуск: cron (CLI), раз в 30 минут.
 *
 *  Логика:
 *    1. Авторизация по токену (как в auto_bank_mono.php).
 *    2. Список активных ППП владельца с API_TYPE_P24_ACC.
 *    3. Для каждого ППП: транзакции за bank_date_interval_auto секунд назад.
 *       Берутся ТОЛЬКО кредитовые транзакции (TRANTYPE = C).
 *    4. Платёж вносится, только если абонент однозначно найден по шаблону
 *       и платёж ещё не внесён. Остальное только в лог (вносит кассир вручную).
 *
 *  Лог: App::get_config('bank_auto_log_file'), через Controller::log().
 *
 *  License : GPL v3
 */

const APP_NAME = "RI-BILLING";

use app\controllers\PaymentsController;
use app\models\AbonModel;
use app\models\AuthModel;
use billing\core\App;
use billing\core\base\Controller;
use config\Bank;
use config\P24acc;
use config\tables\Pay;
use config\tables\Ppp;
use config\tables\User;

require __DIR__    . '/../config/dirs.php';
require DIR_CONFIG . '/ini.php';
require DIR_LIBS   . '/common.php';
require DIR_LIBS   . '/functions.php';

/**
 * Только CLI
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

/**
 *                              CONFIG
 *
 * Какие способы поиска абонента разрешены для АВТОМАТИЧЕСКОГО внесения.
 * by_bank_no оставлять true: иначе не определятся уже внесённые платежи.
 */
const SEARCH_BY_BANK_NO    = true;
const SEARCH_BY_TEMPLATES  = true;
const SEARCH_BY_TEXT_ID    = true;
const SEARCH_BY_PAYER_NAME = false;

/**
 * Суффикс, добавляемый к описанию платежа при автоматическом внесении.
 * Виден в карточке платежа, помогает отличить автоплатёж от ручного.
 */
const SAVE_DESCR_SUFFIX = '(AUTO P24 ACC Templates)';



/**
 * Запись в лог-файл (bank_auto_log_file)
 */
function log_action(string $msg): void
{
    Controller::log(
        msg:          $msg,
        eol_cr:       1,
        log_filename: App::get_config('bank_auto_log_file'),
        log_url:      0,
        log_ip:       0
    );
}



/**
 * Краткое описание платежа для лога и stdout
 */
function fmt_pay(array $pay_rec): string
{
    return date('Y-m-d H:i:s', (int) $pay_rec[Pay::F_DATE])
        . ' | ' . sprintf('%9.2f', $pay_rec[Pay::F_PAY_FAKT])
        . ' | ' . $pay_rec[Pay::F_BANK_NO]
        . ' | ' . $pay_rec[Pay::F_DESCRIPTION];
}



/**
 * Внесение платежа в биллинг.
 * @return string|null null, если внесён. Иначе текст причины.
 */
function insert_payment(array $pay_rec): ?string
{
    PaymentsController::normalize($pay_rec);

    if (!PaymentsController::validate_deep($pay_rec)) {
        return 'validate_deep: не пройдена валидация';
    }

    $id = PaymentsController::payInsert($pay_rec);
    return $id ? null : 'payInsert: платёж не внесён (возможно, дубль)';
}



/**
 * Обработка одного ППП.
 * @return array{total:int, already:int, added:int, unrecognized:int, errors:int}
 */
function process_ppp(AbonModel $model, array $ppp, int $date1_ts, int $date2_ts): array
{
    $stat   = ['total' => 0, 'already' => 0, 'added' => 0, 'unrecognized' => 0, 'errors' => 0];
    $ppp_id = (int) $ppp[Ppp::F_ID];
    $head   = 'PPP ' . $ppp_id . ' | ';

    // Только кредитовые транзакции (зачисления на счёт)
    $statements = P24acc::get_transactions(
        $ppp,
        $date1_ts,
        $date2_ts,
        Bank::TRANSACTION_TYPE_C
    );

    $stat['total'] = count($statements);
    if (!$statements) {
        return $stat;
    }

    // Порядок не важен для payInsert, но сортируем от старых к новым
    // для детерминизма логов и воспроизводимости.
    usort($statements, fn($a, $b) =>
        strtotime($a[P24acc::F_DATE_TIME_DAT_OD_TIM_P] ?? '')
        <=>
        strtotime($b[P24acc::F_DATE_TIME_DAT_OD_TIM_P] ?? '')
    );

    $templates = $model->get_abons_templates($ppp_id);

    foreach ($statements as $statement) {

        $pay_rec = Bank::make_pay_rec($statement, Bank::MAP_P24ACC, $ppp, SAVE_DESCR_SUFFIX);

        $found = Bank::search_payments_on_billing2(
            $pay_rec,
            $templates,
            by_bank_no:    SEARCH_BY_BANK_NO,
            by_templates:  SEARCH_BY_TEMPLATES,
            by_text_id:    SEARCH_BY_TEXT_ID,
            by_payer_name: SEARCH_BY_PAYER_NAME
        );

        // Уже внесён, игнорируем
        if (!empty($found[Bank::F_FOUND_ON_BILLING])) {
            $stat['already']++;
            continue;
        }

        // Абонент однозначно не найден, оставляем кассиру
        if (empty($found[Bank::F_FOUND_ABON])) {
            $stat['unrecognized']++;
            log_action($head . 'UNRECOGNIZED | ' . fmt_pay($pay_rec) . ' | ' . ($found[Bank::F_FOUND_SEARCHED_ON] ?? ''));
            continue;
        }

        // Найден по шаблону: вносим
        $abon_id = (int) $found[Bank::F_FOUND_ABON][\config\tables\Abon::F_ID];
        $pay_rec[Pay::F_ABON_ID] = $abon_id;

        try {
            $err = insert_payment($pay_rec);
        } catch (\Throwable $e) {
            $err = 'EXCEPTION: ' . $e->getMessage();
        }

        if ($err === null) {
            $stat['added']++;
            log_action($head . 'ADDED | abon ' . sprintf('%8d', $abon_id) . ' | ' . fmt_pay($pay_rec) . ' | ' . $found[Bank::F_FOUND_SEARCHED_ON]);
        } else {
            $stat['errors']++;
            log_action($head . 'ERROR | abon ' . sprintf('%8d', $abon_id) . ' | ' . fmt_pay($pay_rec) . ' | ' . $err);
        }
    }

    return $stat;
}



// ============================================================================
//                                Точка входа
// ============================================================================

require __DIR__ . '/../vendor/autoload.php';

new App;

/**
 * Авторизуемся от пользователя billing
 */
$conf  = require DIR_CONFIG . '/config_secret.php';
$model = new AuthModel();
$model->login_by_token($conf['token']);

if (!App::get_user_id()) {
    echo "AUTO_BANK_P24_ACC | ERROR: авторизация по токену не удалась\n";
    exit(1);
}

echo "\nAUTO_BANK_P24_ACC | " . date('Y-m-d H:i:s') . ' | ' . App::get_user_id() . ' | ' . App::get_user()[User::F_NAME_SHORT] . "\n";

unset($model);
$model = new AbonModel();

$date2_ts = time();
$date1_ts = $date2_ts - (int) App::get_config('bank_date_interval_auto');

echo 'Период: ' . date('Y-m-d H:i:s', $date1_ts) . ' - ' . date('Y-m-d H:i:s', $date2_ts) . "\n";

try {
    $ppp_list = $model->get_ppp_list_by_api(Bank::API_TYPE_P24_ACC, auto_pay_reg: 1);
} catch (\Throwable $e) {
    $msg = 'Ошибка получения списка ППП: ' . $e->getMessage();
    echo $msg . "\n";
    log_action('ERROR | ' . $msg);
    exit(1);
}

echo 'Количество ППП: ' . count($ppp_list) . "\n";
echo ""
    . ".----------.----------.----------.----------.----------.----------.\n"
    . "|      ППП |    Всего |   Внесён |   В базе | Не расп. |   Ошибок |\n";

foreach ($ppp_list as $ppp) {
    try {
        $st = process_ppp($model, $ppp, $date1_ts, $date2_ts);
    } catch (\Throwable $e) {
        $st = ['total' => 0, 'already' => 0, 'added' => 0, 'unrecognized' => 0, 'errors' => 1];
        log_action('PPP ' . $ppp[Ppp::F_ID] . ' | EXCEPTION | ' . $e->getMessage());
    }

    echo   '| ' . sprintf('%8d', $ppp[Ppp::F_ID])
        . ' | ' . sprintf('%8d', $st['total'])
        . ' | ' . sprintf('%8d', $st['added'])
        . ' | ' . sprintf('%8d', $st['already'])
        . ' | ' . sprintf('%8d', $st['unrecognized'])
        . ' | ' . sprintf('%8d', $st['errors']) . " |\n";

    flush();
}
echo ""
    . " ---------- ---------- ---------- ---------- ---------- ---------- \n";

echo "\n";