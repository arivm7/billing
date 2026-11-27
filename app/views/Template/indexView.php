<?php



/**
 * 
 * Данные из контроллера
 * 
 * @var array  $ppp_list
 * @var int|null $ppp_id
 * @var array  $templates
 * @var string $order_by
 * 
 */

use config\tables\Ppp;
use config\tables\TSAbonTmpl;
use config\Icons;

?>

<h1><?= h($title) ?></h1>

<!-- ============================================================ -->
<!-- Список ППП                                                   -->
<!-- ============================================================ -->
<h3><?= __('PPP list | Список ППП | Список ППП') ?></h3>
<table class="table table-sm table-striped">
    <thead>
        <tr>
            <th></th>
            <th><?= __('Title | Название | Назва') ?></th>
            <th><?= __('Type | Тип | Тип') ?></th>
            <th><?= __('Active | Активен | Активний') ?></th>
            <th>ID</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($ppp_list as $ppp): ?>
        <tr>
            <td><?= ($ppp_id == $ppp[Ppp::F_ID] ? '➡' : '') ?></td>
            <td>
                <a href="?ppp_id=<?= (int)$ppp[Ppp::F_ID] ?>"
                   title="<?= h(__('Show templates for this PPP | Показать шаблоны этого ППП | Показати шаблони цього ППП')) ?>">
                    <?= h($ppp[Ppp::F_TITLE]) ?>
                </a>
            </td>
            <td><?= h($ppp['__type_title']) ?></td>
            <td class="text-center"><?= get_html_green_red((bool)$ppp[Ppp::F_ACTIVE]) ?></td>
            <td>
                <a href="/ppp/edit/<?= (int)$ppp[Ppp::F_ID] ?>" target="_blank">
                    <img src="<?= Icons::SRC_EDIT ?>" width="<?= Icons::ICON_WIDTH_DEF ?>" height="<?= Icons::ICON_HEIGHT_DEF ?>" alt="[E]"/> <?= sprintf('%03d', $ppp[Ppp::F_ID]) ?>
                </a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<!-- ============================================================ -->
<!-- Список шаблонов                                              -->
<!-- ============================================================ -->
<?php if ($ppp_id === null): ?>
    <p class="text-muted"><?= __('Select a PPP to display templates | Выберите ППП для отображения списка шаблонов | Виберіть ППП для відображення списку шаблонів') ?></p>
<?php else: ?>

    <h3>
        <?= __('Templates | Шаблоны | Шаблони') ?>
        <small class="text-muted">
            | <?= __('Sort | Сортировка | Сортування') ?>:
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_ID_ASC) ?>">ID<?= CH_TRIANGLE_UP ?></a> |
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_ID_DESC) ?>">ID<?= CH_TRIANGLE_DOWN ?></a> |
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_ABON_ID_ASC) ?>">AID<?= CH_TRIANGLE_UP ?></a> |
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_ABON_ID_DESC) ?>">AID<?= CH_TRIANGLE_DOWN ?></a> |
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_TEMPLATE_ASC) ?>">TEXT<?= CH_TRIANGLE_UP ?></a> |
            <a href="?ppp_id=<?= $ppp_id ?>&order_by=<?= urlencode(TSAbonTmpl::ORDER_BY_TEMPLATE_DESC) ?>">TEXT<?= CH_TRIANGLE_DOWN ?></a>
        </small>
    </h3>

    <table class="table table-sm table-striped">
        <thead>
            <tr>
                <th>ID</th>
                <th><?= __('AID | Абонент | Абонент') ?></th>
                <th><?= __('Template text | Текст шаблона | Текст шаблону') ?></th>
                <th><?= __('Actions | Действия | Дії') ?></th>
            </tr>
        </thead>
        <tbody>

        <!-- Строка добавления -->
        <tr>
            <td></td>
            <td colspan="3">
                <form method="post" class="row g-1">
                    <input type="hidden" name="id[0][<?= TSAbonTmpl::F_PPP_ID ?>]" value="<?= $ppp_id ?>">

                    <div class="col-auto">
                        <input type="text"
                               name="id[0][<?= TSAbonTmpl::F_ABON_ID ?>]"
                               placeholder="abon_id"
                               class="form-control form-control-sm"
                               size="8">
                    </div>
                    <div class="col">
                        <input type="text"
                               name="id[0][<?= TSAbonTmpl::F_TEMPLATE ?>]"
                               placeholder="template"
                               class="form-control form-control-sm">
                    </div>
                    <div class="col-auto">
                        <button type="submit"
                                name="add_template"
                                class="btn btn-success btn-sm"
                                title="<?= h(__('Add template | Добавить шаблон | Додати шаблон')) ?>">+</button>
                    </div>
                </form>
            </td>
        </tr>

        <!-- Существующие шаблоны -->
        <?php foreach ($templates as $tpl): ?>
            <tr>
                <td class="text-secondary fs-7 align-middle text-center"><?= (int)$tpl[TSAbonTmpl::F_ID] ?></td>
                <td colspan="3">
                    <form method="post" class="row g-1">
                        <div class="col-auto">
                            <input type="text"
                                   name="id[<?= (int)$tpl[TSAbonTmpl::F_ID] ?>][<?= TSAbonTmpl::F_ABON_ID ?>]"
                                   value="<?= h($tpl[TSAbonTmpl::F_ABON_ID]) ?>"
                                   class="form-control form-control-sm"
                                   size="8"
                                   title="<?= h($tpl['__abon_address']) ?>">
                        </div>
                        <div class="col">
                            <input type="text"
                                   name="id[<?= (int)$tpl[TSAbonTmpl::F_ID] ?>][<?= TSAbonTmpl::F_TEMPLATE ?>]"
                                   value="<?= h($tpl[TSAbonTmpl::F_TEMPLATE]) ?>"
                                   class="form-control form-control-sm">
                        </div>
                        <div class="col-auto">
                            <button type="submit"
                                    name="do_update"
                                    class="btn btn-primary btn-sm"
                                    title="<?= h(__('Update | Обновить | Оновити')) ?>">E</button>
                        </div>
                        <div class="col-auto">
                            <button type="submit"
                                    name="do_delete"
                                    class="btn btn-danger btn-sm"
                                    onclick="return confirm('<?= h(__('Delete this template? | Удалить этот шаблон? | Видалити цей шаблон?')) ?>');"
                                    title="<?= h(__('Delete | Удалить | Видалити')) ?>">x</button>
                        </div>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>

        </tbody>
    </table>

<?php endif; ?>