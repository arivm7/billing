<?php
/*
 *  Project : my.ri.net.ua
 *  File    : LogController.php
 *  Path    : app/controllers/LogController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 14 Apr 2026
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

declare(strict_types=1);

namespace app\controllers;

use billing\core\App;
use billing\core\base\View;
use billing\core\MsgQueue;
use billing\core\MsgType;
use config\Auth;
use config\tables\Module;
use app\models\AbonModel;
use config\tables\Abon;



/**
 * Контроллер просмотра лог-файлов приложения.
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class LogController extends AppBaseController {


    /**
     * Возвращает список файлов из каталога логов без подкаталогов.
     */
    private static function getListFiles(): array {
        if (!is_dir(DIR_LOG) || !is_readable(DIR_LOG)) {
            return [];
        }

        $listFiles = [];
        $dir = opendir(DIR_LOG);

        if ($dir === false) {
            return [];
        }

        while (($file = readdir($dir)) !== false) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $fullPath = DIR_LOG . '/' . $file;
            if (is_file($fullPath)) {
                $listFiles[] = $file;
            }
        }

        closedir($dir);
        return $listFiles;
    }



    /**
     * Проверяет, что имя файла соответствует формату base.log или base.log.NNN.
     */
    private static function isValidLogFileName(string $fileName): bool {
        // разрешено только "чистое имя файла", без директорий
        if ($fileName === '' || basename($fileName) !== $fileName) {
            return false;
        }
        // [^\/\\\\]+ -- один или более символов, кроме '/' и '\' -- защита от путей
        // имя.log
        // имя.log.NNN
        return (bool) preg_match('/^[^\/\\\\]+\.log(?:\.\d{3})?$/', $fileName);
    }



    /**
     * Возвращает базовое имя лога для файла base.log или base.log.NNN.
     */
    private static function getBaseLogName(string $fileName): ?string {
        if (preg_match('/^(.+\.log)\.(\d{3})$/', $fileName, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('/^.+\.log$/', $fileName) === 1) {
            return $fileName;
        }

        return null;
    }



    /**
     * Возвращает номер ротации для base.log.NNN либо null для базового файла.
     */
    private static function getRotationNumber(string $fileName): ?int {
        if (preg_match('/\.([0-9]{3})$/', $fileName, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    

    /**
     * Возвращает метаданные файла из каталога логов.
     */
    private static function getLogFileMeta(string $fileName): array {
        $fullPath = DIR_LOG . '/' . $fileName;

        return [
            'file_name' => $fileName,
            'size' => is_file($fullPath) ? (int) filesize($fullPath) : 0,
            'mtime' => is_file($fullPath) ? (int) filemtime($fullPath) : 0,
        ];
    }

    

    /**
     * Группирует лог-файлы: базовый лог и список его архивов.
     */
    private static function groupLogFiles(array $listFiles): array {
        $logs = [];

        foreach ($listFiles as $fileName) {
            if (!self::isValidLogFileName($fileName)) {
                continue;
            }

            $baseFile = self::getBaseLogName($fileName);
            if ($baseFile === null) {
                continue;
            }

            if (!isset($logs[$baseFile])) {
                $baseMeta = self::getLogFileMeta($baseFile);
                $logs[$baseFile] = [
                    'base_file' => $baseMeta['file_name'],
                    'size' => $baseMeta['size'],
                    'mtime' => $baseMeta['mtime'],
                    'archives' => [],
                ];
            }

            if ($fileName !== $baseFile) {
                $archiveMeta = self::getLogFileMeta($fileName);
                $logs[$baseFile]['archives'][] = [
                    'file_name' => $archiveMeta['file_name'],
                    'size' => $archiveMeta['size'],
                    'mtime' => $archiveMeta['mtime'],
                    'rotation' => self::getRotationNumber($fileName),
                ];
            }
        }

        ksort($logs, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($logs as &$logGroup) {
            usort(
                $logGroup['archives'],
                static fn(array $left, array $right): int => ($left['rotation'] ?? 0) <=> ($right['rotation'] ?? 0)
            );
        }
        unset($logGroup);

        return array_values($logs);
    }


    
    /**
     * Возвращает полный путь к лог-файлу внутри DIR_LOG или null.
     */
    private static function resolveLogFilePath(string $fileName): ?string {
        if (!self::isValidLogFileName($fileName)) {
            return null;
        }

        $logDirRealPath = realpath(DIR_LOG);
        if ($logDirRealPath === false) {
            return null;
        }

        $fullPath = $logDirRealPath . DIRECTORY_SEPARATOR . $fileName;
        $fileRealPath = realpath($fullPath);

        if ($fileRealPath === false || !is_file($fileRealPath) || !is_readable($fileRealPath)) {
            return null;
        }

        $prefix = $logDirRealPath . DIRECTORY_SEPARATOR;
        if (strncmp($fileRealPath, $prefix, strlen($prefix)) !== 0) {
            return null;
        }

        return $fileRealPath;
    }



    /**
     * Заменяет IP-адреса в строке на ссылки:
     *  - публичные адреса   → whois-сервис (whois.com / RDAP и т.п., см. App::get_config)
     *  - приватные/зарезервированные ("серые") адреса → внутренний поиск my.ri.net.ua
     *
     * IPv4 и IPv6 поддерживаются.
     *
     * Пример:
     *   8.8.8.8
     *   <a href="https://www.whois.com/whois/8.8.8.8" target="_blank">8.8.8.8</a>
     *
     *   192.168.1.1
     *   <a href="https://my.ri.net.ua/search/query?q=192.168.1.1" target="_blank">192.168.1.1</a>
     *
     * @param string $text
     * @return string
     */
    public static function replace_ip_to_whois_links(string $text): string {
        return preg_replace_callback(
            '/(?<![a-fA-F0-9:.])((?:\d{1,3}\.){3}\d{1,3}|(?:[a-fA-F0-9]{0,4}:){2,7}[a-fA-F0-9]{0,4})(?![a-fA-F0-9:.])/',
            static function(array $m): string {
                $ip = $m[1];

                /**
                 * Сначала — базовая проверка, что это вообще корректный IP
                 * (без ограничений на диапазон). Если нет — оставляем как есть.
                 */
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }

                /**
                 * Публичный ли адрес (не приватный RFC 1918/ULA и не зарезервированный)?
                 * От этого зависит, на какой сервис вести ссылку.
                 */
                $is_public = (bool) filter_var(
                    $ip,
                    FILTER_VALIDATE_IP,
                    FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
                );

                if ($is_public) {
                    $template_key = App::get_config('whois_template_ip');
                    $url = untemplate(App::get_config('whois_web_service'), [$template_key => $ip]);
                } else {
                    /**
                     * "Серый" адрес — внутренний поиск по абонентам/оборудованию.
                     */
                    $url = 'https://my.ri.net.ua/search/query?q=' . urlencode($ip);
                }

                return '<a href="' . h($url) . '" target="_blank" rel="noopener noreferrer">'
                    . h($ip)
                    . '</a>';
            },
            $text
        );
    }



    /**
     * Заменяет в тексте номера договоров (лицевых счетов абонентов) на ссылки
     * на карточку абонента.
     *
     * Числовой последовательностью-кандидатом считается любая изолированная
     * (с обеих сторон не граничащая с другой цифрой) группа цифр длиной от
     * port_min_digits до port_max_digits символов включительно (см. конфиг) —
     * независимо от того, является ли она отдельным "словом" или обрамлена
     * другими символами (скобками, точками, знаками препинания и т.п.), например:
     *
     *   "абонент 19595 подключен"        → "абонент <a ...>19595</a> подключен"
     *   "для абонента [19595]..."        → "для абонента [<a ...>19595</a>]..."
     *
     * Каждый найденный кандидат дополнительно проверяется на существование
     * реального договора с таким номером (AbonModel::validate_id_abon());
     * если договор не найден — число остаётся в тексте без изменений.
     *
     * @param string $line Строка текста, в которой производится замена
     *                      (например, строка лога)
     * @return string      Строка с номерами договоров, заменёнными на ссылки
     *                      вида <a href="{Abon::URI_VIEW}/{id}" target="_blank"
     *                      rel="noopener noreferrer" title="{адрес абонента}">{id}</a>
     */
//    public static function replace_abon_links(string $line): string {
//        if (empty($line)) { return $line; }
//        $model = new AbonModel;
//        $min_digit = App::get_config('port_min_digits');
//        
//        /**
//         * Во избежание конфликта с октетами ip-адреса игнорируем abon id длиной в три числа
//         */
//        if ($min_digit <= 3) { $min_digit = 4; }
//        
//        $max_digit = App::get_config('port_max_digits');
//        return preg_replace_callback(
//            '/(?<!\d)\d{'.$min_digit.','.$max_digit.'}(?!\d)/',
//            function (array $m) use ($model): string {
//                $abon_id = (int) $m[0];
//                // проверка валидности договора
//                if (!$model->validate_id_abon($abon_id)) {
//                    return $m[0];
//                }
//                return sprintf(
//                    '<a href="'.Abon::URI_VIEW.'/%s" target="_blank" rel="noopener noreferrer" title="%s">%s</a>',
//                    $abon_id,
//                    h(__abon($abon_id, field: Abon::F_ADDRESS)),
//                    $abon_id
//                );
//            },
//            $line
//        );
//    }



    /**
     * Ищет в строке последовательности цифр (номер договора абонента),
     * ограниченные одной из пар "границ" из $boundaries, проверяет каждую
     * найденную последовательность через $model->validate_id_abon(), и для
     * подтверждённых (валидных) заменяет её на ссылку на карточку абонента.
     * Всё остальное (в т.ч. похожие на номер, но не прошедшие проверку
     * последовательности цифр) остаётся в строке без изменений.
     *
     * Длина номера берётся из конфига:
     *   App::get_config('port_min_digits') / App::get_config('port_max_digits')
     *
     * Формат пары границы: [left, right] -- ГОТОВЫЕ фрагменты регулярного
     * выражения, подставляются в паттерн буквально, без preg_quote() и без
     * попыток угадать литерал это или regex-класс. Это не пользовательский
     * ввод, а код программиста -- значит пиши границы сразу так, как они
     * должны выглядеть внутри (?<=...) / (?=...):
     *   - '\s'            -- один пробельный символ
     *   - '\['/'\]'        -- буквальные квадратные скобки (экранированы вручную)
     *   - '&nbsp;'         -- буквальный текст (в regex спецсимволов не содержит)
     *   - '(?:[^\d]|$)'    -- один символ-не-цифра, либо конец строки
     *
     * ВАЖНО: используется (?J) -- разрешение на повторяющиеся имена групп
     * в разных ветках альтернативы (PCRE2), чтобы у каждой пары границ был
     * свой (?<=лево)...(?=право), но результат читался из одной именованной
     * группы 'abon_id' независимо от того, какая пара сработала.
     *
     * @param string $line -- обрабатываемая строка (лог, текст сообщения и т.п.)
     * @param array $boundaries -- список пар [left, right] (regex-фрагменты)
     * @return string -- строка с подтверждёнными номерами договоров, заменёнными на <a>
     */
    public static function replace_abon_links(
        string $line,
        array $boundaries = [
            ['\s', '\s'],
            ['\[', '\]'],
            ['&nbsp;', '&nbsp;'],
            ['/', '(?:[^\d]|$)'],
        ]
    ): string {
        $min_digit = (int) App::get_config('port_min_digits');
        $max_digit = (int) App::get_config('port_max_digits');

        if ($min_digit <= 0 || $max_digit <= 0 || $min_digit > $max_digit) {
            throw new \Exception("replace_abon_links(): некорректные port_min_digits/port_max_digits ({$min_digit}/{$max_digit})");
        }

        $alternatives = [];
        foreach ($boundaries as [$left, $right]) {
            $alternatives[] = "(?<={$left})(?P<abon_id>\\d{{$min_digit},{$max_digit}})(?={$right})";
        }

        // (?J) -- разрешает одноимённую группу 'abon_id' в каждой ветке альтернативы
        $pattern = '#(?J)(?:' . implode('|', $alternatives) . ')#u';

        $model = new AbonModel();

        return preg_replace_callback(
            $pattern,
            function (array $m) use ($model): string {
                $abon_id = $m['abon_id'];

                if (!$model->validate_id_abon((int)$abon_id)) {
                    return $abon_id; // не подтверждён -- оставляем как есть
                }

                return sprintf(
                    '<a href="%s/%s" target="_blank" rel="noopener noreferrer" title="%s">%s</a>',
                    Abon::URI_VIEW,
                    $abon_id,
                    h(__abon((int)$abon_id, field: Abon::F_ADDRESS)),
                    $abon_id
                );
            },
            $line
        );
    }



    
    public static function highlite_text($text): string {
        return str_replace(
                [
                    '| <', 
                    '| «', 
                    '|&nbsp;<',
                    '|&nbsp;«',
                    'ERROR:',
                    'ОШИБКА',
                    'SUCCESS:',
                ], 
                [
                    '| <span class="text-primary">&lt;</span>', 
                    '| <span class="text-primary">«</span>', 
                    '|&nbsp;<span class="text-primary">&lt;</span>',
                    '|&nbsp;<span class="text-primary">«</span>',
                    '<span class="text-danger">ERROR</span>:',
                    '<span class="text-danger">ОШИБКА</span>:',
                    '<span class="text-success">SUCCESS</span>:',
                ], $text);
    }



    public function indexAction(): void {

        if (!App::isAuth()) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('Please log in'));
            self::log_unauthorize();
            redirect(Auth::URI_LOGIN);
        }

        if (!can_use(Module::MOD_LOGS)) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights'));
            self::log_no_rights();
            redirect();
        }


        $title = __('List of log files');
        $logs = self::groupLogFiles(self::getListFiles());

        $this->setVariables([
            'title' => $title,
            'logs' => $logs,
        ]);

        View::setMeta(
            title: $title,
        );
    }


    public function viewAction(): void {

        
// Тест 1: Обычный номер между пробелами
$text = "абонент 19595 подключен";
echo self::replace_abon_links($text) . "<br>\n";
// → абонент <a href="/abon/view/19595">19595</a> подключен

// Тест 2: Номер в квадратных скобках
$text = "для абонента [19595]";
echo self::replace_abon_links($text) . "<br>\n";
// → для абонента [<a href="/abon/view/19595">19595</a>]

// Тест 3: IP-адрес (не должен заменяться)
$text = "IP: 192.168.1.1";
echo self::replace_abon_links($text) . "<br>\n";
// → IP: 192.168.1.1 (без изменений)

// Тест 4: Номер в начале строки
$text = "19595 абонент";
echo self::replace_abon_links($text) . "<br>\n";
// → <a href="/abon/view/19595">19595</a> абонент

// Тест 5: Невалидный номер
$text = "абонент 99999";
echo self::replace_abon_links($text) . "<br>\n";
// → абонент 99999 (без изменений)


        
        if (!App::isAuth()) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('Please log in'));
            self::log_unauthorize();
            redirect(Auth::URI_LOGIN);
        }

        if (!can_use(Module::MOD_LOGS)) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights'));
            self::log_no_rights();
            redirect();
        }

        $fileName = isset($_GET['file']) ? trim((string) $_GET['file']) : '';
        $fullPath = self::resolveLogFilePath($fileName);

        if ($fullPath === null) {
            redirect();
        }

        
        $count_lines = 0;
        $content = '';

        $fsize = filesize($fullPath);
        $fh = fopen($fullPath, 'r');
        if ($fh === false || $fsize === false) {
            MsgQueue::msg(MsgType::ERROR, __('File access error | Ошибка доступа к файлу | Помилка доступу до файлу'));
            redirect();
        }

        $has_html = $fsize <= (int)App::get_config('max_file_size_to_html');
        while (($line = fgets($fh)) !== false) {
            $count_lines++;
            
            if ($has_html) {
                // тут позже можно вставлять HTML-обогащение
                // например: замена договоров на ссылки
                $line = str_replace(' ', '&nbsp;', $line);
                if (!preg_match('/^errors\.log(\.\d+)?$/', $fileName)) {
                    $line = self::highlite_text($line);
                    $line = self::replace_ip_to_whois_links($line);
                    $line = self::replace_abon_links($line);
                }
                $content .= $line . '<br>';
            } else {
                $content .= htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
            
        }

        fclose($fh);        
        
        
//        $content = file_get_contents($fullPath);
//        if ($content === false) {
//            redirect();
//        }

        $title = __('Viewing the log file') . ' :: ' . $fileName;

        $this->setVariables([
            'title' => $title,
            'file_name' => $fileName,
            'content' => $content,
            'has_html' => $has_html,
            'count_lines' => $count_lines,
        ]);

        View::setMeta(
            title: $title,
        );
    }


    public function deleteAction(): void {

        if (!App::isAuth()) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('Please log in'));
            self::log_unauthorize();
            redirect(Auth::URI_LOGIN);
        }

        if (!can_del(Module::MOD_LOGS)) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('No rights to delete'));
            self::log_no_rights();
            redirect();
        }

        $fileName = isset($_GET['file']) ? trim((string) $_GET['file']) : '';
        $fullPath = self::resolveLogFilePath($fileName);

        if ($fullPath === null) {
            MsgQueue::msg(MsgType::ERROR, __('Log file not found'));
            redirect('/log');
        }

        if (@unlink($fullPath)) {
            MsgQueue::msg(MsgType::SUCCESS, __('Log file deleted') . ': ' . $fileName);
        } else {
            MsgQueue::msg(MsgType::ERROR, __('Failed to delete log file') . ': ' . $fileName);
        }

        redirect('/log');
    }

}
