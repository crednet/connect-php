<?php

declare(strict_types=1);

// Composer's autoloader when installed; a PSR-4 fallback otherwise.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
    return;
}
spl_autoload_register(static function (string $class): void {
    foreach (['CredPal\\Connect\\Tests\\' => __DIR__ . '/', 'CredPal\\Connect\\' => __DIR__ . '/../src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});
