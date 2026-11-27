<?php
/**
 *  Project : my.ri.net.ua
 *  File    : TemplateController.php
 *  Path    : app/controllers/TemplateController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 29 Mar 2026 01:29:25
 *  License : GPL v3
 *
 *  Copyright (C) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Контроллер для работы с шаблонами привязки текстовых фрагментов к абонентам
 * 
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



namespace app\controllers;



use app\models\AbonModel;
use billing\core\base\View;
use billing\core\MsgQueue;
use billing\core\MsgType;
use billing\core\App;
use config\tables\Abon;
use config\tables\Ppp;
use config\tables\TSAbonTmpl;
use config\tables\Module;
use config\tables\PppType;



class TemplateController extends AppBaseController {



    /**
     * Возвращает abon_id из таблицы шаблонов по входной строке
     * @param array $templates -- ссылка на массив шаблонов (из БД/TSAbonTmpl::TABLE)
     * @param string $text -- входная строка
     * @return int -- abon_id или 0 если не найдено
     */
    public static function get_abon_id_from_templates(array &$templates, string $text): int {
        $text = trim($text);
        if (!empty($text)) {
            foreach ($templates as $template) {
                if(is_empty(trim($template[TSAbonTmpl::F_TEMPLATE]))) {
                    continue;
                }
                if(strpos($text, $template[TSAbonTmpl::F_TEMPLATE]) !== false) {
                    return $template[TSAbonTmpl::F_ABON_ID];
                }
            }
        }
        return 0;
    }



    /**
     * Поиск шаблона в массиве шаблонов по заданному тексту
     * 
     * Метод проходит по всем элементам массива шаблонов и проверяет, содержится ли
     * текст из поля F_TEMPLATE текущего шаблона в переданной строке $text.
     * Возвращает первый найденный шаблон, соответствующий условию поиска.
     * 
     * @param array &$templates -- Ссылка на массив шаблонов для поиска (обычно из таблицы TSAbonTmpl)
     * @param string $text -- Текст, в котором осуществляется поиск шаблона
     * @return array -- Возвращает найденный шаблон (ассоциативный массив) или пустой массив, если ничего не найдено
     */
    public static function get_abon_rec_from_templates(string $text, array &$templates): array {
        $text = trim($text); // Удаляем пробелы по краям текста
        if (!empty($text)) { // Проверяем, что текст не пустой
            // Проходим по каждому шаблону в массиве
            foreach ($templates as $template) {
                // Проверяем, что поле шаблона не пустое
                if(is_empty(trim($template[TSAbonTmpl::F_TEMPLATE]))) {
                    continue; // Пропускаем итерацию, если шаблон пустой
                }
                // Проверяем, содержится ли шаблон в тексте
                if(strpos($text, $template[TSAbonTmpl::F_TEMPLATE]) !== false) {
                    return $template; // Возвращаем найденный шаблон
                }
            }
        }
        return []; // Возвращаем пустой массив, если ничего не нашли
    }



    /**
     * Метод для вставки шаблона в базу данных
     * 
     * @param int $ppp_id ID PPP-подключения
     * @param int $abon_id ID абонента
     * @param string $template Текст шаблона
     * @return bool Возвращает true при успешной вставке, иначе false
     */
    public static function insert(?int $ppp_id, ?int $abon_id, ?string $template): bool { 

        /**
         * Добавляем шаблон
         */

        $model = new AbonModel();
        
        // Отправляем сообщение об начале процесса вставки шаблона
        MsgQueue::msg(MsgType::SUCCESS, __('Inserting a template | Внесение шаблона | Внесення шаблону'));
        
        // Проверяем существование PPP-подключения по ID
        if ($model->validate_id(Ppp::TABLE, $ppp_id, Ppp::F_ID)) {
            MsgQueue::msg(MsgType::SUCCESS, __('ppp_id -- ok'));
            
            // Проверяем существование абонента по ID
            if ($model->validate_id(Abon::TABLE, $abon_id, Abon::F_ID)) {
                MsgQueue::msg(MsgType::SUCCESS, __('abon_id -- ok'));
                
                // Проверяем, что шаблон не пустой и является строкой
                if (!is_empty($template) && is_string($template)) {
                    MsgQueue::msg(MsgType::SUCCESS, __('template -- текст'));
                    
                    // Проверяем уникальность шаблона в базе данных
                    $test = $model->get_rows_by_sql("SELECT * FROM `".TSAbonTmpl::TABLE."` WHERE `".TSAbonTmpl::F_PPP_ID."`={$ppp_id} AND `".TSAbonTmpl::F_TEMPLATE."` LIKE \"%".$template."%\"");
                    if (count($test) == 0) {
                        MsgQueue::msg(MsgType::SUCCESS, __('template -- уникален'));

                        // Подготовливаем данные для вставки
                        $row[TSAbonTmpl::F_PPP_ID] = $ppp_id;
                        $row[TSAbonTmpl::F_ABON_ID] = $abon_id;
                        $row[TSAbonTmpl::F_TEMPLATE] = $template;

                        // Вставляем запись в таблицу шаблонов
                        if ($model->insert_row(TSAbonTmpl::TABLE, $row)) {
                            MsgQueue::msg(MsgType::SUCCESS, __('Добавили'));
                            return true;
                        } else {
                            MsgQueue::msg(MsgType::ERROR, __('Добавление не удалось. Ошибка добавления строки в базу'));
                        }
                    } else {
                        // Если шаблон уже существует
                        MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не добавлен: Шаблон не уникален. Есть совпадения'));
                        MsgQueue::msg(MsgType::ERROR, __(get_html_table($test)));
                    }
                } else {
                    // Ошибка, если шаблон пустой или не строка
                    MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не добавлен: Текст шаблона должен быть не пустой строкой'));
                }
            } else {
                // Ошибка, если ID абонента недействителен
                MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не добавлен: abon_id ('.$abon_id.') не верен'));
            }
        } else {
            // Ошибка, если ID PPP-подключения недействителен
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не добавлен: ppp_id ('.$ppp_id.') не верен'));
        }
        // Возвращаем false при неудачном завершении
        return false;

    }


    
    /**
     * Обновляет шаблон в базе данных
     *
     * @param int|null $id ID шаблона
     * @param int|null $ppp_id ID ППП
     * @param int|null $abon_id ID абонента
     * @param string|null $template Текст шаблона
     * @return bool true при успехе, false при ошибке
     */
    public static function update(?int $id, ?int $ppp_id, ?int $abon_id, ?string $template): bool
    {
        $model = new AbonModel();

        MsgQueue::msg(MsgType::SUCCESS, __('Updating template | Обновление шаблона | Оновлення шаблону'));

        if (!$model->validate_id(TSAbonTmpl::TABLE, $id, TSAbonTmpl::F_ID)) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: ID ('.$id.') не верен'));
            return false;
        }

        if (!$model->validate_id(Ppp::TABLE, $ppp_id, Ppp::F_ID)) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: ppp_id ('.$ppp_id.') не верен'));
            return false;
        }

        if (!$model->validate_id(Abon::TABLE, $abon_id, Abon::F_ID)) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: abon_id ('.$abon_id.') не верен'));
            return false;
        }

        if (is_empty($template) || !is_string($template)) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не обновлён: Текст шаблона должен быть не пустой строкой'));
            return false;
        }

        // Проверка уникальности (исключая текущую запись)
        $templateQuoted = $model->quote($template);
        $test = $model->get_rows_by_sql(
            "SELECT * FROM `".TSAbonTmpl::TABLE."` "
            . "WHERE `".TSAbonTmpl::F_ID."`<>{$id} "
            . "AND `".TSAbonTmpl::F_PPP_ID."`={$ppp_id} "
            . "AND `".TSAbonTmpl::F_TEMPLATE."` LIKE \"%".$templateQuoted."%\""
        );

        if (count($test) > 0) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: Шаблон не обновлён: Шаблон не уникален. Есть совпадения'));
            MsgQueue::msg(MsgType::ERROR, get_html_table($test));
            return false;
        }

        $row = [
            TSAbonTmpl::F_ID       => $id,
            TSAbonTmpl::F_PPP_ID   => $ppp_id,
            TSAbonTmpl::F_ABON_ID  => $abon_id,
            TSAbonTmpl::F_TEMPLATE => $template,
        ];

        if ($model->update_row_by_id(TSAbonTmpl::TABLE, $row, TSAbonTmpl::F_ID)) {
            MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Шаблон обновлён'));
            return true;
        }

        MsgQueue::msg(MsgType::ERROR, __('Обновление не удалось. Ошибка обновления строки в базе'));
        return false;
    }



    /**
     * Удаляет шаблон из базы данных
     *
     * @param int|null $id ID шаблона
     * @return bool true при успехе, false при ошибке
     */
    public static function delete(?int $id): bool
    {
        $model = new AbonModel();

        MsgQueue::msg(MsgType::SUCCESS, __('Deleting template | Удаление шаблона | Видалення шаблону'));

        if (!$model->validate_id(TSAbonTmpl::TABLE, $id, TSAbonTmpl::F_ID)) {
            MsgQueue::msg(MsgType::ERROR, __('Ошибка: ID ('.$id.') не верен'));
            return false;
        }

        if ($model->delete_rows_by_field(TSAbonTmpl::TABLE, TSAbonTmpl::F_ID, (string)$id)) {
            MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Шаблон удалён'));
            return true;
        }

        MsgQueue::msg(MsgType::ERROR, __('Ошибка: Удаление не удалось'));
        return false;
    }
    
    
    
    /**
     * Страница управления шаблонами распознавания абонентов
     *
     * Отображает:
     *  - список ППП (для выбора активного)
     *  - таблицу шаблонов выбранного ППП с возможностью:
     *      - добавления
     *      - редактирования
     *      - удаления
     *      - сортировки по id / abon_id / template
     *
     * @return void
     */
    public function indexAction(): void
    {
        App::ensureAutch();
        App::ensureRight(can_edit(Module::MOD_PPP)); // или подходящий модуль

        $model = new AbonModel();

        // ============================================================
        // 1. Обработка POST-запросов
        // ============================================================

        // Добавление
        if (isset($_POST['add_template']) && isset($_POST['id'][0]) && is_array($_POST['id'][0])) {
            $row = $_POST['id'][0];
            self::insert(
                ppp_id:   (int)($row[TSAbonTmpl::F_PPP_ID] ?? 0),
                abon_id:  (int)($row[TSAbonTmpl::F_ABON_ID] ?? 0),
                template: (string)($row[TSAbonTmpl::F_TEMPLATE] ?? '')
            );
            redirect();
        }

        // Обновление
        if (isset($_POST['do_update']) && isset($_POST['id']) && is_array($_POST['id'])) {
            $id = (int)array_key_first($_POST['id']);
            $row = $_POST['id'][$id] ?? [];
            self::update(
                id:       $id,
                ppp_id:   (int)($row[TSAbonTmpl::F_PPP_ID] ?? 0),
                abon_id:  (int)($row[TSAbonTmpl::F_ABON_ID] ?? 0),
                template: (string)($row[TSAbonTmpl::F_TEMPLATE] ?? '')
            );
            redirect();
        }

        // Удаление
        if (isset($_POST['do_delete']) && isset($_POST['id']) && is_array($_POST['id'])) {
            $id = (int)array_key_first($_POST['id']);
            self::delete($id);
            redirect();
        }

        // ============================================================
        // 2. Формирование данных для вида
        // ============================================================

        $ppp_list = $model->get_ppp_my_by_firms(type_id: [PppType::TYPE_BANK, PppType::TYPE_CARD]);
        
        // Активный ППП
        $ppp_id = (isset($_GET['ppp_id']) && $model->validate_id(Ppp::TABLE, (int)$_GET['ppp_id'], Ppp::F_ID))
            ? (int)$_GET['ppp_id']
            : null;

        // Сортировка
        $order_by = TSAbonTmpl::ORDER_BY_DEFAULT;
        if (isset($_GET['order_by']) && in_array($_GET['order_by'], TSAbonTmpl::ALLOWED_ORDER_BY, true)) {
            $order_by = $_GET['order_by'];
        }

        // Список шаблонов для активного ППП
        $templates = [];
        if ($ppp_id !== null) {
            $templates = $model->get_rows_by_where(
                table:    TSAbonTmpl::TABLE,
                where:    "`" . TSAbonTmpl::F_PPP_ID . "`={$ppp_id}",
                order_by: $order_by
            );

            // Обогащаем шаблоны адресом абонента для подсказок в поле abon_id
            foreach ($templates as &$tpl) {
                $abon_id = (int)($tpl[TSAbonTmpl::F_ABON_ID] ?? 0);
                $tpl['__abon_address'] = $abon_id > 0
                    ? ($model->get_abon($abon_id)[Abon::F_ADDRESS] ?? '')
                    : '';
            }
            unset($tpl);
        }

        // Обогащаем ППП названием типа
        foreach ($ppp_list as &$ppp) {
            $ppp['__type_title'] = $model->get_ppp_type_title((int)$ppp[Ppp::F_ID]);
        }
        unset($ppp);

        // ============================================================
        // 3. Рендеринг
        // ============================================================

        View::setMeta(
            title: __('Templates of subscriber recognition | Шаблоны распознавания абонентов | Шаблони розпізнавання абонентів'),
            descr: __('Managing abonent recognition templates based on text fragments | Управление шаблонами распознавания абонентов по текстовым фрагментам | Керування шаблонами розпізнавання абонентів із текстових фрагментів')
        );

        $this->setVariables([
            'title'     => __('Templates of subscriber recognition | Шаблоны распознавания абонентов | Шаблони розпізнавання абонентів'),
            'ppp_list'  => $ppp_list,
            'ppp_id'    => $ppp_id,
            'templates' => $templates,
            'order_by'  => $order_by,
        ]);
//        debug([
//            '$ppp_list'=>$ppp_list,
//            '$ppp_id'=>$ppp_id,
//            '$templates'=>$templates,
//            '$order_by'=>$order_by,
//        ]);
    }
    
    
    
    
    
}