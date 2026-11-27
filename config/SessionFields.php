<?php
/*
 *  Project : my.ri.net.ua
 *  File    : SessionFields.php
 *  Path    : config/SessionFields.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

/**
 * Имена полей переменных, сохраняемых и передаваемых через сессию
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */



namespace config;


class SessionFields {

    public const ERROR        = 'ERROR';
    public const ERROR_AUTO   = 'ERROR_AUTO';
    public const SUCCESS      = 'SUCCESS';
    public const SUCCESS_AUTO = 'SUCCESS_AUTO';
    public const INFO         = 'INFO';
    public const INFO_AUTO    = 'INFO_AUTO';
    public const WARNING      = 'WARNING';
    public const WARNING_AUTO = 'WARNING_AUTO';

    public const INFO_TIMEOUT    =  5000; // ms
    public const ERROR_TIMEOUT   = 10000; // ms
    public const WARNING_TIMEOUT = 10000; // ms
    public const SUCCESS_TIMEOUT =  3000; // ms

    public const FORM_DATA    = 'form_data';
    public const A_REST_FIELD = 'abon_rest';
    public const A_REST_VALUE = 1;
    public const A_REST_TIME  = 60*60*1; // 1 часов

}