<?php
/**
 *  Project : my.ri.net.ua
 *  File    : PriceController.php
 *  Path    : app/controllers/PriceController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 25 Aug 2026
 *  License : GPL v3
 *
 *  @copyright (c) 2026 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 *  @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

declare(strict_types=1);

namespace app\controllers;

use app\models\AbonModel;
use billing\core\App;
use billing\core\base\View;
use billing\core\MsgQueue;
use billing\core\MsgType;
use config\tables\Module;
use config\tables\Price;
use config\tables\PA;

/**
 * Контроллер для работы с прайсами (услугами)
 */
class PriceController extends AppBaseController
{
    
    
    
    /**
     * Действие: список прайсов
     * 
     * Отображает таблицу со всеми прайсами, с возможностью сортировки
     * и фильтрации по активности.
     * 
     * GET-параметры:
     * - order_by: строка сортировки (из Price::ALLOWED_ORDER_BY)
     * - has_active: 1 — только активные, 0 — только отключённые, null/не задан — все
     */
    public function listAction(): void
    {
        App::ensureAutch();
        App::ensureRight(
            can_view(Module::MOD_PRICE),
            __('You do not have permission to view prices | У вас нет прав для просмотра прайсов | У вас немає прав для перегляду прайсів')
        );

        // Получение параметров
        $orderBy = $this->getValidOrderBy();
        $hasActive = $this->getHasActiveFilter();

        $model = new AbonModel();
        $prices = $model->get_prices(
            tp_id: null,
            order_by: $orderBy,
            has_active: $hasActive
        );

        // Обогащаем данные количеством PA
        foreach ($prices as &$price) {
            $price['pa_count'] = $model->get_pa_count_by_price($price[Price::F_ID]);
        }

        View::setMeta(
            title: __('Prices list | Список прайсов | Список прайсів'),
            descr: __('List of prices for subscriber services | Список прайсов для услуг абонентам | Список прайсів для послуг абонентам')
        );

        $this->setVariables([
            'prices' => $prices,
            'current_order' => $orderBy,
            'has_active' => $hasActive,
            'title' => __('Prices | Прайсы | Прайси'),
        ]);
    }
    
    

    /**
     * Действие: редактирование/создание прайса
     * 
     * URL: /price/edit/{id} — редактирование
     * URL: /price/edit — создание нового
     * 
     * POST-параметры:
     * - cmd_save: сохранение
     * - cmd_delete: удаление
     * - priceRec[active]: 0/1
     * - priceRec[title]: название
     * - priceRec[description]: описание
     * - priceRec[pay_per_day]: оплата за день
     * - priceRec[pay_per_month]: оплата за месяц
     * - priceRec[tp_id]: ID технической площадки (необязательно)
     */
    public function editAction(): void
    {
        App::ensureAutch();
        App::ensureRight(
            can_edit(Module::MOD_PRICE) || can_add(Module::MOD_PRICE),
            __('You do not have permission to edit prices | У вас нет прав для редактирования прайсов | У вас немає прав для редагування прайсів')
        );

        $id = (int)($this->route[F_ALIAS] ?? 0);
        $model = new AbonModel();

        // ============================================================
        // Обработка POST-запросов
        // ============================================================
        if ($_POST) {
            $this->handlePost($model, $id);
        }

        // ============================================================
        // Получение данных для формы
        // ============================================================
        if ($id > 0 && $model->validate_id(Price::TABLE, $id, Price::F_ID)) {
            $price = $model->get_price($id);
            $canDelete = $model->can_delete_price($id);
            $paCount = $model->get_pa_count_by_price($id);
            $isNew = false;
        } else {
            $price = [
                Price::F_ID => null,
                Price::F_ACTIVE => 1,
                Price::F_TP_ID => null,
                Price::F_TITLE => '',
                Price::F_DESCRIPTION => '',
                Price::F_PAY_PER_DAY => 0.0,
                Price::F_PAY_PER_MONTH => 0.0,
                Price::F_CREATION_DATE => null,
                Price::F_CREATION_UID => null,
                Price::F_MODIFIED_DATE => null,
                Price::F_MODIFIED_UID => null,
            ];
            $canDelete = false;
            $paCount = 0;
            $isNew = true;
        }

        View::setMeta(
            title: $isNew 
                ? __('Create new price | Создание нового прайса | Створення нового прайсу')
                : __('Edit price | Редактирование прайса | Редагування прайсу') . " [{$id}]",
            descr: __('Price editing form | Форма редактирования прайса | Форма редагування прайсу')
        );

        $this->setVariables([
            'price' => $price,
            'can_delete' => $canDelete,
            'pa_count' => $paCount,
            'is_new' => $isNew,
            'tp_list' => $model->get_tp_list(status: 1),
            'title' => $isNew 
                ? __('Create new price | Создание нового прайса | Створення нового прайсу')
                : __('Edit price | Редактирование прайса | Редагування прайсу'),
        ]);
    }
    
    

