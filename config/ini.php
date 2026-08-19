<?php
/*
 *  Project : my.ri.net.ua
 *  File    : ini.php
 *  Path    : config/ini.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Начальные настройки php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */

date_default_timezone_set('Europe/Kiev');
/**
 * Эта настройка встраивает PHPSESSID прямо в URL (в ссылки на странице), а не только в куку. 
 * На проекте с админкой/суперадмином это значит: session ID утекает через Referer-заголовок 
 * при переходе по внешней ссылке, попадает в логи Apache (access.log пишет полный URL с query string), 
 * в историю браузера, в случайно скопированную ссылку. Современный PHP по умолчанию это выключен 
 * ровно поэтому — вы явно включаете обратно то, что специально выключено. 
 * У нас уже везде используются куки (сессия, язык, тема) — TRANS_SID не нужен вообще, 
 * я бы убрал строку целиком, а не просто закомментировал.
 */
ini_set("session.use_trans_sid", false);
//ini_set('error_reporting', E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

/**
 * используются только в функции get_http_script()
 */
const REQUEST_SCHEME_DEFAULT = 'https';
const SERVER_NAME_DEFAULT    = 'my.ri.net.ua';
const SERVER_PORT_DEFAULT    = '443';

/**
 * Адрес этого хоста
 */
define('URL_DOMAIN', $_SERVER['HTTP_HOST'] ?? SERVER_NAME_DEFAULT);
define('URL_HOST', REQUEST_SCHEME_DEFAULT."://".URL_DOMAIN."");

/**
 * Адрес редиректа после авторизации/выхода
 * echo "<META HTTP-EQUIV=\"REFRESH\" CONTENT=\"0;URL=". $_SERVER['REQUEST_SCHEME']."://".$_SERVER['SERVER_NAME'].":".$_SERVER['SERVER_PORT']."".$path."\">";
 */
define('URL_REDIRECT', URL_HOST . "/");
