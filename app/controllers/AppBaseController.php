<?php
/*
 *  Project : my.ri.net.ua
 *  File    : AppBaseController.php
 *  Path    : app/controllers/AppBaseController.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  @copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 *  @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

namespace app\controllers;

use billing\core\base\Controller;



/**
 * Базовый контроллер для приложения
 *
 */
class AppBaseController extends Controller{



    // #[Override]
    function __construct(array $route) {
        parent::__construct($route);

    }



}