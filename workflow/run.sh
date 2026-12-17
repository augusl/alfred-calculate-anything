#!/bin/bash
# Chinese keywords also work before the user selects a Chinese display language.
if [[ -n "$3" && "$language" != zh* ]]; then
    export language="$3"
fi

# Check and run in the same PHP process. Even PHP 7 can parse this small bootstrap.
# Exit 78 requests another interpreter. Never replay a failed calculation or API request.
IFS=: read -r -a paths <<< "$PATH"
for folder in "${paths[@]}" /opt/homebrew/bin /usr/local/bin \
    /{opt/homebrew,usr/local}/opt/php@{8.6,8.5,8.4,8.3}/bin; do
    [[ -x "$folder/php" ]] || continue
    "$folder/php" -d display_errors=stderr -r '
        if (PHP_VERSION_ID < 80300 || !function_exists("mb_strtolower")) {
            exit(78);
        }
        require $argv[1] === "clear" ? "./workflow/lib/clear.php" : "./process.php";
    ' -- "$1" "$2"
    status=$?
    [[ $status == 78 ]] || exit "$status"
done

case "$language" in
    zh_TW|zh_HK|zh-Hant|zh_Hant|zh-TW) message='請安裝 PHP 8.3–8.6 並啟用 mbstring 擴充功能' ;;
    zh*) message='请安装 PHP 8.3–8.6 并启用 mbstring 扩展' ;;
    es_ES) message='Instala PHP 8.3–8.6 y activa mbstring' ;;
    sv_SE) message='Installera PHP 8.3–8.6 och aktivera mbstring' ;;
    *) message='Calculate Anything requires PHP 8.3–8.6 with mbstring' ;;
esac
if [[ "$1" == clear ]]; then
    printf '%s\n' "$message"
else
    printf '{"items":[{"title":"%s","subtitle":"brew install php","valid":false}]}\n' "$message"
fi