    /**
     * Обрабатывает POST-запросы (сохранение, удаление)
     *
     * @param AbonModel $model
     * @param int $id ID редактируемого прайса (0 — новый)
     */
    private function handlePost(AbonModel $model, int $id): void
    {
        // ============================================================
        // УДАЛЕНИЕ
        // ============================================================
        if (isset($_POST['cmd_delete'])) {
            if (!can_del(Module::MOD_PRICE)) {
                MsgQueue::msg(MsgType::ERROR, __('No permission to delete | Нет прав на удаление | Немає прав на видалення'));
                redirect(Price::URI_LIST);
            }

            if ($id === 0) {
                MsgQueue::msg(MsgType::ERROR, __('Cannot delete new price | Нельзя удалить новый прайс | Не можна видалити новий прайс'));
                redirect(Price::URI_LIST);
            }

            if ($model->delete_price($id)) {
                MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Price deleted | Прайс удалён | Прайс видалено'));
            } else {
                MsgQueue::msg(MsgType::ERROR, $model->errorInfo());
            }
            redirect(Price::URI_LIST);
        }

        // ============================================================
        // СОХРАНЕНИЕ
        // ============================================================
        if (!isset($_POST['cmd_save'])) {
            return;
        }

        if (!can_add(Module::MOD_PRICE) && !can_edit(Module::MOD_PRICE)) {
            MsgQueue::msg(MsgType::ERROR, __('No permission to save | Нет прав на сохранение | Немає прав на збереження'));
            redirect(Price::URI_LIST);
        }

        $postData = $_POST[Price::POST_REC] ?? [];
        if (empty($postData)) {
            MsgQueue::msg(MsgType::ERROR, __('No data to save | Нет данных для сохранения | Немає даних для збереження'));
            redirect(Price::URI_EDIT . ($id > 0 ? '/' . $id : ''));
        }

        // Нормализация данных
        $postData = $this->normalizePriceData($postData);

        // Валидация
        $errors = $this->validatePriceData($postData);
        if (!empty($errors)) {
            foreach ($errors as $error) {
                MsgQueue::msg(MsgType::ERROR, $error);
            }
            // Сохраняем данные в сессию для восстановления формы
            $_SESSION['price_form_data'] = $postData;
            redirect(Price::URI_EDIT . ($id > 0 ? '/' . $id : ''));
        }

        // Генерация title и description, если пустые
        if (empty($postData[Price::F_TITLE])) {
            $postData[Price::F_TITLE] = price_generate_title(
                (float)$postData[Price::F_PAY_PER_DAY],
                (float)$postData[Price::F_PAY_PER_MONTH]
            );
        }

        if (empty($postData[Price::F_DESCRIPTION])) {
            $postData[Price::F_DESCRIPTION] = price_generate_description(
                (float)$postData[Price::F_PAY_PER_DAY],
                (float)$postData[Price::F_PAY_PER_MONTH]
            );
        }

        // Сохранение
        $isNew = ($id === 0 || !$model->validate_id(Price::TABLE, $id, Price::F_ID));

        if ($isNew) {
            // Создание нового прайса
            unset($postData[Price::F_ID]);
            $postData[Price::F_CREATION_UID] = App::get_user_id();
            $postData[Price::F_CREATION_DATE] = time();
            $postData[Price::F_MODIFIED_UID] = App::get_user_id();
            $postData[Price::F_MODIFIED_DATE] = time();

            $newId = $model->insert_row(Price::TABLE, $postData);
            if ($newId) {
                MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Price created | Прайс создан | Прайс створено') . " [ID: {$newId}]");
                redirect(Price::URI_EDIT . '/' . $newId);
            } else {
                MsgQueue::msg(MsgType::ERROR, __('Failed to create price | Ошибка создания прайса | Помилка створення прайсу'));
                MsgQueue::msg(MsgType::ERROR, $model->errorInfo());
                $_SESSION['price_form_data'] = $postData;
                redirect(Price::URI_EDIT);
            }
        } else {
            // Обновление существующего прайса
            // Проверяем, можно ли изменять базовые характеристики (если есть PA)
            $paCount = $model->get_pa_count_by_price($id);
            if ($paCount > 0) {
                // Если есть PA, не даём менять pay_per_day и pay_per_month
                $existingPrice = $model->get_price($id);
                if ($postData[Price::F_PAY_PER_DAY] != $existingPrice[Price::F_PAY_PER_DAY] ||
                    $postData[Price::F_PAY_PER_MONTH] != $existingPrice[Price::F_PAY_PER_MONTH]) {
                    MsgQueue::msg(MsgType::ERROR, __('Cannot change price rates, price is used | Нельзя изменять тарифы, прайс используется | Не можна змінювати тарифи, прайс використовується'));
                    $_SESSION['price_form_data'] = $postData;
                    redirect(Price::URI_EDIT . '/' . $id);
                }
            }

            $postData[Price::F_ID] = $id;
            $postData[Price::F_MODIFIED_UID] = App::get_user_id();
            $postData[Price::F_MODIFIED_DATE] = time();

            if ($model->update_row_by_id(Price::TABLE, $postData, Price::F_ID)) {
                MsgQueue::msg(MsgType::SUCCESS_AUTO, __('Price updated | Прайс обновлён | Прайс оновлено'));
                redirect(Price::URI_EDIT . '/' . $id);
            } else {
                MsgQueue::msg(MsgType::ERROR, __('Failed to update price | Ошибка обновления прайса | Помилка оновлення прайсу'));
                MsgQueue::msg(MsgType::ERROR, $model->errorInfo());
                $_SESSION['price_form_data'] = $postData;
                redirect(Price::URI_EDIT . '/' . $id);
            }
        }
    }
    
    

