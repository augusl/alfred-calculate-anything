<?php

require_once __DIR__ . '/alfred/Alfred.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Workflow\\')) {
        $file = __DIR__ . '/' . strtolower(str_replace('\\', '/', $class)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});
