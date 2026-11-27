<?php
/*
 *  Project : my.ri.net.ua
 *  File    : MsgQueue.php
 *  Path    : billing/core/MsgQueue.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 19 Sep 2025 15:32:22
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace billing\core;

use config\SessionFields;

enum MsgType: string {
    case ERROR          = SessionFields::ERROR;
    case ERROR_AUTO     = SessionFields::ERROR_AUTO;
    case SUCCESS        = SessionFields::SUCCESS;
    case SUCCESS_AUTO   = SessionFields::SUCCESS_AUTO;
    case INFO           = SessionFields::INFO;
    case INFO_AUTO      = SessionFields::INFO_AUTO;
    case WARN           = SessionFields::WARNING;
    case WARN_AUTO      = SessionFields::WARNING_AUTO;
}

/**
 * Статический класс очереди сообщений
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class MsgQueue {

    
    
    /**
     * Положить сообщение в UI-очередь, а при недоступности UI (CLI / нет сессии)
     * — записать в лог через base\Controller::log().
     *
     * Web + активная сессия:
     *   Сообщение(я) добавляются в $_SESSION[$type->value] и будут показаны
     *   пользователю.
     *
     * CLI или неактивная сессия:
     *   UI-очередь недоступна, поэтому сообщение пишется в лог.
     *   Массивы сериализуются в JSON (безопасно для вложенных массивов/объектов,
     *   в отличие от implode()).
     *
     * @param MsgType      $type         Тип сообщения (для UI — ключ сессии,
     *                                   для лога — $type->name).
     * @param string|array $message      Текст или массив сообщений.
     * @param string       $log_filename Имя файла лога для CLI-режима
     *                                   (по умолчанию 'msg_queue.log').
     *
     * @return void
     */
    public static function msg(MsgType $type, string|array $message, string $log_filename = 'msg_queue.log'): void
    {
        if ($message === '' || $message === []) {
            return;
        }

        // В CLI / без сессии UI-очередь недоступна — молча выходим.
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE) {
            base\Controller::log(
                    msg: $type->name . ' | ' 
                        . (is_array($message)
                            ? (json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '[unserializable]')
                            : $message
                          ),
                    eol_cr: true, 
                    log_filename: $log_filename, 
                    log_url: false, 
                    log_ip: false                    
            );
            return;
        }

        if (!isset($_SESSION[$type->value]) || !is_array($_SESSION[$type->value])) {
            $_SESSION[$type->value] = [];
        }

        if (is_array($message)) {
            $_SESSION[$type->value] = array_merge($_SESSION[$type->value], $message);
        } else {
            $_SESSION[$type->value][] = $message;
        }
    }



}