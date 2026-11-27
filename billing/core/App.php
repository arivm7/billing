<?php
/*
 *  Project : my.ri.net.ua
 *  File    : App.php
 *  Path    : billing/core/App.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace billing\core;

use billing\core\base\Lang;
use billing\core\MsgQueue;
use billing\core\MsgType;
use billing\core\base\Controller;
use app\controllers\AppBaseController;
use app\models\AuthModel;
use app\widgets\LangSelector\LangSelector;
use app\widgets\Theme\ThemeSelector;
use config\tables\Perm;
use config\tables\User;
use config\Auth;

/**
 * Description of App.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class App {

    public static Registry $app;
    public static AuthModel $auth;

    public function __construct() {
        
        // ✅ Запускаем сессию только если не запущена
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        self::$app = Registry::instance();
        self::$auth = new AuthModel();
        ThemeSelector::init();
        LangSelector::init();
        /**
         * Роли текущего пользователя записываются в реестр
         * @var array App::$app->permissions -- array[модуль] = разрешение
         */
        Perm::update_permissions();

    }



    /**
     * Обёртка для App::Registry->get_config()
     * @param string $name
     * @return mixed
     */
    static function get_config(string $name): mixed {
        return App::$app->get_config($name);
    }

    /**
     * Обёртка для App::$auth->isAuth;
     * @param string $name
     * @return mixed
     */
    static function isAuth(): bool {
        return App::$auth->isAuth;
    }


    /**
     * Возвращает ID пользователя
     * Обёртка для $_SESSION[User::SESSION_USER_REC][User::F_ID]
     * @return int|null
     */
    static function get_user_id(): int|null {
        return 
            $_SESSION[User::SESSION_USER_REC][User::F_ID] ?? null;
    }

    /**
     * Возвращает ассоциативный массив карточки пользователя
     * Обёртка для $_SESSION[User::SESSION_USER_REC]
     * @return int|null
     */
    static function get_user(): array|null {
        return 
            $_SESSION[User::SESSION_USER_REC] ?? null;
    }



    /**
     * Обёртка для 
     * App::$app->permissions;
     * @return array
     */
    static function get_permissions() {
        return
          App::$app->permissions;
    }


    
    static function lang(): string {
        return App::$app->get_config('lang_curr')[Lang::F_CODE];
    }
    
    
    
    static function ensureAutch() {
        if (!self::isAuth()) {
            MsgQueue::msg(MsgType::ERROR_AUTO, __('Please log in | Авторизуйтесь, пожалуйста | Авторизуйтесь, будь ласка'));
            Controller::log_unauthorize();
            redirect(Auth::URI_LOGIN);
        }
    }
    
    
    
    static function ensureRight(bool $can, string $msg = '') {
        if (!$can) {
            if (empty($msg)) {$msg = __('No rights | Нет прав | Немає прав'); }
            MsgQueue::msg(MsgType::ERROR_AUTO, $msg);
            Controller::log_no_rights();
            redirect();
        }
    }
    

}