    /**
     * Получает валидную строку сортировки из GET-параметра
     *
     * @return string|null
     */
    private function getValidOrderBy(): ?string
    {
        $orderBy = $_GET['order_by'] ?? null;

        if ($orderBy === null) {
            return Price::ORDER_BY_AUTO_ASC;
        }

        if (in_array($orderBy, Price::ALLOWED_ORDER_BY, true)) {
            return $orderBy;
        }

        return Price::ORDER_BY_AUTO_ASC;
    }
    
    

    /**
     * Получает фильтр активности из GET-параметра
     *
     * @return bool|int|null
     */
    private function getHasActiveFilter(): bool|int|null
    {
        if (!isset($_GET['has_active'])) {
            return null;
        }

        $value = $_GET['has_active'];
        if ($value === '1' || $value === 'true') {
            return 1;
        }
        if ($value === '0' || $value === 'false') {
            return 0;
        }

        return null;
    }
    
    

    /**
     * Нормализует данные прайса перед сохранением
     *
     * @param array $data
     * @return array
     */
    private function normalizePriceData(array $data): array
    {
        // Флаги
        $data[Price::F_ACTIVE] = isset($data[Price::F_ACTIVE]) ? 1 : 0;

        // Числовые поля
        $data[Price::F_PAY_PER_DAY] = (float)($data[Price::F_PAY_PER_DAY] ?? 0);
        $data[Price::F_PAY_PER_MONTH] = (float)($data[Price::F_PAY_PER_MONTH] ?? 0);

        // Строковые поля
        $data[Price::F_TITLE] = trim($data[Price::F_TITLE] ?? '');
        $data[Price::F_DESCRIPTION] = trim($data[Price::F_DESCRIPTION] ?? '');

        // TP_ID (может быть null)
        $data[Price::F_TP_ID] = isset($data[Price::F_TP_ID]) && !empty($data[Price::F_TP_ID])
            ? (int)$data[Price::F_TP_ID]
            : null;

        return $data;
    }
    
    

    /**
     * Валидирует данные прайса
     *
     * @param array $data
     * @return array Массив ошибок
     */
    private function validatePriceData(array $data): array
    {
        $errors = [];

        // Проверка: должна быть задана хотя бы одна цена
        if ((float)$data[Price::F_PAY_PER_DAY] == 0 && (float)$data[Price::F_PAY_PER_MONTH] == 0) {
            $errors[] = __('At least one price must be specified | Должна быть указана хотя бы одна цена | Має бути вказана хоча б одна ціна');
        }

        // Проверка: цены не должны быть отрицательными
        if ((float)$data[Price::F_PAY_PER_DAY] < 0) {
            $errors[] = __('Daily price cannot be negative | Дневная цена не может быть отрицательной | Денна ціна не може бути негативною');
        }

        if ((float)$data[Price::F_PAY_PER_MONTH] < 0) {
            $errors[] = __('Monthly price cannot be negative | Месячная цена не может быть отрицательной | Місячна ціна не може бути негативною');
        }

        return $errors;
    }

}