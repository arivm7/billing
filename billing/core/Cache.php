<?php
/*
 *  Project : my.ri.net.ua
 *  File    : Cache.php
 *  Path    : billing/core/Cache.php
 *  Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
 *  Org     : RI-Network, Kiev, UK
 *  Created : 16 Sep 2025 12:49:54
 *  License : GPL v3
 *
 *  Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
 */

namespace billing\core;

/**
 * Время кэширования страницы в секундах
 */
const TIME_CACHE = 5; /* seconds */



/**
 * Description of Cache.php
 *
 * @author Ariv <ariv@meta.ua> | https://github.com/arivm7
 */
class Cache {
    public function __construct() {
    }


    /**
     * Возвращает имя файла для чтеня/записи кэша
     * @param string $key
     * @return string
     */
    private static function get_file_name(string $key): string {
        return DIR_CACHE . '/' . md5($key) . '.txt';
    }



    /**
     * Записывает данные в кэш на диске
     * @param string $key -- имя
     * @param mixed $data -- кэшируемые данные
     * @param int $seconds -- время актуальности кэша
     * @return true | false
     */
    public function set(string $key, mixed $data, int $seconds = TIME_CACHE): bool {
        $file_name = $this->get_file_name($key);
        $tmp_file  = $file_name . '.' . uniqid('', true);

        $content = [
            'data'     => $data,
            'end_time' => time() + $seconds,
        ];

        // Сначала пишем во временный файл
        if (@file_put_contents($tmp_file, serialize($content)) === false) {
            @unlink($tmp_file);
            return false;
        }

        // Потом атомарно подменяем целевой файл
        if (!@rename($tmp_file, $file_name)) {
            @unlink($tmp_file);
            return false;
        }

        return true;
    }
    


    /**
     * Возвращает кэшированные данные или, если их нет, то false
     * @param string $key
     * @return mixed | false
     */
    public function get(string $key): mixed {
        $file_name = $this->get_file_name($key);

        if (!file_exists($file_name)) {
            return false;
        }

        $raw = @file_get_contents($file_name);
        if ($raw === false) {
            return false;
        }

        // Подавляем warning от unserialize и проверяем результат
        $content = @unserialize($raw);

        // unserialize вернул false или не массив — кэш битый
        if (!is_array($content) || !isset($content['end_time'], $content['data'])) {
            @unlink($file_name);
            return false;
        }

        // Кэш просрочен
        if (time() > $content['end_time']) {
            @unlink($file_name);
            return false;
        }

        return $content['data'];
    }
    

    
    /**
     * Удаляет файл кэша с диска
     * @param string $key
     * @return void
     */
    public function delete(string $key): void {
        $file_name = $this->get_file_name($key);
        if (file_exists($file_name)) {
            @unlink($file_name);
        }
    }
    

}