#!/usr/bin/env bash

#
# Project : my.ri.net.ua
# File    : i18n.sh
# Path    : scripts/i18n.sh
# Author  : Ariv <ariv@meta.ua> | https://github.com/arivm7
# Org     : RI-Network, Kiev, UK
# Created : 20 May 2026 22:13:25
# License : GPL v3
# 
# Copyright (C) 2025 Ariv <ariv@meta.ua> | https://github.com/arivm7 | RI-Network, Kiev, UK
#

#
# Usage:
# ./i18n.sh en "Hello world"
# ./i18n.sh ru "Текст на русском"
# Преводит входную строку, приводит её к виду "en | рус | укр"
# и копирует в системный буфер обмена
#


SRC_LANG="$1"
TEXT="$2"

if [[ -z "$SRC_LANG" || -z "$TEXT" ]]; then
    echo "Usage: $0 <en|ru|uk> \"text\""
    exit 1
fi

# MyMemory API (бесплатно, 1000 запросов/день)
translate_mymemory() {
    local source="$1"
    local target="$2"
    local text="$3"

    local encoded
    encoded=$(python3 -c '
import urllib.parse,sys
print(urllib.parse.quote(sys.argv[1]))
' "$text")

    local response
    response=$(curl -s --max-time 10 \
        "https://api.mymemory.translated.net/get?q=${encoded}&langpair=${source}|${target}" 2>/dev/null)

    if [[ -z "$response" ]] || [[ "$response" == "null" ]]; then
        return 1
    fi

    echo "$response" | python3 -c '
import json,sys
try:
    data = json.load(sys.stdin)
    if data.get("responseStatus") == 200 and "responseData" in data:
        print(data["responseData"]["translatedText"])
    else:
        print("")
except:
    print("")
' 2>/dev/null
    
    return 0
}

# LibreTranslate через публичный инстанс
translate_libretranslate() {
    local source="$1"
    local target="$2"
    local text="$3"

    local response
    response=$(curl -s --max-time 10 -X POST "https://translate.argosopentech.com/translate" \
        -H "Content-Type: application/json" \
        -d "{\"q\":\"$text\",\"source\":\"$source\",\"target\":\"$target\",\"format\":\"text\"}" 2>/dev/null)

    if [[ -z "$response" ]] || [[ "$response" == "null" ]]; then
        return 1
    fi

    echo "$response" | python3 -c '
import json,sys
try:
    data = json.load(sys.stdin)
    if "translatedText" in data:
        print(data["translatedText"])
    else:
        print("")
except:
    print("")
' 2>/dev/null
    
    return 0
}

translate() {
    local source="$1"
    local target="$2"
    local text="$3"

    # 1. Пробуем MyMemory
    local result
    result=$(translate_mymemory "$source" "$target" "$text")
    if [[ -n "$result" ]]; then
        echo "$result"
        return 0
    fi

    # 2. Пробуем LibreTranslate
    result=$(translate_libretranslate "$source" "$target" "$text")
    if [[ -n "$result" ]]; then
        echo "$result"
        return 0
    fi

    # 3. Если ничего не работает — возвращаем исходный текст
    echo "$text"
    return 0
}

# Определяем целевые языки
EN=""
RU=""
UK=""

case "$SRC_LANG" in
    en)
        EN="$TEXT"
        RU=$(translate en ru "$TEXT")
        UK=$(translate en uk "$TEXT")
        ;;
    ru)
        RU="$TEXT"
        EN=$(translate ru en "$TEXT")
        UK=$(translate ru uk "$TEXT")
        ;;
    uk)
        UK="$TEXT"
        EN=$(translate uk en "$TEXT")
        RU=$(translate uk ru "$TEXT")
        ;;
    *)
        echo "Unsupported language: $SRC_LANG"
        exit 1
        ;;
esac

OUTPUT="${EN} | ${RU} | ${UK}"
echo "$OUTPUT"

# clipboard
if command -v wl-copy >/dev/null 2>&1; then
    echo -n "$OUTPUT" | wl-copy
elif command -v xclip >/dev/null 2>&1; then
    echo -n "$OUTPUT" | xclip -selection clipboard
elif command -v xsel >/dev/null 2>&1; then
    echo -n "$OUTPUT" | xsel --clipboard --input
elif command -v pbcopy >/dev/null 2>&1; then
    echo -n "$OUTPUT" | pbcopy
elif command -v clip.exe >/dev/null 2>&1; then
    echo -n "$OUTPUT" | clip.exe
fi